@extends('layouts.app')

@section('title', 'SYSTEM LOCKED // CCTV Command Center')

@section('content')
<div class="min-h-screen flex flex-col items-center justify-center px-4 py-8 relative overflow-hidden"
     x-data="{
         showPassword: false,
         submitting: false,
         toggleTheme() {
             const next = this.theme === 'dark' ? 'light' : 'dark';
             this.theme = next;
             localStorage.setItem('cctv_theme', next);
         }
     }">

    {{-- Top-right Theme Toggle --}}
    <div class="absolute top-4 right-4 z-20">
        <button type="button"
                @click="toggleTheme()"
                class="hud-glass border border-slate-300 dark:border-cyan-500/30 rounded-lg px-3 py-2 text-xs font-mono flex items-center gap-2 hover:border-cyan-500 transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400">
            <template x-if="theme === 'dark'">
                <svg class="w-4 h-4 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
            </template>
            <template x-if="theme !== 'dark'">
                <svg class="w-4 h-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
            </template>
            <span x-text="theme === 'dark' ? 'LIGHT HUD' : 'DARK HUD'"></span>
        </button>
    </div>

    {{-- Frosted Glass Cyber Tactical Login Card --}}
    <div class="w-full max-w-md hud-glass hud-bracket border border-slate-300/80 dark:border-cyan-500/30 rounded-xl p-6 sm:p-8 shadow-2xl">
        <div class="flex items-center justify-between mb-6">
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 font-mono text-[11px] font-semibold tracking-wider">
                <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                SYSTEM LOCKED // AUTH REQUIRED
            </div>
            <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">v2.0</span>
        </div>

        <div class="flex items-center gap-3 mb-6">
            <div class="w-11 h-11 rounded-lg bg-cyan-500/10 border border-cyan-500/40 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6 text-cyan-600 dark:text-hudcyan" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">CCTV Command Center</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">Otorisasi Admin untuk akses kendali video terpadu</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-700 dark:text-rose-300 font-mono">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}" @submit="submitting = true" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-xs font-mono uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                    Username / Email Admin
                </label>
                <input id="email"
                       name="email"
                       type="text"
                       value="{{ old('email') }}"
                       required
                       autofocus
                       autocomplete="username"
                       placeholder="zey / admin@cctv-command.local"
                       class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3.5 py-2.5 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
            </div>

            <div>
                <label for="password" class="block text-xs font-mono uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                    Access Key (Password)
                </label>
                <div class="relative">
                    <input id="password"
                           name="password"
                           :type="showPassword ? 'text' : 'password'"
                           required
                           autocomplete="current-password"
                           placeholder="••••••••••••"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3.5 py-2.5 pr-11 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
                    <button type="button"
                            @click="showPassword = !showPassword"
                            aria-label="Toggle password visibility"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-500 hover:text-cyan-500 transition-colors">
                        <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-between text-xs">
                <label class="inline-flex items-center gap-2 text-slate-600 dark:text-slate-400 cursor-pointer">
                    <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-700 text-cyan-500 focus:ring-cyan-500">
                    <span>Pertahankan sesi</span>
                </label>
                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">RATE LIMIT: 5/MIN</span>
            </div>

            <button type="submit"
                    :disabled="submitting"
                    class="w-full rounded-lg bg-cyan-600 hover:bg-cyan-500 dark:bg-cyan-500 dark:hover:bg-cyan-400 text-white dark:text-slate-950 font-semibold text-sm py-2.5 px-4 transition-all duration-200 flex items-center justify-center gap-2 disabled:opacity-60">
                <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span x-text="submitting ? 'MEMVERIFIKASI OTORISASI...' : 'BUKA AKSES COMMAND CENTER'"></span>
            </button>
        </form>
    </div>

    <p class="mt-6 text-[11px] font-mono text-slate-500 dark:text-slate-500">
        PROTECTED BY CSRF + BCRYPT + AUTH MIDDLEWARE
    </p>
</div>
@endsection
