@extends('layouts.app')

@section('title', 'SYSTEM LOCKED // CCTV Command Center')

@section('content')
<style>
    @keyframes dualRingCW { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    @keyframes dualRingCCW { from { transform: rotate(360deg); } to { transform: rotate(0deg); } }
    @keyframes dualSonarPing {
        0% { transform: scale(0.35); opacity: 0.55; }
        100% { transform: scale(2.1); opacity: 0; }
    }
    .dual-ring-cw-l { transform-origin: 78px 75px; animation: dualRingCW 11s linear infinite; }
    .dual-ring-ccw-l { transform-origin: 78px 75px; animation: dualRingCCW 8s linear infinite; }
    .dual-ring-cw-r { transform-origin: 202px 75px; animation: dualRingCW 11s linear infinite; }
    .dual-ring-ccw-r { transform-origin: 202px 75px; animation: dualRingCCW 8s linear infinite; }
    .dual-orbit-cw { transform-origin: center; animation: dualRingCW 30s linear infinite; }
    .dual-orbit-ccw { transform-origin: center; animation: dualRingCCW 22s linear infinite; }
    .dual-sonar { transform-origin: center; animation: dualSonarPing 4.2s cubic-bezier(0, 0, 0.2, 1) infinite; }

    .dual-lid { transition: transform 0.26s cubic-bezier(0.4, 0, 0.2, 1); }
    .dual-eyes-closed .dual-lid-l-top, .dual-eyes-closed .dual-lid-r-top { transform: translateY(44px); }
    .dual-eyes-closed .dual-lid-l-bot, .dual-eyes-closed .dual-lid-r-bot { transform: translateY(-44px); }
    .dual-eyes-peek .dual-lid-l-top { transform: translateY(44px); }
    .dual-eyes-peek .dual-lid-l-bot { transform: translateY(-44px); }
    .dual-eyes-peek .dual-lid-r-top { transform: translateY(15px); }
    .dual-eyes-peek .dual-lid-r-bot { transform: translateY(-15px); }
    .dual-eyes-blink .dual-lid-l-top, .dual-eyes-blink .dual-lid-r-top { transform: translateY(42px); }
    .dual-eyes-blink .dual-lid-l-bot, .dual-eyes-blink .dual-lid-r-bot { transform: translateY(-42px); }

    @keyframes loginShake {
        15%, 85% { transform: translateX(-6px); }
        30%, 70% { transform: translateX(7px); }
        45%, 60% { transform: translateX(-8px); }
    }
    .login-denied-shake {
        animation: loginShake 0.45s cubic-bezier(0.36, 0.07, 0.19, 0.97) both;
        border-color: rgba(244, 63, 94, 0.85) !important;
        box-shadow: 0 0 36px rgba(244, 63, 94, 0.3) !important;
    }
    .mosaic-tile { transition: all 0.24s cubic-bezier(0.22, 1, 0.36, 1); }
    .mosaic-tile-lit {
        border-color: rgba(16, 185, 129, 0.85) !important;
        background: radial-gradient(circle at 50% 45%, rgba(16, 185, 129, 0.32), rgba(6, 182, 212, 0.14) 60%, rgba(2, 6, 23, 0.94)) !important;
        box-shadow: inset 0 0 26px rgba(16, 185, 129, 0.3), 0 0 18px rgba(16, 185, 129, 0.22);
    }
    .mosaic-tile-denied {
        border-color: rgba(244, 63, 94, 0.85) !important;
        background: rgba(244, 63, 94, 0.22) !important;
    }

    @keyframes creditMarquee {
        from { transform: translateX(0); }
        to { transform: translateX(-50%); }
    }
    .credit-marquee-track {
        animation: creditMarquee 16s linear infinite;
        will-change: transform;
    }
    .credit-marquee {
        -webkit-mask-image: linear-gradient(90deg, transparent, #000 12%, #000 88%, transparent);
        mask-image: linear-gradient(90deg, transparent, #000 12%, #000 88%, transparent);
    }

    @media (prefers-reduced-motion: reduce) {
        .dual-ring-cw-l, .dual-ring-ccw-l, .dual-ring-cw-r, .dual-ring-ccw-r,
        .dual-orbit-cw, .dual-orbit-ccw, .dual-sonar {
            animation: none !important;
        }
        .credit-marquee-track {
            animation: none !important;
            justify-content: center;
        }
    }
</style>

<div class="min-h-screen flex flex-col items-center justify-center px-4 py-8 relative overflow-hidden bg-slate-100 dark:bg-[#0A0807]"
     @mousemove.window="handleMouseMove($event)"
     x-data="{
         showPassword: false,
         submitting: false,
         passFocused: false,
         userFocused: false,
         blinking: false,
         bgMode: 'mesh',
         loginGranted: false,
         loginDenied: false,
         ajaxError: '',
         mosaicActive: false,
         mosaicStates: Array(16).fill('standby'),
         leftX: 0,
         leftY: 0,
         rightX: 0,
         rightY: 0,
         blinkTimer: null,
         bgTimer: null,
         rafId: null,
         init() {
             this.startBackgroundEngines();
             this.bgTimer = setInterval(() => {
                 this.bgMode = this.bgMode === 'mesh' ? 'matrix' : 'mesh';
             }, 8000);
             this.blinkTimer = setInterval(() => {
                 if (!this.passFocused) {
                     this.blinking = true;
                     setTimeout(() => { this.blinking = false; }, 170);
                 }
             }, 4400);
         },
         toggleBgManual() {
             this.bgMode = this.bgMode === 'mesh' ? 'matrix' : 'mesh';
             if (this.bgTimer) {
                 clearInterval(this.bgTimer);
                 this.bgTimer = setInterval(() => {
                     this.bgMode = this.bgMode === 'mesh' ? 'matrix' : 'mesh';
                 }, 8000);
             }
         },
         toggleTheme() {
             const next = this.theme === 'dark' ? 'light' : 'dark';
             this.theme = next;
             localStorage.setItem('cctv_theme', next);
         },
         get eyeClass() {
             if (this.passFocused && !this.showPassword) return 'dual-eyes-closed';
             if (this.passFocused && this.showPassword) return 'dual-eyes-peek';
             if (this.blinking) return 'dual-eyes-blink';
             return '';
         },
         get ledColor() {
             if (this.passFocused && !this.showPassword) return '#FB923C';
             if (this.passFocused && this.showPassword) return '#D3A65E';
             return '#4FA383';
         },
         get statusBadge() {
             if (this.passFocused && !this.showPassword) return 'PRIVACY CLOSED';
             if (this.passFocused && this.showPassword) return 'RIGHT EYE PEEKING';
             if (this.userFocused) return 'SCANNING OPERATOR';
             return 'DUAL OPTIC TRACKING';
         },
         get captionText() {
             if (this.passFocused && !this.showPassword) return 'KEDUA MATA TERTUTUP RAPAT · MODE PRIVASI';
             if (this.passFocused && this.showPassword) return 'MATA KANAN MENGINTIP · SANDI TERLIHAT';
             if (this.userFocused) return 'KEDUA SENSOR MEMINDAI IDENTITAS OPERATOR...';
             return 'GERAKKAN KURSOR · KLIK SANDI UNTUK MODE PRIVASI';
         },
         handleMouseMove(e) {
             if (this.passFocused && !this.showPassword) return;
             const svg = this.$refs.dualSvg;
             if (!svg) return;
             const rect = svg.getBoundingClientRect();
             const calc = (cxRatio) => {
                 const cx = rect.left + rect.width * cxRatio;
                 const cy = rect.top + rect.height * 0.5;
                 const dx = e.clientX - cx;
                 const dy = e.clientY - cy;
                 const angle = Math.atan2(dy, dx);
                 const dist = Math.min(Math.hypot(dx, dy) / 18, 11);
                 return {
                     x: Number((Math.cos(angle) * dist).toFixed(1)),
                     y: Number((Math.sin(angle) * dist * 0.65).toFixed(1)),
                 };
             };
             const l = calc(0.28);
             const r = calc(0.72);
             this.leftX = l.x;
             this.leftY = l.y;
             this.rightX = r.x;
             this.rightY = r.y;
         },
         focusUser() {
             this.userFocused = true;
             this.passFocused = false;
             this.leftX = 10;
             this.leftY = 1;
             this.rightX = 10;
             this.rightY = 1;
         },
         togglePasswordVisibility() {
             this.showPassword = !this.showPassword;
             this.passFocused = true;
             this.$nextTick(() => {
                 if (this.$refs.passInput) this.$refs.passInput.focus();
             });
         },
         startBackgroundEngines() {
             const meshCanvas = this.$refs.meshCanvas;
             const rainCanvas = this.$refs.rainCanvas;
             if (!meshCanvas || !rainCanvas) return;
             const mCtx = meshCanvas.getContext('2d');
             const rCtx = rainCanvas.getContext('2d');
             if (!mCtx || !rCtx) return;

             const resize = () => {
                 meshCanvas.width = window.innerWidth;
                 meshCanvas.height = window.innerHeight;
                 rainCanvas.width = window.innerWidth;
                 rainCanvas.height = window.innerHeight;
             };
             resize();
             window.addEventListener('resize', resize);

             const nodeCount = Math.min(48, Math.max(24, Math.floor(window.innerWidth / 34)));
             const nodes = Array.from({ length: nodeCount }, () => ({
                 x: Math.random() * meshCanvas.width,
                 y: Math.random() * meshCanvas.height,
                 vx: (Math.random() - 0.5) * 0.55,
                 vy: (Math.random() - 0.5) * 0.55,
             }));

             const colCount = Math.min(54, Math.max(24, Math.floor(window.innerWidth / 28)));
             const drops = Array.from({ length: colCount }, () => Math.random() * 30);
             const chars = '01CAM-617510682LIVE';

             const render = () => {
                 const isDark = this.theme === 'dark';

                 if (this.bgMode === 'mesh') {
                     mCtx.clearRect(0, 0, meshCanvas.width, meshCanvas.height);
                     for (let i = 0; i < nodes.length; i++) {
                         const n = nodes[i];
                         n.x += n.vx;
                         n.y += n.vy;
                         if (n.x < 0 || n.x > meshCanvas.width) n.vx *= -1;
                         if (n.y < 0 || n.y > meshCanvas.height) n.vy *= -1;

                         mCtx.fillStyle = isDark ? 'rgba(251,146,60,0.7)' : 'rgba(194,65,12,0.55)';
                         mCtx.beginPath();
                         mCtx.arc(n.x, n.y, 2.2, 0, Math.PI * 2);
                         mCtx.fill();

                         for (let j = i + 1; j < nodes.length; j++) {
                             const m = nodes[j];
                             const dist = Math.hypot(n.x - m.x, n.y - m.y);
                             if (dist < 140) {
                                 const alpha = ((1 - dist / 140) * (isDark ? 0.34 : 0.24)).toFixed(3);
                                 mCtx.strokeStyle = isDark
                                     ? 'rgba(16,185,129,' + alpha + ')'
                                     : 'rgba(14,116,144,' + alpha + ')';
                                 mCtx.lineWidth = 1;
                                 mCtx.beginPath();
                                 mCtx.moveTo(n.x, n.y);
                                 mCtx.lineTo(m.x, m.y);
                                 mCtx.stroke();
                             }
                         }
                     }
                 } else {
                     rCtx.fillStyle = isDark ? 'rgba(3,7,18,0.12)' : 'rgba(241,245,249,0.18)';
                     rCtx.fillRect(0, 0, rainCanvas.width, rainCanvas.height);
                     rCtx.fillStyle = isDark ? 'rgba(251,146,60,0.55)' : 'rgba(194,65,12,0.45)';
                     rCtx.font = '11px monospace';
                     const colStep = rainCanvas.width / colCount;
                     for (let i = 0; i < drops.length; i++) {
                         const ch = chars[Math.floor(Math.random() * chars.length)];
                         rCtx.fillText(ch, i * colStep, drops[i] * 16);
                         if (drops[i] * 16 > rainCanvas.height && Math.random() > 0.965) {
                             drops[i] = 0;
                         }
                         drops[i] += 0.35;
                     }
                 }

                 this.rafId = requestAnimationFrame(render);
             };

             this.rafId = requestAnimationFrame(render);
         },
         async submitLogin(event) {
             if (this.submitting || this.loginGranted) return;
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
                     this.loginGranted = true;
                     this.mosaicActive = true;
                     this.mosaicStates = Array(16).fill('standby');
                     const targetUrl = data.redirect || '/';
                     for (let i = 0; i < 16; i++) {
                         setTimeout(() => {
                             this.mosaicStates[i] = 'lit';
                         }, i * 42);
                     }
                     setTimeout(() => {
                         window.location.href = targetUrl;
                     }, 16 * 42 + 280);
                     return;
                 }

                 if (res.status === 419) {
                     this.ajaxError = 'Sesi halaman login sudah kedaluwarsa. Memuat ulang halaman...';
                     setTimeout(() => window.location.reload(), 900);
                     return;
                 }

                 const firstFieldError = data.errors
                     ? Object.values(data.errors).flat().find(Boolean)
                     : null;
                 const errMsg = firstFieldError
                     || data.message
                     || 'Kredensial tidak valid. Periksa username/email dan kata sandi akun Anda (Admin/Viewer).';
                 this.ajaxError = errMsg;
                 this.loginDenied = true;
                 this.mosaicActive = true;
                 this.mosaicStates = Array(16).fill('denied');
                 setTimeout(() => {
                     this.mosaicActive = false;
                     this.mosaicStates = Array(16).fill('standby');
                     this.loginDenied = false;
                 }, 650);
             } catch (_) {
                 form.submit();
             } finally {
                 if (!this.loginGranted) {
                     this.submitting = false;
                 }
             }
         }
     }">

    {{-- OPSI 6: 16-Screen CCTV Mosaic Wall Activation Overlay --}}
    <div x-show="mosaicActive" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-40 grid grid-cols-2 sm:grid-cols-4 grid-rows-4 gap-1.5 p-1.5 bg-[#0A0807]/95 pointer-events-none select-none">
        <template x-for="(state, idx) in mosaicStates" :key="idx">
            <div class="mosaic-tile rounded-lg border flex flex-col justify-between p-2.5 font-mono text-[10px]"
                 :class="state === 'lit'
                     ? 'mosaic-tile-lit text-emerald-300'
                     : (state === 'denied'
                         ? 'mosaic-tile-denied text-rose-300'
                         : 'border-cyan-500/20 bg-slate-900/60 text-slate-500')">
                <div class="flex items-center justify-between">
                    <span x-text="'CAM-' + String(idx + 1).padStart(2, '0')"></span>
                    <span class="w-1.5 h-1.5 rounded-full"
                          :class="state === 'lit' ? 'bg-emerald-400 animate-ping' : (state === 'denied' ? 'bg-rose-500' : 'bg-slate-700')"></span>
                </div>
                <div class="tracking-wider font-semibold"
                     x-text="state === 'lit' ? '● ONLINE // FEED ACTIVE' : (state === 'denied' ? '✕ ACCESS LOCKED' : 'STANDBY')"></div>
            </div>
        </template>
    </div>

    {{-- Center HUD Status Banner When 16-Channel Wall Activates --}}
    <div x-show="loginGranted" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-90"
         x-transition:enter-end="opacity-100 scale-100"
         class="fixed inset-0 z-50 flex items-center justify-center pointer-events-none">
        <div class="px-6 py-4 rounded-2xl bg-slate-950/90 border border-emerald-400/60 shadow-[0_0_45px_rgba(16,185,129,0.45)] text-center font-mono">
            <div class="text-xs text-emerald-400 font-bold tracking-[0.22em] animate-pulse">● ACCESS GRANTED</div>
            <div class="text-lg sm:text-xl font-extrabold text-white mt-1">MENGAKTIFKAN 16-CH CCTV WALL...</div>
        </div>
    </div>

    {{-- ANIMATED BACKGROUND LAYER 1: JARINGAN NODE RADAR + SONAR --}}
    <div class="fixed inset-0 pointer-events-none transition-opacity duration-1000 z-0"
         :class="bgMode === 'mesh' ? 'opacity-100' : 'opacity-0'">
        <canvas x-ref="meshCanvas" class="w-full h-full block"></canvas>
        <div class="absolute inset-0 flex items-center justify-center">
            <div class="w-72 h-72 sm:w-96 sm:h-96 rounded-full border border-cyan-500/30 dark:border-cyan-400/25 dual-sonar"></div>
        </div>
    </div>

    {{-- ANIMATED BACKGROUND LAYER 3: ORBITAL HUD + MATRIX TELEMETRY --}}
    <div class="fixed inset-0 pointer-events-none transition-opacity duration-1000 z-0 overflow-hidden"
         :class="bgMode === 'matrix' ? 'opacity-100' : 'opacity-0'">
        <canvas x-ref="rainCanvas" class="w-full h-full block opacity-75"></canvas>
        <svg viewBox="0 0 800 600" class="absolute inset-0 w-full h-full opacity-45">
            <circle cx="400" cy="300" r="240" fill="none" stroke="rgba(251,146,60,0.32)" stroke-width="1.3" stroke-dasharray="16 12" class="dual-orbit-cw" />
            <circle cx="400" cy="300" r="190" fill="none" stroke="rgba(251,146,60,0.22)" stroke-width="1.1" stroke-dasharray="8 10" class="dual-orbit-ccw" />
        </svg>
    </div>

    {{-- Top-right Controls: Background Switcher + Theme Toggle --}}
    <div class="fixed top-4 right-4 z-20 flex items-center gap-2">
        <button type="button"
                @click="toggleBgManual()"
                title="Ganti Background Animasi (Otomatis bergantian tiap 8 detik)"
                class="hud-glass border border-slate-300 dark:border-cyan-500/30 rounded-lg px-3 py-2 text-[11px] font-mono flex items-center gap-2 hover:border-cyan-500 transition-all duration-200 cursor-pointer">
            <span class="w-2 h-2 rounded-full bg-cyan-400 animate-pulse"></span>
            <span x-text="bgMode === 'mesh' ? 'BG: NODE RADAR' : 'BG: ORBITAL MATRIX'"></span>
        </button>

        <button type="button"
                @click="toggleTheme()"
                class="hud-glass border border-slate-300 dark:border-cyan-500/30 rounded-lg px-3 py-2 text-xs font-mono flex items-center gap-2 hover:border-cyan-500 transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400 cursor-pointer">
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

    {{-- Split-Screen Dual Sentinel Eye Login Card --}}
    <div class="relative z-10 w-full max-w-4xl hud-bracket border border-slate-300/90 dark:border-cyan-400/35 bg-white/80 dark:bg-slate-950/75 backdrop-blur-xl rounded-2xl shadow-[0_24px_64px_rgba(0,0,0,0.45)] overflow-hidden grid grid-cols-1 lg:grid-cols-12 transition-all duration-500"
         :class="[loginGranted ? 'opacity-0 scale-95 blur-sm pointer-events-none' : 'opacity-100 scale-100', loginDenied ? 'login-denied-shake' : '']">

        {{-- Left Column: Interactive Dual Sentinel Cyber Eyes --}}
        <div class="lg:col-span-6 p-6 sm:p-8 flex flex-col justify-between relative overflow-hidden border-b lg:border-b-0 lg:border-r border-slate-200 dark:border-cyan-500/20 bg-slate-100/75 dark:bg-[#120E0B]/75">
            <div class="absolute -top-16 -left-16 w-56 h-56 rounded-full bg-cyan-500/15 blur-3xl pointer-events-none"></div>
            <div class="absolute -bottom-16 -right-16 w-56 h-56 rounded-full bg-amber-500/10 blur-3xl pointer-events-none"></div>

            {{-- Top Sensor Status --}}
            <div class="flex items-center justify-between gap-2 relative z-10">
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-md bg-cyan-500/10 border border-cyan-500/30 text-cyan-700 dark:text-cyan-300 font-mono text-[11px] font-semibold tracking-wider">
                    <span class="w-2 h-2 rounded-full animate-pulse" :style="'background-color: ' + ledColor"></span>
                    <span>DUAL SENTINEL · 2× OPTIC</span>
                </div>
                <span class="font-mono text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-900/10 dark:bg-black/45 border border-slate-300 dark:border-slate-800"
                      :class="passFocused && !showPassword ? 'text-rose-500 dark:text-rose-400' : (passFocused && showPassword ? 'text-amber-600 dark:text-amber-400' : 'text-slate-600 dark:text-slate-300')"
                      x-text="statusBadge"></span>
            </div>

            {{-- Animated Dual Sentinel Cyber Eyes SVG --}}
            <div class="relative z-10 my-5 flex flex-col items-center justify-center">
                <svg x-ref="dualSvg"
                     viewBox="0 0 280 150"
                     class="w-full max-w-[310px] h-40 select-none"
                     :class="eyeClass">
                    <defs>
                        <clipPath id="dualClipLeft"><path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z" /></clipPath>
                        <clipPath id="dualClipRight"><path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z" /></clipPath>
                        <radialGradient id="dualSentinelIris" cx="50%" cy="50%" r="50%">
                            <stop offset="0%" stop-color="#020617" />
                            <stop offset="44%" stop-color="#9A3412" />
                            <stop offset="80%" stop-color="#FB923C" />
                            <stop offset="100%" stop-color="#5C1F0D" />
                        </radialGradient>
                    </defs>

                    {{-- Outer HUD Corner Brackets --}}
                    <path d="M10,40 L10,24 L26,24 M270,40 L270,24 L254,24 M10,110 L10,126 L26,126 M270,110 L270,126 L254,126"
                          fill="none" stroke="rgba(251,146,60,0.45)" stroke-width="1.5" stroke-linecap="round" />

                    {{-- Optical Bridge Between Eyes --}}
                    <line x1="134" y1="75" x2="146" y2="75" stroke="#FB923C" stroke-width="2" opacity="0.75" />
                    <circle cx="140" cy="75" r="3" :fill="ledColor" class="animate-pulse" />

                    {{-- LEFT EYE --}}
                    <path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z" fill="#150F0B" stroke="#FB923C" stroke-width="2" />
                    <g clip-path="url(#dualClipLeft)">
                        <line x1="16" y1="75" x2="134" y2="75" stroke="rgba(251,146,60,0.14)" stroke-width="1" />
                        <line x1="78" y1="24" x2="78" y2="126" stroke="rgba(251,146,60,0.14)" stroke-width="1" />
                        <g :style="'transform: translate(' + leftX + 'px, ' + leftY + 'px); transition: transform 0.08s ease-out;'">
                            <circle cx="78" cy="75" r="26" fill="none" stroke="rgba(251,146,60,0.45)" stroke-width="1.3" stroke-dasharray="6 5" class="dual-ring-cw-l" />
                            <circle cx="78" cy="75" r="20" fill="url(#dualSentinelIris)" stroke="#FDBA74" stroke-width="1.4" />
                            <circle cx="78" cy="75" r="14" fill="none" stroke="rgba(16,185,129,0.85)" stroke-width="1.1" stroke-dasharray="3 3" class="dual-ring-ccw-l" />
                            <circle cx="78" cy="75" r="8.5" fill="#020617" stroke="#C2410C" stroke-width="1.1" />
                            <circle cx="74" cy="70" r="2.8" fill="rgba(255,255,255,0.88)" />
                            <circle cx="83" cy="80" r="1.3" fill="rgba(103,232,249,0.85)" />
                        </g>
                        <rect class="dual-lid dual-lid-l-top" x="12" y="-12" width="126" height="46" fill="#150F0B" stroke="#FB923C" stroke-width="1.5" />
                        <rect class="dual-lid dual-lid-l-bot" x="12" y="116" width="126" height="46" fill="#150F0B" stroke="#FB923C" stroke-width="1.5" />
                    </g>

                    {{-- RIGHT EYE --}}
                    <path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z" fill="#150F0B" stroke="#FB923C" stroke-width="2" />
                    <g clip-path="url(#dualClipRight)">
                        <line x1="146" y1="75" x2="264" y2="75" stroke="rgba(251,146,60,0.14)" stroke-width="1" />
                        <line x1="202" y1="24" x2="202" y2="126" stroke="rgba(251,146,60,0.14)" stroke-width="1" />
                        <g :style="'transform: translate(' + rightX + 'px, ' + rightY + 'px); transition: transform 0.08s ease-out;'">
                            <circle cx="202" cy="75" r="26" fill="none" stroke="rgba(251,146,60,0.45)" stroke-width="1.3" stroke-dasharray="6 5" class="dual-ring-cw-r" />
                            <circle cx="202" cy="75" r="20" fill="url(#dualSentinelIris)" stroke="#FDBA74" stroke-width="1.4" />
                            <circle cx="202" cy="75" r="14" fill="none" stroke="rgba(16,185,129,0.85)" stroke-width="1.1" stroke-dasharray="3 3" class="dual-ring-ccw-r" />
                            <circle cx="202" cy="75" r="8.5" fill="#020617" stroke="#C2410C" stroke-width="1.1" />
                            <circle cx="198" cy="70" r="2.8" fill="rgba(255,255,255,0.88)" />
                            <circle cx="207" cy="80" r="1.3" fill="rgba(103,232,249,0.85)" />
                        </g>
                        <rect class="dual-lid dual-lid-r-top" x="142" y="-12" width="126" height="46" fill="#150F0B" stroke="#FB923C" stroke-width="1.5" />
                        <rect class="dual-lid dual-lid-r-bot" x="142" y="116" width="126" height="46" fill="#150F0B" stroke="#FB923C" stroke-width="1.5" />
                    </g>
                </svg>

                <div class="w-full text-center px-3 py-1.5 rounded-lg bg-slate-900/90 dark:bg-black/60 border border-cyan-500/30 text-[11px] font-mono text-cyan-300 tracking-wide"
                     x-text="captionText"></div>
            </div>

            {{-- Live Database Telemetry --}}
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
                         :class="passFocused && !showPassword ? 'text-rose-500 dark:text-rose-400' : (passFocused && showPassword ? 'text-amber-600 dark:text-amber-400' : 'text-slate-700 dark:text-slate-200')"
                         x-text="passFocused && !showPassword ? 'TERKUNCI' : (passFocused && showPassword ? 'MENGINTIP' : 'AKTIF')"></div>
                </div>
            </div>
        </div>

        {{-- Right Column: Login Form --}}
        <div class="lg:col-span-6 p-6 sm:p-8 flex flex-col justify-center bg-white/85 dark:bg-[#150F0B]/85">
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
                    <p class="text-xs text-slate-500 dark:text-slate-400">Otorisasi Admin &amp; Viewer untuk akses kendali video terpadu</p>
                </div>
            </div>

            @if ($errors->any())
                <div class="mb-5 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-700 dark:text-rose-300 font-mono">
                    {{ $errors->first() }}
                </div>
            @endif

            <div x-show="ajaxError" x-cloak
                 class="mb-5 rounded-lg border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-700 dark:text-rose-300 font-mono"
                 x-text="ajaxError"></div>

            <form method="POST" action="{{ route('login.attempt') }}" @submit.prevent="submitLogin($event)" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-mono uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                        Username / Email (Admin / Viewer)
                    </label>
                    <input id="email"
                           name="email"
                           type="text"
                           value="{{ old('email') }}"
                           required
                           autofocus
                           autocomplete="username"
                           @focus="focusUser()"
                           @blur="userFocused = false"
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
                        class="w-full rounded-lg bg-gradient-to-r from-[#C2410C] via-[#EA580C] to-[#9A3412] hover:from-[#EA580C] hover:via-[#FB923C] hover:to-[#C2410C] text-[#FFF7ED] font-bold text-sm py-2.5 px-4 shadow-[0_6px_20px_rgba(194,65,12,0.32)] transition-all duration-200 flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer">
                    <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span x-text="submitting ? 'MEMVERIFIKASI OTORISASI...' : 'BUKA AKSES COMMAND CENTER'"></span>
                </button>
            </form>
        </div>
    </div>

    <div class="relative z-10 mt-6 flex flex-col items-center gap-2">
        <div class="credit-marquee w-[min(90vw,720px)] overflow-hidden rounded-full border border-slate-300/70 bg-white/60 py-1.5 dark:border-cyan-500/25 dark:bg-cyan-500/5">
            <div class="credit-marquee-track flex w-max font-mono text-[10px] uppercase tracking-[0.3em] text-cyan-600 dark:text-cyan-400/80">
                <span class="shrink-0 px-6">Created by xZeyyOne</span>
                <span class="shrink-0 px-6" aria-hidden="true">Created by xZeyyOne</span>
                <span class="shrink-0 px-6" aria-hidden="true">Created by xZeyyOne</span>
                <span class="shrink-0 px-6" aria-hidden="true">Created by xZeyyOne</span>
            </div>
        </div>
    </div>
</div>
@endsection
