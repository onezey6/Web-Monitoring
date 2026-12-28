@extends('layouts.app')

@section('title', 'SYSTEM LOCKED // MONITORBOS COMMAND CENTER')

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

    @keyframes logoDroneHover {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-2px); }
    }
    @keyframes logoSignalFlow {
        0% { stroke-dashoffset: 24; }
        100% { stroke-dashoffset: 0; }
    }
    @keyframes logoRecPulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.25; }
    }
    .logo-drone-hover { animation: logoDroneHover 2.4s ease-in-out infinite; }
    .logo-sig-flow { stroke-dasharray: 4 4; animation: logoSignalFlow 1.2s linear infinite; }
    .logo-rec-dot { animation: logoRecPulse 1.4s ease-in-out infinite; }

    @media (prefers-reduced-motion: reduce) {
        .dual-ring-cw-l, .dual-ring-ccw-l, .dual-ring-cw-r, .dual-ring-ccw-r,
        .dual-orbit-cw, .dual-orbit-ccw, .dual-sonar,
        .logo-drone-hover, .logo-sig-flow, .logo-rec-dot {
            animation: none !important;
        }
        .credit-marquee-track {
            animation: none !important;
            justify-content: center;
        }
    }

    html.dark input:-webkit-autofill,
    html.dark input:-webkit-autofill:hover,
    html.dark input:-webkit-autofill:focus {
        -webkit-text-fill-color: #ffffff;
        -webkit-box-shadow: 0 0 0px 1000px rgba(4, 18, 10, 0.92) inset;
        transition: background-color 5000s ease-in-out 0s;
    }
</style>

