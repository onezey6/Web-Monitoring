@extends('layouts.app')

@section('title', 'SYSTEM LOCKED // CCTV Command Center')

@section('content')
<div class="min-h-screen flex flex-col items-center justify-center px-4 py-8 relative overflow-hidden"
     @mousemove.window="handleMouseMove($event)"
     x-data="{
         showPassword: false,
         submitting: false,
         passFocused: false,
         userFocused: false,
         camAngle: 0,
         toggleTheme() {
             const next = this.theme === 'dark' ? 'light' : 'dark';
             this.theme = next;
             localStorage.setItem('cctv_theme', next);
         },
         get effectiveAngle() {
             if (this.passFocused && !this.showPassword) {
                 return -42;
             }
             if (this.passFocused && this.showPassword) {
                 return 8;
             }
             if (this.userFocused) {
                 return 4;
             }
             return this.camAngle;
         },
         get beamOpacity() {
             if (this.passFocused && !this.showPassword) {
                 return 0.06;
             }
             if (this.passFocused && this.showPassword) {
                 return 0.92;
             }
             return 0.85;
         },
         get ledColor() {
             if (this.passFocused && !this.showPassword) {
                 return '#EF4444';
             }
             if (this.passFocused && this.showPassword) {
                 return '#F59E0B';
             }
             return '#10B981';
         },
         get statusBadge() {
             if (this.passFocused && !this.showPassword) {
                 return 'PRIVACY MODE';
             }
             if (this.passFocused && this.showPassword) {
                 return 'PEEKING · VISIBLE';
             }
             if (this.userFocused) {
                 return 'SCANNING OPERATOR';
             }
             return 'TRACKING CURSOR';
         },
         get captionText() {
             if (this.passFocused && !this.showPassword) {
                 return 'KAMERA MENOLEH KE ATAS · TIDAK MENGINTIP SANDI';
             }
             if (this.passFocused && this.showPassword) {
                 return 'SENSOR MENGARAH KE FORM · SANDI TERLIHAT';
             }
             if (this.userFocused) {
                 return 'MEMINDAI IDENTITAS OPERATOR...';
             }
             return 'GERAKKAN KURSOR · KLIK SANDI UNTUK MODE PRIVASI';
         },
         handleMouseMove(e) {
             if (this.passFocused && !this.showPassword) {
                 return;
             }
             const svg = this.$refs.ptzSvg;
             if (!svg) {
                 return;
             }
             const rect = svg.getBoundingClientRect();
             const cx = rect.left + rect.width * 0.38;
             const cy = rect.top + rect.height * 0.42;
             const dx = e.clientX - cx;
             const dy = e.clientY - cy;
             const deg = (Math.atan2(dy, Math.max(45, dx + 140)) * 180) / Math.PI;
             this.camAngle = Math.max(-24, Math.min(28, Number(deg.toFixed(1))));
         },
         togglePasswordVisibility() {
             this.showPassword = !this.showPassword;
             this.passFocused = true;
             this.$nextTick(() => {
                 if (this.$refs.passInput) {
                     this.$refs.passInput.focus();
                 }
             });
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

    {{-- Split-Screen Robot CCTV PTZ Login Console --}}
    <div class="w-full max-w-4xl hud-glass hud-bracket border border-slate-300/90 dark:border-cyan-500/30 rounded-2xl shadow-2xl overflow-hidden grid grid-cols-1 lg:grid-cols-12">

        {{-- Left Column: Interactive Wall-Mounted Robot CCTV PTZ --}}
        <div class="lg:col-span-6 p-6 sm:p-8 flex flex-col justify-between relative overflow-hidden border-b lg:border-b-0 lg:border-r border-slate-200 dark:border-cyan-500/20 bg-slate-100/90 dark:bg-[#060D1A]/90">
            <div class="absolute -top-16 -left-16 w-56 h-56 rounded-full bg-cyan-500/15 blur-3xl pointer-events-none"></div>
            <div class="absolute -bottom-16 -right-16 w-56 h-56 rounded-full bg-emerald-500/15 blur-3xl pointer-events-none"></div>

            {{-- Top Sensor Status Bar --}}
            <div class="flex items-center justify-between gap-2 relative z-10">
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-md bg-cyan-500/10 border border-cyan-500/30 text-cyan-700 dark:text-cyan-300 font-mono text-[11px] font-semibold tracking-wider">
                    <span class="w-2 h-2 rounded-full animate-pulse" :style="'background-color: ' + ledColor"></span>
                    <span>ROBOT CCTV PTZ · AUTO-PAN</span>
                </div>
                <span class="font-mono text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-900/10 dark:bg-black/40 border border-slate-300 dark:border-slate-800"
                      :class="passFocused && !showPassword ? 'text-rose-500 dark:text-rose-400' : (passFocused && showPassword ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400')"
                      x-text="statusBadge"></span>
            </div>

            {{-- Animated Wall-Mounted PTZ Camera SVG --}}
            <div class="relative z-10 my-4 flex flex-col items-center justify-center">
                <svg x-ref="ptzSvg" viewBox="0 0 280 185" class="w-full max-w-[300px] h-44 select-none">
                    <defs>
                        <linearGradient id="ptzBeamGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                            <stop offset="0%" stop-color="#22D3EE" stop-opacity="0.38" />
                            <stop offset="65%" stop-color="#10B981" stop-opacity="0.14" />
                            <stop offset="100%" stop-color="#22D3EE" stop-opacity="0" />
                        </linearGradient>
                    </defs>

                    {{-- Subtle Reticle Grid Lines --}}
                    <line x1="20" y1="150" x2="260" y2="150" stroke="rgba(34,211,238,0.16)" stroke-width="1" stroke-dasharray="4 4" />
                    <circle cx="102" cy="76" r="56" fill="none" stroke="rgba(34,211,238,0.15)" stroke-width="1" stroke-dasharray="3 5" />

                    {{-- Wall Mount Base & Articulated Arm --}}
                    <rect x="20" y="40" width="14" height="66" rx="3.5" fill="#1E293B" stroke="#475569" stroke-width="1.6" />
                    <circle cx="27" cy="52" r="2" fill="#94A3B8" />
                    <circle cx="27" cy="94" r="2" fill="#94A3B8" />
                    <path d="M34,64 L82,64 L98,76" fill="none" stroke="#64748B" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="102" cy="76" r="10" fill="#0F172A" stroke="#22D3EE" stroke-width="2" />

                    {{-- Rotating CCTV Robot Head + Spotlight Cone --}}
                    <g :style="`transform: rotate(${effectiveAngle}deg); transform-origin: 102px 76px; transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);`">
                        {{-- Spotlight Cone --}}
                        <polygon points="174,76 276,30 276,126"
                                 fill="url(#ptzBeamGrad)"
                                 :style="`opacity: ${beamOpacity}; transition: opacity 0.25s ease;`" />

                        {{-- Camera Main Chassis --}}
                        <path d="M88,56 L160,56 L176,67 L176,89 L160,97 L88,97 Z"
                              fill="#0F172A" stroke="#38BDF8" stroke-width="2" />

                        {{-- Top Weather/Sun Shield Hood --}}
                        <path d="M84,53 L170,53 L182,62 L88,62 Z"
                              fill="#1E293B" stroke="#22D3EE" stroke-width="1.3" />

                        {{-- Side Cooling Vent & Accent Stripe --}}
                        <rect x="100" y="72" width="40" height="4.5" rx="2" fill="#0EA5E9" opacity="0.65" />
                        <line x1="100" y1="83" x2="128" y2="83" stroke="#334155" stroke-width="2" stroke-linecap="round" />

                        {{-- Status LED on Camera Body --}}
                        <circle cx="152" cy="74" r="4" :fill="ledColor" class="animate-pulse" />

                        {{-- Front Optical Glass Lens --}}
                        <ellipse cx="174" cy="78" rx="5.5" ry="12" fill="#020617" stroke="#67E8F9" stroke-width="2" />
                        <ellipse cx="175" cy="74" rx="2" ry="4" fill="#FFFFFF" opacity="0.85" />
                    </g>
                </svg>

                <div class="w-full text-center px-3 py-1.5 rounded-lg bg-slate-900/90 dark:bg-black/60 border border-cyan-500/30 text-[11px] font-mono text-cyan-300 tracking-wide"
                     x-text="captionText"></div>
            </div>

            {{-- Bottom Live Database Telemetry Cards --}}
            <div class="grid grid-cols-3 gap-2 relative z-10 text-center">
                <div class="rounded-xl bg-white/80 dark:bg-slate-900/75 border border-slate-200/90 dark:border-slate-800 p-2.5">
                    <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">KAMERA</div>
                    <div class="text-sm font-bold font-mono text-slate-900 dark:text-white">{{ number_format($totalCameras ?? 0, 0, ',', '.') }}</div>
                </div>
                <div class="rounded-xl bg-white/80 dark:bg-slate-900/75 border border-slate-200/90 dark:border-slate-800 p-2.5">
                    <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">PORTAL</div>
                    <div class="text-sm font-bold font-mono text-cyan-600 dark:text-cyan-300">{{ $totalPortals ?? 6 }} SYNC</div>
                </div>
                <div class="rounded-xl bg-white/80 dark:bg-slate-900/75 border border-slate-200/90 dark:border-slate-800 p-2.5">
                    <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">PRIVASI</div>
                    <div class="text-sm font-bold font-mono"
                         :class="passFocused && !showPassword ? 'text-rose-500 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                         x-text="passFocused && !showPassword ? 'TERKUNCI' : 'AKTIF'"></div>
                </div>
            </div>
        </div>

        {{-- Right Column: Login Form --}}
        <div class="lg:col-span-6 p-6 sm:p-8 flex flex-col justify-center bg-white/85 dark:bg-[#0B1426]/95">
            <div class="flex items-center justify-between mb-5">
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 font-mono text-[11px] font-semibold tracking-wider">
                    <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                    SYSTEM LOCKED // AUTH REQUIRED
                </div>
                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">v2.0</span>
            </div>

            <div class="flex items-center gap-3 mb-6">
                <div class="w-11 h-11 rounded-xl bg-cyan-500/10 border border-cyan-500/40 flex items-center justify-center shrink-0">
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
                           @focus="userFocused = true; passFocused = false"
                           @blur="userFocused = false"
                           placeholder="zey / admin@cctv-command.local"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/90 dark:bg-slate-950/80 px-3.5 py-2.5 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
                </div>

                <div>
                    <label for="password" class="block text-xs font-mono uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                        Access Key (Password)
                    </label>
                    <div class="relative">
                        <input id="password"
                               x-ref="passInput"
                               name="password"
                               :type="showPassword ? 'text' : 'password'"
                               required
                               autocomplete="current-password"
                               @focus="passFocused = true; userFocused = false"
                               @blur="setTimeout(() => { if (document.activeElement !== $refs.passInput) passFocused = false }, 120)"
                               placeholder="••••••••••••"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/90 dark:bg-slate-950/80 px-3.5 py-2.5 pr-11 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
                        <button type="button"
                                @click="togglePasswordVisibility()"
                                aria-label="Toggle password visibility"
                                class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-500 hover:text-cyan-500 transition-colors cursor-pointer">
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
                        class="w-full rounded-lg bg-gradient-to-r from-cyan-500 to-emerald-500 hover:from-cyan-400 hover:to-emerald-400 text-slate-950 font-bold text-sm py-2.5 px-4 shadow-[0_6px_20px_rgba(6,182,212,0.28)] transition-all duration-200 flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer">
                    <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span x-text="submitting ? 'MEMVERIFIKASI OTORISASI...' : 'BUKA AKSES COMMAND CENTER'"></span>
                </button>
            </form>
        </div>
    </div>

    <p class="mt-6 text-[11px] font-mono text-slate-500 dark:text-slate-500">
        PROTECTED BY CSRF + BCRYPT + AUTH MIDDLEWARE
    </p>
</div>
@endsection
