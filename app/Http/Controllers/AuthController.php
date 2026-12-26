<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\Camera;
use App\Models\LoginAuditLog;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $totalCameras = Camera::count();
        $distinctPortals = Camera::query()->distinct()->count('source_portal');
        $totalPortals = max($distinctPortals, count(config('cctv.sync.portals', [])));

        return view('auth.login', [
            'totalCameras' => $totalCameras,
            'totalPortals' => $totalPortals,
        ]);
    }

    public function login(LoginRequest $request): RedirectResponse|JsonResponse
    {
        $identifier = trim((string) $request->input('email'));
        $password = (string) $request->input('password');
        $remember = $request->boolean('remember');
        $lower = Str::lower($identifier);
        $throttleKey = Str::transliterate($lower.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $msg = "Terlalu banyak percobaan login. Akses dikunci selama {$seconds} detik.";
            $this->recordAudit($request, null, $identifier, null, 'locked');

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 429);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $msg]);
        }

        $candidateQuery = User::query()
            ->whereRaw('LOWER(email) = ?', [$lower])
            ->orWhereRaw('LOWER(name) = ?', [$lower]);

        if (Schema::hasColumn('users', 'username')) {
            $candidateQuery->orWhereRaw('LOWER(username) = ?', [$lower]);
        }

        $user = $candidateQuery
            ->get()
            ->first(fn (User $candidate): bool => Hash::check($password, $candidate->password));

        if (! $user) {
            RateLimiter::hit($throttleKey, 60);
            $this->recordAudit($request, null, $identifier, null, 'failed');
            $msg = 'Kredensial tidak valid. Periksa username/email dan kata sandi akun Anda (Admin/Viewer).';

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $msg]);
        }

        Auth::login($user, $remember);

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $this->recordAudit($request, $user->id, $identifier, (string) ($user->role ?? 'admin'), 'success');

        $targetUrl = redirect()->intended(route('dashboard'))->getTargetUrl();
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'redirect' => $targetUrl]);
        }

        return redirect()->to($targetUrl);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->recordAudit($request, $user->id, (string) ($user->email ?: $user->name), (string) ($user->role ?? 'admin'), 'logout');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function recordAudit(Request $request, ?int $userId, string $identifier, ?string $role, string $status): void
    {
        try {
            if (! Schema::hasTable('login_audit_logs')) {
                return;
            }

            LoginAuditLog::query()->create([
                'user_id' => $userId,
                'identifier' => Str::limit($identifier, 150, ''),
                'role' => $role,
                'status' => $status,
                'ip_address' => (string) $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Never block login/logout flow if audit storage is unavailable.
        }
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'active_theme' => ['nullable', 'in:dark,light'],
            'default_grid' => ['nullable', 'in:1x1,2x2,3x3,4x4,5x5,1+5'],
            'custom_presets' => ['nullable', 'array', 'max:20'],
            'custom_presets.*.name' => ['required_with:custom_presets', 'string', 'max:40'],
            'custom_presets.*.category' => ['nullable', 'string', 'max:50'],
            'custom_presets.*.region' => ['nullable', 'string', 'max:100'],
            'custom_presets.*.q' => ['nullable', 'string', 'max:100'],
            'custom_presets.*.ids' => ['nullable', 'array', 'max:32'],
            'custom_presets.*.ids.*' => ['integer', 'min:1'],
            'selected_camera_ids' => ['nullable', 'array'],
            'selected_camera_ids.*' => ['integer', 'min:1'],
        ]);

        $pref = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'active_theme' => 'dark',
                'default_grid' => '4x4',
                'custom_presets' => [],
                'selected_camera_ids' => [],
            ]
        );

        $updates = array_filter($validated, fn ($v): bool => $v !== null);
        if ($request->has('custom_presets') && is_array($request->input('custom_presets'))) {
            $updates['custom_presets'] = array_values($validated['custom_presets'] ?? []);
        }

        if ($request->has('selected_camera_ids') && is_array($request->input('selected_camera_ids'))) {
            $orderedUnique = array_values(array_unique(array_map('intval', $validated['selected_camera_ids'] ?? [])));
            if ($orderedUnique !== []) {
                $existingMap = [];
                foreach (array_chunk($orderedUnique, 500) as $chunk) {
                    foreach (Camera::query()->whereIn('id', $chunk)->pluck('id')->all() as $validId) {
                        $existingMap[(int) $validId] = true;
                    }
                }
                $orderedUnique = array_values(array_filter(
                    $orderedUnique,
                    fn (int $id): bool => isset($existingMap[$id])
                ));
            }
            $updates['selected_camera_ids'] = $orderedUnique;
        }

        $pref->update($updates);

        return response()->json([
            'status' => 'ok',
            'preference' => $pref->only(['active_theme', 'default_grid', 'custom_presets', 'selected_camera_ids']),
        ]);
    }
}
