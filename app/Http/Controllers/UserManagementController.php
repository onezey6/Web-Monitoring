<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserManagementController extends Controller
{
    public function index(): JsonResponse
    {
        $hasUsername = Schema::hasColumn('users', 'username');
        $columns = $hasUsername
            ? ['id', 'name', 'username', 'email', 'role', 'created_at']
            : ['id', 'name', 'email', 'role', 'created_at'];

        $users = User::query()
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get($columns)
            ->map(fn (User $u): array => $this->serializeUser($u, $hasUsername));

        return response()->json(['users' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['nullable', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'string', 'min:4', 'max:100'],
            'role' => ['required', 'in:admin,viewer'],
        ], [
            'name.required' => 'Username wajib diisi.',
            'name.min' => 'Username minimal 2 karakter.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email tersebut sudah terdaftar.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 4 karakter.',
            'role.in' => 'Role harus admin atau viewer.',
        ]);

        $name = trim($validated['name']);
        $lowerName = Str::lower($name);
        $hasUsername = Schema::hasColumn('users', 'username');

        $duplicateQuery = User::query()
            ->whereRaw('LOWER(name) = ?', [$lowerName])
            ->orWhereRaw('LOWER(email) = ?', [$lowerName]);

        if ($hasUsername) {
            $duplicateQuery->orWhereRaw('LOWER(username) = ?', [$lowerName]);
        }

        if ($duplicateQuery->exists()) {
            return response()->json([
                'message' => "Username '{$name}' sudah digunakan. Gunakan nama lain atau edit akun yang sudah ada.",
            ], 422);
        }

        if (! empty($validated['email'])) {
            $email = Str::lower(trim($validated['email']));
        } elseif (filter_var($name, FILTER_VALIDATE_EMAIL)) {
            $email = $lowerName;
        } else {
            $slug = Str::slug($name, '.');
            if ($slug === '') {
                $slug = 'user';
            }
            $email = $slug.'.'.Str::lower(Str::random(4)).'@cctv-command.local';
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->exists()) {
            return response()->json([
                'message' => "Email '{$email}' sudah digunakan oleh akun lain.",
            ], 422);
        }

        $attributes = [
            'name' => $name,
            'email' => $email,
            'password' => $validated['password'],
            'role' => $validated['role'],
            'email_verified_at' => now(),
        ];

        if ($hasUsername) {
            $attributes['username'] = $this->generateUniqueUsername($name);
        }

        $user = User::create($attributes);

        UserPreference::firstOrCreate(
            ['user_id' => $user->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        $this->clearLoginThrottleForUser($user, $request);

        return response()->json([
            'message' => "Akun {$user->name} ({$user->role}) berhasil dibuat dan siap digunakan untuk login.",
            'user' => $this->serializeUser($user, $hasUsername),
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'role' => ['sometimes', 'required', 'in:admin,viewer'],
        ], [
            'name.min' => 'Username minimal 2 karakter.',
            'password.min' => 'Password baru minimal 4 karakter.',
            'role.in' => 'Role harus admin atau viewer.',
        ]);

        if (
            isset($validated['role'])
            && $request->user()->id === $user->id
            && $validated['role'] !== 'admin'
        ) {
            return response()->json([
                'message' => 'Tidak dapat menurunkan role akun Admin yang sedang Anda gunakan.',
            ], 422);
        }

        $hasUsername = Schema::hasColumn('users', 'username');
        $updates = [];

        if (isset($validated['name'])) {
            $newName = trim($validated['name']);
            $lowerNew = Str::lower($newName);
            $conflictQuery = User::query()
                ->where('id', '!=', $user->id)
                ->where(function ($sub) use ($lowerNew, $hasUsername): void {
                    $sub->whereRaw('LOWER(name) = ?', [$lowerNew])
                        ->orWhereRaw('LOWER(email) = ?', [$lowerNew]);
                    if ($hasUsername) {
                        $sub->orWhereRaw('LOWER(username) = ?', [$lowerNew]);
                    }
                });

            if ($conflictQuery->exists()) {
                return response()->json([
                    'message' => "Username '{$newName}' sudah digunakan oleh akun lain.",
                ], 422);
            }

            $updates['name'] = $newName;
            if ($hasUsername) {
                $updates['username'] = $this->generateUniqueUsername($newName, $user->id);
            }
        }

        if (isset($validated['role'])) {
            $updates['role'] = $validated['role'];
        }

        $passwordChanged = false;
        if (isset($validated['password']) && $validated['password'] !== '') {
            $updates['password'] = $validated['password'];
            $passwordChanged = true;
        }

        if ($updates !== []) {
            $user->update($updates);
            $user->refresh();
        }

        $this->clearLoginThrottleForUser($user, $request);

        $detail = $passwordChanged ? 'Password & pengaturan akun' : 'Pengaturan akun';

        return response()->json([
            'message' => "{$detail} {$user->name} ({$user->role}) berhasil diperbarui.",
            'user' => $this->serializeUser($user, $hasUsername),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Tidak dapat menghapus akun yang sedang Anda gunakan.',
            ], 422);
        }

        $name = $user->name;
        $user->delete();

        return response()->json([
            'message' => "Akun {$name} berhasil dihapus.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(User $user, bool $hasUsername): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $hasUsername ? ($user->username ?: $user->name) : $user->name,
            'email' => $user->email,
            'role' => $user->role ?? 'admin',
            'created_at' => $user->created_at?->format('d/m/Y H:i'),
        ];
    }

    private function generateUniqueUsername(string $name, ?int $ignoreUserId = null): string
    {
        $base = Str::lower(trim($name));
        $candidate = $base;
        $suffix = 1;

        while (
            User::query()
                ->when($ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                ->whereRaw('LOWER(username) = ?', [$candidate])
                ->exists()
        ) {
            $candidate = $base.'_'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function clearLoginThrottleForUser(User $user, Request $request): void
    {
        $ip = (string) $request->ip();
        foreach (array_filter([$user->name, $user->email, $user->username ?? null]) as $identifier) {
            $key = Str::transliterate(Str::lower((string) $identifier).'|'.$ip);
            RateLimiter::clear($key);
        }
    }
}
