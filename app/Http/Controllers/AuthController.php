<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $throttleKey = Str::transliterate(Str::lower($request->input('email')) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => "Terlalu banyak percobaan login. Akses dikunci selama {$seconds} detik.",
                ]);
        }

        $credentials = $request->only('email', 'password');
        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Kredensial otorisasi tidak valid. Periksa email dan kata sandi Admin.',
                ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'active_theme' => ['nullable', 'in:dark,light'],
            'default_grid' => ['nullable', 'in:1x1,2x2,3x3,4x4,5x5'],
        ]);

        $pref = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        $pref->update(array_filter($validated, fn ($v) => $v !== null));

        return response()->json([
            'status' => 'ok',
            'preference' => $pref->only(['active_theme', 'default_grid']),
        ]);
    }
}
