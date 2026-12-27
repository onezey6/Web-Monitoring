@extends('layouts.app')

@section('title', 'Masuk // MonitorBos Command Center')

@section('content')
<style>
    @keyframes loginShake {
        15%, 85% { transform: translateX(-5px); }
        30%, 70% { transform: translateX(5px); }
        45%, 60% { transform: translateX(-6px); }
    }
    .login-denied-shake {
        animation: loginShake 0.4s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
    }

    /* Prevent jarring bright-white browser autofill on dark inputs */
    html.dark input.clean-login-input:-webkit-autofill,
    html.dark input.clean-login-input:-webkit-autofill:hover,
    html.dark input.clean-login-input:-webkit-autofill:focus {
        -webkit-text-fill-color: #F8FAFC !important;
        -webkit-box-shadow: 0 0 0 1000px #090E18 inset !important;
        caret-color: #F8FAFC;
        transition: background-color 5000s ease-in-out 0s;
    }
    html:not(.dark) input.clean-login-input:-webkit-autofill,
    html:not(.dark) input.clean-login-input:-webkit-autofill:hover,
    html:not(.dark) input.clean-login-input:-webkit-autofill:focus {
        -webkit-text-fill-color: #0F172A !important;
        -webkit-box-shadow: 0 0 0 1000px #FFFFFF inset !important;
        caret-color: #0F172A;
        transition: background-color 5000s ease-in-out 0s;
    }
</style>

<div class="min-h-screen flex flex-col items-center justify-center px-4 py-10 relative overflow-hidden bg-slate-50 dark:bg-[#070B12] transition-colors"
     x-data="{
         showPassword: false,
         submitting: false,
         loginDenied: false,
         ajaxError: '',
         toggleTheme() {
             const next = this.theme === 'dark' ? 'light' : 'dark';
             this.theme = next;
             localStorage.setItem('cctv_theme', next);
         },
         async submitLogin(event) {
             if (this.submitting) return;
             const form = event.target;
             this.submitting = true;
             this.loginDenied = false;
             this.ajaxError = '';

             try {
                 const res = await fetch(form.action, {
                     method: 'POST',
                     headers: {
                         'Accept': 'application/json',
                         'X-Requested-With': 'XMLHttpRequest',
                     },
                     body: new FormData(form),
                     credentials: 'same-origin',
                 });

                 const data = await res.json().catch(() => ({}));
                 if (res.ok && data.ok) {
                     window.location.href = data.redirect || '/';
                     return;
                 }

                 if (res.status === 419) {
                     this.ajaxError = 'Sesi halaman login kedaluwarsa. Memuat ulang...';
                     setTimeout(() => window.location.reload(), 800);
                     return;
                 }

                 const firstFieldError = data.errors
                     ? Object.values(data.errors).flat().find(Boolean)
                     : null;
                 this.ajaxError = firstFieldError
                     || data.message
                     || 'Kredensial tidak valid. Periksa username/email dan kata sandi Anda.';
                 this.loginDenied = true;
                 setTimeout(() => { this.loginDenied = false; }, 500);
             } catch (e) {
                 this.ajaxError = 'Tidak dapat terhubung ke server. Periksa koneksi Anda.';
             } finally {
                 this.submitting = false;
             }
         }
     }">

    {{-- Subtle Ambient Glow --}}
    <div aria-hidden="true"
         class="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 w-[560px] h-[360px] rounded-full bg-emerald-500/[0.08] dark:bg-emerald-500/[0.09] blur-3xl"></div>

    {{-- Minimal Theme Toggle --}}
    <button type="button"
            @click="toggleTheme()"
            :title="theme === 'dark' ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'"
            class="fixed top-5 right-5 z-20 p-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white/80 dark:bg-slate-900/80 text-slate-600 dark:text-slate-300 hover:border-emerald-500/60 hover:text-emerald-500 backdrop-blur transition-colors cursor-pointer">
        <svg x-show="theme === 'dark'" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
        </svg>
        <svg x-show="theme !== 'dark'" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
        </svg>
    </button>

    {{-- Clean Single Centered Login Card --}}
    <div class="relative z-10 w-full max-w-[400px] rounded-2xl border border-slate-200/90 dark:border-slate-800/90 bg-white/95 dark:bg-[#0C121E]/95 shadow-xl shadow-slate-900/5 dark:shadow-black/50 backdrop-blur-xl p-7 sm:p-8 transition-all"
         :class="loginDenied ? 'login-denied-shake border-rose-500/70' : ''">

        {{-- Brand Header --}}
        <div class="flex flex-col items-center text-center mb-7">
            <div class="w-11 h-11 rounded-xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-600 dark:text-emerald-400 mb-3.5">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                </svg>
            </div>
            <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">MonitorBos</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Masuk untuk mengakses CCTV &amp; Live Drone</p>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-700 dark:text-rose-300">
                {{ $errors->first() }}
            </div>
        @endif

        <div x-show="ajaxError" x-cloak
             class="mb-5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-700 dark:text-rose-300"
             x-text="ajaxError"></div>

        <form method="POST" action="{{ route('login.attempt') }}" @submit.prevent="submitLogin($event)" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                    Username atau Email
                </label>
                <input id="email"
                       name="email"
                       type="text"
                       value="{{ old('email') }}"
                       required
                       autofocus
                       autocomplete="username"
                       class="clean-login-input w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#090E18] px-3.5 py-2.5 text-sm text-slate-900 dark:text-slate-100 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 transition-all">
            </div>

            <div>
                <label for="password" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                    Password
                </label>
                <div class="relative">
                    <input id="password"
                           x-ref="passInput"
                           name="password"
                           :type="showPassword ? 'text' : 'password'"
                           required
                           autocomplete="current-password"
                           class="clean-login-input w-full rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#090E18] px-3.5 py-2.5 pr-11 text-sm text-slate-900 dark:text-slate-100 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 transition-all">
                    <button type="button"
                            @click="showPassword = !showPassword"
                            aria-label="Toggle password visibility"
                            class="absolute inset-y-0 right-0 px-3.5 flex items-center text-slate-400 hover:text-emerald-500 transition-colors cursor-pointer">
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

            <div class="flex items-center justify-between pt-0.5 text-xs">
                <label class="inline-flex items-center gap-2 text-slate-600 dark:text-slate-400 cursor-pointer select-none">
                    <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-700 bg-transparent text-emerald-500 focus:ring-emerald-500">
                    <span>Pertahankan sesi</span>
                </label>
            </div>

            <button type="submit"
                    :disabled="submitting"
                    class="w-full mt-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 dark:bg-emerald-500 dark:hover:bg-emerald-400 text-white dark:text-slate-950 font-semibold text-sm py-2.5 px-4 shadow-sm transition-all duration-150 flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer">
                <span x-text="submitting ? 'Memverifikasi...' : 'Masuk'"></span>
            </button>
        </form>
    </div>

    <p class="relative z-10 mt-6 text-[11px] text-slate-400 dark:text-slate-500">
        MonitorBos · Command Center
    </p>
</div>
@endsection