<div class="min-h-screen flex flex-col items-center justify-center px-3 sm:px-4 pt-16 pb-6 sm:py-8 relative overflow-hidden bg-slate-100 dark:bg-[#040705]"
     @mousemove.window="handleMouseMove($event)"
     x-data="{
         showPassword: false,
         submitting: false,
         passFocused: false,
         userFocused: false,
         blinking: false,
         loginGranted: false,
         loginDenied: false,
         ajaxError: '',
         mosaicActive: false,
         mosaicStates: Array(16).fill('standby'),
         leftX: 0,
         leftY: 0,
         rightX: 0,
         rightY: 0,
         mouseX: window.innerWidth / 2,
         mouseY: window.innerHeight / 2,
         blinkTimer: null,
         rafId: null,
         init() {
             this.startBackgroundEngines();
             this.blinkTimer = setInterval(() => {
                 if (!this.passFocused) {
                     this.blinking = true;
                     setTimeout(() => { this.blinking = false; }, 170);
                 }
             }, 4400);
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
             if (this.passFocused && !this.showPassword) return '#EF4444';
             if (this.passFocused && this.showPassword) return '#F59E0B';
             return '#10B981';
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
             this.mouseX = e.clientX;
             this.mouseY = e.clientY;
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
             const bgCanvas = this.$refs.bgCanvas;
             if (!bgCanvas) return;
             const ctx = bgCanvas.getContext('2d');
             if (!ctx) return;

             let W = window.innerWidth;
             let H = window.innerHeight;
             let nodes = [];

             const initNodes = () => {
                 const count = Math.min(30, Math.max(18, Math.floor(W / 48)));
                 nodes = Array.from({ length: count }, (_, i) => ({
                     x: Math.random() * W,
                     y: Math.random() * H,
                     vx: (Math.random() - 0.5) * 0.62,
                     vy: (Math.random() - 0.5) * 0.62,
                     kind: i % 3 === 0 ? 'drone' : 'cctv',
                     ph: Math.random() * Math.PI * 2,
                 }));
             };

             const resize = () => {
                 W = bgCanvas.width = window.innerWidth;
                 H = bgCanvas.height = window.innerHeight;
                 initNodes();
             };
             resize();
             window.addEventListener('resize', resize);

             const drawDrone = (x, y, ang, sc, t, col, bodyFill) => {
                 ctx.save();
                 ctx.translate(x, y);
                 ctx.rotate(ang);
                 ctx.scale(sc, sc);
                 ctx.strokeStyle = col;
                 ctx.lineWidth = 2;
                 ctx.beginPath();
                 ctx.moveTo(-14, -14); ctx.lineTo(14, 14);
                 ctx.moveTo(14, -14); ctx.lineTo(-14, 14);
                 ctx.stroke();

                 ctx.fillStyle = bodyFill;
                 ctx.strokeStyle = col;
                 ctx.lineWidth = 1.6;
                 ctx.beginPath();
                 ctx.rect(-6, -8, 12, 16);
                 ctx.fill();
                 ctx.stroke();

                 ctx.fillStyle = '#F59E0B';
                 ctx.beginPath();
                 ctx.arc(0, -8, 2.2, 0, Math.PI * 2);
                 ctx.fill();

                 [[-14, -14], [14, -14], [14, 14], [-14, 14]].forEach(([ax, ay], i) => {
                     ctx.strokeStyle = col + '66';
                     ctx.lineWidth = 1.1;
                     ctx.beginPath();
                     ctx.arc(ax, ay, 7.5, 0, Math.PI * 2);
                     ctx.stroke();

                     const s = t * 0.03 * (i % 2 === 0 ? 1 : -1) + i;
                     ctx.strokeStyle = '#E2E8F0';
                     ctx.lineWidth = 1.3;
                     ctx.beginPath();
                     ctx.moveTo(ax + Math.cos(s) * 6.5, ay + Math.sin(s) * 6.5);
                     ctx.lineTo(ax - Math.cos(s) * 6.5, ay - Math.sin(s) * 6.5);
                     ctx.stroke();
                 });
                 ctx.restore();
             };

             const drawCctvNode = (x, y, sweep, sc, col, bodyFill) => {
                 ctx.save();
                 ctx.translate(x, y);
                 const len = 76 * sc;
                 const g = ctx.createRadialGradient(0, 0, 4, 0, 0, len);
                 g.addColorStop(0, col + '44');
                 g.addColorStop(1, col + '00');
                 ctx.fillStyle = g;
                 ctx.beginPath();
                 ctx.moveTo(0, 0);
                 ctx.arc(0, 0, len, sweep - 0.34, sweep + 0.34);
                 ctx.closePath();
                 ctx.fill();

                 ctx.fillStyle = bodyFill;
                 ctx.strokeStyle = col;
                 ctx.lineWidth = 1.8;
                 ctx.beginPath();
                 ctx.arc(0, 0, 9 * sc, 0, Math.PI * 2);
                 ctx.fill();
                 ctx.stroke();

                 ctx.rotate(sweep);
                 ctx.fillStyle = col;
                 ctx.fillRect(-4 * sc, -2.5 * sc, 7 * sc, 5 * sc);
                 ctx.beginPath();
                 ctx.moveTo(3 * sc, -1.8 * sc);
                 ctx.lineTo(6.5 * sc, -3.2 * sc);
                 ctx.lineTo(6.5 * sc, 3.2 * sc);
                 ctx.lineTo(3 * sc, 1.8 * sc);
                 ctx.closePath();
                 ctx.fill();
                 ctx.restore();
             };

             const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

             const render = (t) => {
                 const isDark = this.theme === 'dark';
                 const bodyFill = isDark ? '#04120A' : '#FFFFFF';
                 const cctvColor = isDark ? '#4ADE80' : '#15803D';
                 const droneColor = isDark ? '#F59E0B' : '#D97706';

                 ctx.fillStyle = isDark ? '#030A07' : '#EEF5F0';
                 ctx.fillRect(0, 0, W, H);

                 // Subtle Multi-Screen Telemetry Wall Grid & Waveforms
                 const cols = W < 640 ? 2 : 4;
                 const rows = 3;
                 const cw = W / cols;
                 const ch = H / rows;
                 for (let r = 0; r < rows; r++) {
                     for (let c = 0; c < cols; c++) {
                         ctx.strokeStyle = isDark ? 'rgba(74,222,128,0.07)' : 'rgba(21,128,61,0.08)';
                         ctx.lineWidth = 1;
                         ctx.strokeRect(c * cw + 12, r * ch + 12, cw - 24, ch - 24);
                         ctx.beginPath();
                         for (let px = 22; px < cw - 24; px += 10) {
                             const wy = r * ch + ch - 28 + Math.sin(px * 0.06 + t * 0.004 + r * 2 + c) * 7;
                             if (px === 22) ctx.moveTo(c * cw + px, wy);
                             else ctx.lineTo(c * cw + px, wy);
                         }
                         ctx.strokeStyle = (r + c) % 2 === 0
                             ? (isDark ? 'rgba(56,189,248,0.13)' : 'rgba(2,132,199,0.14)')
                             : (isDark ? 'rgba(74,222,128,0.13)' : 'rgba(21,128,61,0.14)');
                         ctx.stroke();
                     }
                 }

                 // Move & Connect CCTV + Drone Optical Constellation
                 for (let i = 0; i < nodes.length; i++) {
                     const n = nodes[i];
                     if (!reduceMotion) {
                         n.x += n.vx;
                         n.y += n.vy;
                         if (n.x < 30 || n.x > W - 30) n.vx *= -1;
                         if (n.y < 30 || n.y > H - 30) n.vy *= -1;
                     }

                     const md = Math.hypot(n.x - this.mouseX, n.y - this.mouseY);
                     if (md < 220) {
                         const ma = ((1 - md / 220) * (isDark ? 0.48 : 0.35)).toFixed(3);
                         ctx.strokeStyle = 'rgba(245,158,11,' + ma + ')';
                         ctx.lineWidth = 1.2;
                         ctx.beginPath();
                         ctx.moveTo(n.x, n.y);
                         ctx.lineTo(this.mouseX, this.mouseY);
                         ctx.stroke();
                     }

                     for (let j = i + 1; j < nodes.length; j++) {
                         const m = nodes[j];
                         const dist = Math.hypot(n.x - m.x, n.y - m.y);
                         if (dist < 180) {
                             const a = ((1 - dist / 180) * (isDark ? 0.38 : 0.25)).toFixed(3);
                             ctx.strokeStyle = (n.kind === 'drone' || m.kind === 'drone')
                                 ? 'rgba(56,189,248,' + a + ')'
                                 : (isDark ? 'rgba(74,222,128,' + a + ')' : 'rgba(21,128,61,' + a + ')');
                             ctx.lineWidth = 1;
                             ctx.beginPath();
                             ctx.moveTo(n.x, n.y);
                             ctx.lineTo(m.x, m.y);
                             ctx.stroke();
                         }
                     }
                 }

                 for (let i = 0; i < nodes.length; i++) {
                     const n = nodes[i];
                     if (n.kind === 'drone') {
                         drawDrone(n.x, n.y, Math.atan2(n.vy, n.vx) + Math.PI / 2, 0.78, t, droneColor, bodyFill);
                     } else {
                         const sweep = n.ph + Math.sin(t * 0.001 + n.ph) * 0.6;
                         drawCctvNode(n.x, n.y, sweep, 0.75, cctvColor, bodyFill);
                     }
                 }

                 if (!reduceMotion) {
                     this.rafId = requestAnimationFrame(render);
                 }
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
         class="fixed inset-0 z-40 grid grid-cols-2 sm:grid-cols-4 grid-rows-4 gap-1.5 p-1.5 bg-[#020A05]/95 pointer-events-none select-none">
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
            <div class="text-lg sm:text-xl font-extrabold text-white mt-1">MENGAKTIFKAN MONITORBOS COMMAND...</div>
        </div>
    </div>

    {{-- ANIMATED BACKGROUND OPSI 3: JARING OPTIK CCTV × DRONE & TELEMETRY WALL --}}
    <div class="fixed inset-0 pointer-events-none z-0">
        <canvas x-ref="bgCanvas" class="w-full h-full block"></canvas>
    </div>

    {{-- Top-right Theme Toggle --}}
    <div class="fixed top-3 right-3 sm:top-4 sm:right-4 z-20 flex items-center gap-2">
        <button type="button"
                @click="toggleTheme()"
                class="hud-glass border border-slate-300 dark:border-cyan-500/30 rounded-lg px-2.5 py-1.5 sm:px-3 sm:py-2 text-[11px] sm:text-xs font-mono flex items-center gap-1.5 sm:gap-2 hover:border-cyan-500 transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-400 cursor-pointer">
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

    {{-- Split-Screen Crystal Glass Transparent Login Card --}}
    <div class="relative z-10 w-full max-w-4xl hud-bracket border border-slate-300/80 dark:border-cyan-400/40 bg-white/45 dark:bg-[#04120A]/20 backdrop-blur-[5px] rounded-2xl shadow-[0_24px_64px_rgba(0,0,0,0.48),inset_0_1px_0_rgba(134,239,172,0.22)] overflow-hidden grid grid-cols-1 lg:grid-cols-12 transition-all duration-500"
         :class="[loginGranted ? 'opacity-0 scale-95 blur-sm pointer-events-none' : 'opacity-100 scale-100', loginDenied ? 'login-denied-shake' : '']">

        {{-- Left Column: Interactive Dual Sentinel Cyber Eyes --}}
        <div class="lg:col-span-6 px-4 py-4 sm:p-8 flex flex-col items-center justify-center relative overflow-hidden border-b lg:border-b-0 lg:border-r border-slate-200/70 dark:border-cyan-500/25 bg-white/25 dark:bg-[#020C07]/15">
            <div class="absolute -top-16 -left-16 w-56 h-56 rounded-full bg-cyan-500/15 blur-3xl pointer-events-none"></div>
            <div class="absolute -bottom-16 -right-16 w-56 h-56 rounded-full bg-emerald-500/15 blur-3xl pointer-events-none"></div>

            {{-- Animated Dual Sentinel Cyber Eyes SVG --}}
            <div class="relative z-10 w-full flex flex-col items-center justify-center">
                <svg x-ref="dualSvg"
                     viewBox="0 0 280 150"
                     class="w-full max-w-[240px] sm:max-w-[340px] h-28 sm:h-44 lg:h-48 select-none"
                     :class="eyeClass">
                    <defs>
                        <clipPath id="dualClipLeft"><path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z" /></clipPath>
                        <clipPath id="dualClipRight"><path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z" /></clipPath>
                        <radialGradient id="dualSentinelIris" cx="50%" cy="50%" r="50%">
                            <stop offset="0%" stop-color="#020617" />
                            <stop offset="44%" stop-color="#166534" />
                            <stop offset="80%" stop-color="#4ADE80" />
                            <stop offset="100%" stop-color="#052E16" />
                        </radialGradient>
                    </defs>

                    {{-- Outer HUD Corner Brackets --}}
                    <path d="M10,40 L10,24 L26,24 M270,40 L270,24 L254,24 M10,110 L10,126 L26,126 M270,110 L270,126 L254,126"
                          fill="none" stroke="rgba(74,222,128,0.45)" stroke-width="1.5" stroke-linecap="round" />

                    {{-- Optical Bridge Between Eyes --}}
                    <line x1="134" y1="75" x2="146" y2="75" stroke="#4ADE80" stroke-width="2" opacity="0.75" />
                    <circle cx="140" cy="75" r="3" :fill="ledColor" class="animate-pulse" />

                    {{-- LEFT EYE --}}
                    <path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z" fill="#04120A" stroke="#4ADE80" stroke-width="2" />
                    <g clip-path="url(#dualClipLeft)">
                        <line x1="16" y1="75" x2="134" y2="75" stroke="rgba(74,222,128,0.14)" stroke-width="1" />
                        <line x1="78" y1="24" x2="78" y2="126" stroke="rgba(74,222,128,0.14)" stroke-width="1" />
                        <g :style="'transform: translate(' + leftX + 'px, ' + leftY + 'px); transition: transform 0.08s ease-out;'">
                            <circle cx="78" cy="75" r="26" fill="none" stroke="rgba(74,222,128,0.45)" stroke-width="1.3" stroke-dasharray="6 5" class="dual-ring-cw-l" />
                            <circle cx="78" cy="75" r="20" fill="url(#dualSentinelIris)" stroke="#9BF6B0" stroke-width="1.4" />
                            <circle cx="78" cy="75" r="14" fill="none" stroke="rgba(16,185,129,0.85)" stroke-width="1.1" stroke-dasharray="3 3" class="dual-ring-ccw-l" />
                            <circle cx="78" cy="75" r="8.5" fill="#020617" stroke="#22C55E" stroke-width="1.1" />
                            <circle cx="74" cy="70" r="2.8" fill="rgba(255,255,255,0.88)" />
                            <circle cx="83" cy="80" r="1.3" fill="rgba(103,232,249,0.85)" />
                        </g>
                        <rect class="dual-lid dual-lid-l-top" x="12" y="-12" width="126" height="46" fill="#04120A" stroke="#4ADE80" stroke-width="1.5" />
                        <rect class="dual-lid dual-lid-l-bot" x="12" y="116" width="126" height="46" fill="#04120A" stroke="#4ADE80" stroke-width="1.5" />
                    </g>

                    {{-- RIGHT EYE --}}
                    <path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z" fill="#04120A" stroke="#4ADE80" stroke-width="2" />
                    <g clip-path="url(#dualClipRight)">
                        <line x1="146" y1="75" x2="264" y2="75" stroke="rgba(74,222,128,0.14)" stroke-width="1" />
                        <line x1="202" y1="24" x2="202" y2="126" stroke="rgba(74,222,128,0.14)" stroke-width="1" />
                        <g :style="'transform: translate(' + rightX + 'px, ' + rightY + 'px); transition: transform 0.08s ease-out;'">
                            <circle cx="202" cy="75" r="26" fill="none" stroke="rgba(74,222,128,0.45)" stroke-width="1.3" stroke-dasharray="6 5" class="dual-ring-cw-r" />
                            <circle cx="202" cy="75" r="20" fill="url(#dualSentinelIris)" stroke="#9BF6B0" stroke-width="1.4" />
                            <circle cx="202" cy="75" r="14" fill="none" stroke="rgba(16,185,129,0.85)" stroke-width="1.1" stroke-dasharray="3 3" class="dual-ring-ccw-r" />
                            <circle cx="202" cy="75" r="8.5" fill="#020617" stroke="#22C55E" stroke-width="1.1" />
                            <circle cx="198" cy="70" r="2.8" fill="rgba(255,255,255,0.88)" />
                            <circle cx="207" cy="80" r="1.3" fill="rgba(103,232,249,0.85)" />
                        </g>
                        <rect class="dual-lid dual-lid-r-top" x="142" y="-12" width="126" height="46" fill="#04120A" stroke="#4ADE80" stroke-width="1.5" />
                        <rect class="dual-lid dual-lid-r-bot" x="142" y="116" width="126" height="46" fill="#04120A" stroke="#4ADE80" stroke-width="1.5" />
                    </g>
                </svg>
            </div>
        </div>

        {{-- Right Column: Login Form (Crystal Glass Transparan) --}}
        <div class="lg:col-span-6 p-5 sm:p-8 flex flex-col justify-center bg-white/45 dark:bg-[#04100A]/25">
            {{-- OPSI B: Dual-Badge Logo (CCTV ↔ Drone) + MONITORBOS COMMAND CENTER --}}
            <div class="flex items-center gap-3 sm:gap-3.5 mb-4 sm:mb-6">
                <div class="h-12 px-2.5 rounded-xl bg-white/75 dark:bg-[#040F09]/80 border border-emerald-500/45 shadow-[0_0_20px_rgba(34,197,94,0.18)] flex items-center gap-1.5 shrink-0 backdrop-blur-sm">
                    {{-- Left: CCTV Camera --}}
                    <svg class="w-6 h-6 shrink-0" viewBox="0 0 28 28" fill="none" aria-hidden="true">
                        <polygon points="19,12 27,8 27,19 19,16" fill="rgba(74,222,128,0.28)" />
                        <rect x="3" y="9" width="14" height="9" rx="2" class="fill-emerald-950/90" stroke="#4ADE80" stroke-width="1.8" />
                        <polygon points="17,11 21,9.5 21,17.5 17,16" fill="#4ADE80" />
                        <circle cx="7" cy="12.5" r="1.4" fill="#F43F5E" class="logo-rec-dot" />
                        <path d="M8 18V22H13" stroke="#86EFAC" stroke-width="1.6" stroke-linecap="round" />
                    </svg>
                    {{-- Center: Active Uplink Signal --}}
                    <svg class="w-4 h-5 shrink-0" viewBox="0 0 18 24" fill="none" aria-hidden="true">
                        <line x1="1" y1="12" x2="17" y2="12" stroke="#38BDF8" stroke-width="1.8" class="logo-sig-flow" />
                        <circle cx="9" cy="12" r="2.2" fill="#38BDF8" />
                    </svg>
                    {{-- Right: Quadcopter Drone --}}
                    <svg class="w-6 h-6 shrink-0 logo-drone-hover" viewBox="0 0 32 32" fill="none" aria-hidden="true">
                        <line x1="6" y1="14" x2="26" y2="14" stroke="#F59E0B" stroke-width="2.2" stroke-linecap="round" />
                        <line x1="2" y1="10.5" x2="10.5" y2="10.5" stroke="#FDE68A" stroke-width="2" stroke-linecap="round" />
                        <line x1="21.5" y1="10.5" x2="30" y2="10.5" stroke="#FDE68A" stroke-width="2" stroke-linecap="round" />
                        <line x1="6.5" y1="10.5" x2="6.5" y2="14" stroke="#F59E0B" stroke-width="1.8" />
                        <line x1="25.5" y1="10.5" x2="25.5" y2="14" stroke="#F59E0B" stroke-width="1.8" />
                        <rect x="11" y="12" width="10" height="5.5" rx="2.2" fill="#F59E0B" />
                        <circle cx="16" cy="20" r="2.4" fill="#38BDF8" stroke="#031109" stroke-width="1" />
                        <path d="M11 23.5L13 17.5M21 23.5L19 17.5" stroke="#F59E0B" stroke-width="1.5" stroke-linecap="round" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-[22px] font-black tracking-tight leading-none text-slate-900 dark:text-white">
                        MONITOR<span class="text-emerald-600 dark:text-emerald-400">BOS</span>
                    </h1>
                    <div class="mt-1 font-mono text-[10px] font-bold tracking-[0.26em] text-amber-600 dark:text-amber-300 uppercase">
                        COMMAND CENTER
                    </div>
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
                           class="w-full rounded-lg border border-slate-300/90 dark:border-cyan-500/35 bg-white/70 dark:bg-[#020A06]/45 backdrop-blur-sm px-3.5 py-2.5 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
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
                               class="w-full rounded-lg border border-slate-300/90 dark:border-cyan-500/35 bg-white/70 dark:bg-[#020A06]/45 backdrop-blur-sm px-3.5 py-2.5 pr-11 text-sm font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-cyan-500 focus:outline-none focus:ring-2 focus:ring-cyan-500/20 transition-all">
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

                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <label class="inline-flex items-center gap-2 text-slate-600 dark:text-slate-400 cursor-pointer">
                        <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-700 text-cyan-500 focus:ring-cyan-500">
                        <span>Pertahankan sesi</span>
                    </label>
                    <span class="font-mono text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400">RATE LIMIT: 5/MIN</span>
                </div>

                <button type="submit"
                        :disabled="submitting"
                        class="w-full rounded-lg bg-gradient-to-r from-cyan-500 to-emerald-500 hover:from-cyan-400 hover:to-emerald-400 text-slate-950 font-bold text-sm py-2.5 px-4 shadow-[0_6px_20px_rgba(34,197,94,0.28)] transition-all duration-200 flex items-center justify-center gap-2 disabled:opacity-60 cursor-pointer">
                    <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span x-text="submitting ? 'MEMVERIFIKASI OTORISASI...' : 'BUKA AKSES MONITORBOS'"></span>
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
