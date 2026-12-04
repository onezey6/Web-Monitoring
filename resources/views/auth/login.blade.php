@extends('layouts.app')

@section('title', 'SYSTEM LOCKED // CCTV Command Center')

@section('content')
<style>
    .ember-page {
        --amber: #FF8A3D;
        --amber-dim: rgba(255, 138, 61, .13);
        --ember-bg: #0A0A0C;
        --ember-panel: #101013;
        --ember-line: #232329;
        --ember-line-2: #2E2E36;
        --ember-text: #EDEAE3;
        --ember-muted: #8B877E;
        --ember-dim: #5F5C56;
        background: var(--ember-bg);
        color: var(--ember-text);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        position: relative;
        isolation: isolate;
    }

    .ember-page::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -2;
        background-image:
            linear-gradient(to right, rgba(255, 255, 255, .022) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(255, 255, 255, .022) 1px, transparent 1px);
        background-size: 56px 56px;
        pointer-events: none;
    }

    .ember-page::after {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background: radial-gradient(520px 300px at 30% 46%, rgba(255, 138, 61, .07), transparent 65%);
        pointer-events: none;
    }

    .ember-head {
        flex: 0 0 54px;
        height: 54px;
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 0 18px;
        border-bottom: 1px solid var(--ember-line);
        background: #0C0C0F;
        position: relative;
        z-index: 20;
    }

    .ember-logo { display: flex; align-items: center; gap: 9px; }

    .ember-logo__mark {
        width: 30px;
        height: 30px;
        border-radius: 4px;
        background: var(--amber);
        color: #140A02;
        display: grid;
        place-items: center;
        font-family: 'JetBrains Mono', monospace;
        font-weight: 700;
        font-size: 12px;
    }

    .ember-logo__text b {
        display: block;
        font-size: 12.5px;
        letter-spacing: .14em;
        text-transform: uppercase;
        font-weight: 600;
        line-height: 1.1;
    }

    .ember-logo__text span {
        display: block;
        font-family: 'JetBrains Mono', monospace;
        font-size: 7px;
        letter-spacing: .22em;
        color: var(--ember-dim);
        margin-top: 2px;
    }

    .ember-head__mid {
        margin-left: 10px;
        padding-left: 16px;
        border-left: 1px solid var(--ember-line);
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .18em;
        text-transform: uppercase;
        color: var(--ember-dim);
        white-space: nowrap;
    }

    .ember-head__right { margin-left: auto; display: flex; align-items: center; gap: 10px; }

    .ember-lock {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: 1px solid rgba(248, 113, 113, .35);
        background: rgba(248, 113, 113, .08);
        color: #FFB4B4;
        border-radius: 3px;
        padding: 6px 10px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .14em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .ember-lock i {
        width: 5px;
        height: 5px;
        border-radius: 50%;
        background: #F87171;
        animation: emberPulse 2s ease-in-out infinite;
    }

    .ember-clock {
        font-family: 'JetBrains Mono', monospace;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .08em;
        color: var(--ember-text);
        white-space: nowrap;
    }

    .ember-clock em {
        font-style: normal;
        font-size: 8px;
        color: var(--ember-dim);
        letter-spacing: .2em;
        margin-left: 4px;
    }

    .ember-stage {
        flex: 1 1 auto;
        display: grid;
        place-items: center;
        padding: 26px;
        position: relative;
    }

    .ember-card {
        position: relative;
        width: min(1060px, 100%);
        min-height: 560px;
        display: grid;
        grid-template-columns: 1.04fr .96fr;
        border: 1px solid var(--ember-line-2);
        background: var(--ember-panel);
        border-radius: 3px;
        overflow: hidden;
        box-shadow: 0 40px 90px -50px rgba(0, 0, 0, .95);
        transition: opacity .35s ease, transform .35s ease, filter .35s ease;
    }

    .ember-card.is-granted { opacity: 0; transform: scale(.96); filter: blur(4px); pointer-events: none; }
    .ember-card.is-denied { animation: emberShake .45s cubic-bezier(.36, .07, .19, .97) both; border-color: rgba(244, 63, 94, .8); }

    .ember-visual {
        position: relative;
        overflow: hidden;
        border-right: 1px solid var(--ember-line-2);
        background:
            radial-gradient(70% 60% at 40% 44%, rgba(255, 138, 61, .13), transparent 62%),
            linear-gradient(160deg, #0D0C0B 0%, #121010 55%, #0B0B0D 100%);
        padding: 22px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 14px;
    }

    .ember-visual__grid {
        position: absolute;
        inset: 0;
        background-image:
            linear-gradient(to right, rgba(255, 255, 255, .03) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(255, 255, 255, .03) 1px, transparent 1px);
        background-size: 34px 34px;
        -webkit-mask-image: radial-gradient(70% 70% at 50% 50%, #000, transparent 78%);
        mask-image: radial-gradient(70% 70% at 50% 50%, #000, transparent 78%);
        pointer-events: none;
    }

    .ember-badges {
        position: relative;
        display: flex;
        gap: 7px;
        flex-wrap: wrap;
        z-index: 1;
    }

    .ember-badge {
        border: 1px solid var(--ember-line-2);
        border-radius: 2px;
        padding: 5px 9px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 7.5px;
        letter-spacing: .16em;
        text-transform: uppercase;
        color: var(--ember-muted);
        background: rgba(21, 21, 25, .7);
        white-space: nowrap;
    }

    .ember-badge.is-on {
        border-color: rgba(255, 138, 61, .4);
        color: var(--amber);
        background: var(--amber-dim);
    }

    .ember-eyes {
        position: absolute;
        inset: 0;
        display: grid;
        place-items: center;
        padding: 26px;
        z-index: 0;
    }

    .ember-eyes svg {
        width: min(380px, 82%);
        height: auto;
        filter: drop-shadow(0 20px 44px rgba(0, 0, 0, .55));
        overflow: visible;
    }

    .ember-eyes .e-bracket { stroke: rgba(255, 138, 61, .45); stroke-width: 1.5; stroke-linecap: round; fill: none; }
    .ember-eyes .e-bridge { stroke: var(--amber); stroke-width: 2; opacity: .75; }
    .ember-eyes .e-led { fill: var(--amber); animation: emberPulse 2s ease-in-out infinite; }
    .ember-eyes .e-sclera { fill: #0F0D0B; stroke: var(--amber); stroke-width: 2; }
    .ember-eyes .e-cross { stroke: rgba(255, 138, 61, .14); stroke-width: 1; }
    .ember-eyes .e-ring { fill: none; stroke: rgba(255, 138, 61, .45); stroke-width: 1.3; }
    .ember-eyes .e-ring.is-inner { stroke: rgba(255, 178, 122, .8); }
    .ember-eyes .e-dash { stroke-dasharray: 6 5; }
    .ember-eyes .e-ring.is-inner.e-dash { stroke-dasharray: 3 3; }
    .ember-eyes .e-iris { stroke: #FFC59B; stroke-width: 1.4; }
    .ember-eyes .e-pupil { fill: #0A0A0C; stroke: #FFC59B; stroke-width: 1.1; }
    .ember-eyes .e-glint { fill: rgba(255, 255, 255, .9); }
    .ember-eyes .e-spark { fill: rgba(255, 197, 155, .9); }

    .ember-eyes .e-lid {
        fill: #0F0D0B;
        stroke: var(--amber);
        stroke-width: 1.5;
        transition: transform .26s cubic-bezier(.4, 0, .2, 1);
    }

    .ember-eyes.is-closed .e-lid-l-top,
    .ember-eyes.is-closed .e-lid-r-top,
    .ember-eyes.is-peek .e-lid-l-top { transform: translateY(44px); }

    .ember-eyes.is-closed .e-lid-l-bot,
    .ember-eyes.is-closed .e-lid-r-bot,
    .ember-eyes.is-peek .e-lid-l-bot { transform: translateY(-44px); }

    .ember-eyes.is-peek .e-lid-r-top { transform: translateY(16px); }
    .ember-eyes.is-peek .e-lid-r-bot { transform: translateY(-16px); }

    .ember-eyes.is-blink .e-lid-l-top,
    .ember-eyes.is-blink .e-lid-r-top { transform: translateY(42px); }

    .ember-eyes.is-blink .e-lid-l-bot,
    .ember-eyes.is-blink .e-lid-r-bot { transform: translateY(-42px); }

    .ember-eyes .e-pupil-group { transition: transform .08s ease-out; }

    .ember-caption {
        position: relative;
        z-index: 1;
        text-align: center;
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .16em;
        text-transform: uppercase;
        color: #B7AC9C;
        border: 1px solid rgba(255, 138, 61, .22);
        background: rgba(10, 10, 12, .72);
        border-radius: 2px;
        padding: 6px 10px;
        align-self: center;
        max-width: 92%;
    }

    .ember-visual__foot {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: flex-end;
        gap: 14px;
    }

    .ember-vstats { display: flex; gap: 22px; }

    .ember-vstat .k {
        font-family: 'JetBrains Mono', monospace;
        font-size: 7px;
        letter-spacing: .2em;
        text-transform: uppercase;
        color: var(--ember-dim);
    }

    .ember-vstat .v {
        font-size: 16px;
        font-weight: 600;
        margin-top: 2px;
        color: var(--ember-text);
    }

    .ember-vstat .v.is-amber { color: var(--amber); }

    .ember-vnote {
        margin-left: auto;
        text-align: right;
        font-family: 'JetBrains Mono', monospace;
        font-size: 7px;
        letter-spacing: .16em;
        text-transform: uppercase;
        color: var(--ember-dim);
        line-height: 1.8;
    }

    .ember-form {
        padding: 34px 38px 30px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        background: var(--ember-panel);
        min-width: 0;
    }

    .ember-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        align-self: flex-start;
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .16em;
        text-transform: uppercase;
        color: #FFB68C;
        border: 1px solid rgba(255, 138, 61, .32);
        background: var(--amber-dim);
        padding: 5px 10px;
        border-radius: 2px;
    }

    .ember-eyebrow i {
        width: 5px;
        height: 5px;
        border-radius: 50%;
        background: var(--amber);
    }

    .ember-form h1 {
        font-size: 27px;
        letter-spacing: -.02em;
        font-weight: 600;
        margin-top: 18px;
        color: var(--ember-text);
    }

    .ember-form .ember-sub {
        font-size: 12px;
        line-height: 1.6;
        color: var(--ember-muted);
        margin-top: 6px;
        max-width: 34ch;
    }

    .ember-field { margin-top: 18px; }
    .ember-field:first-of-type { margin-top: 24px; }

    .ember-field label {
        display: block;
        margin-bottom: 6px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .18em;
        text-transform: uppercase;
        color: var(--ember-dim);
    }

    .ember-input { position: relative; }

    .ember-input input {
        width: 100%;
        background: #0B0B0D;
        border: 1px solid var(--ember-line-2);
        border-radius: 3px;
        padding: 11px 13px;
        color: var(--ember-text);
        font-family: 'JetBrains Mono', monospace;
        font-size: 12px;
        outline: none;
        transition: border-color .16s ease, box-shadow .16s ease;
    }

    .ember-input input::placeholder { color: #4E4B46; }

    .ember-input input:focus {
        border-color: var(--amber);
        box-shadow: 0 0 0 3px rgba(255, 138, 61, .10);
    }

    .ember-input input.is-invalid { border-color: rgba(248, 113, 113, .7); }

    .ember-input .ember-peek {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: 0;
        color: #55524C;
        cursor: pointer;
        display: grid;
        place-items: center;
        padding: 4px;
    }

    .ember-input .ember-peek:hover { color: var(--amber); }

    .ember-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 12px;
        font-size: 10.5px;
        color: var(--ember-muted);
    }

    .ember-meta label { display: inline-flex; align-items: center; gap: 7px; cursor: pointer; }

    .ember-meta input[type="checkbox"] {
        appearance: none;
        -webkit-appearance: none;
        width: 13px;
        height: 13px;
        border-radius: 2px;
        border: 1px solid var(--ember-line-2);
        background: #0B0B0D;
        cursor: pointer;
        position: relative;
        flex: 0 0 auto;
    }

    .ember-meta input[type="checkbox"]:checked { background: var(--amber); border-color: var(--amber); }

    .ember-meta input[type="checkbox"]:checked::after {
        content: "";
        position: absolute;
        left: 4px;
        top: 1px;
        width: 3px;
        height: 7px;
        border: solid #170B02;
        border-width: 0 1.5px 1.5px 0;
        transform: rotate(42deg);
    }

    .ember-meta .rate {
        font-family: 'JetBrains Mono', monospace;
        font-size: 8px;
        letter-spacing: .14em;
        color: var(--ember-dim);
        white-space: nowrap;
    }

    .ember-submit {
        margin-top: 20px;
        width: 100%;
        border: 0;
        border-radius: 3px;
        padding: 12px 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: var(--amber);
        color: #170B02;
        font-family: 'Space Grotesk', sans-serif;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: .1em;
        text-transform: uppercase;
        cursor: pointer;
        transition: filter .16s ease, transform .16s ease;
        box-shadow: 0 10px 22px -18px rgba(255, 138, 61, .45);
    }

    .ember-submit:hover:not(:disabled) { filter: brightness(1.07); transform: translateY(-1px); }
    .ember-submit:disabled { opacity: .6; cursor: wait; }

    .ember-fine {
        margin-top: 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 7px;
        letter-spacing: .14em;
        text-transform: uppercase;
        color: #514E48;
    }

    .ember-fine .credit { color: var(--amber); }

    .ember-alert {
        margin-bottom: 14px;
        border: 1px solid rgba(248, 113, 113, .4);
        background: rgba(248, 113, 113, .1);
        color: #FFB4B4;
        border-radius: 3px;
        padding: 10px 12px;
        font-family: 'JetBrains Mono', monospace;
        font-size: 10px;
        line-height: 1.5;
    }

    .ember-mosaic {
        position: fixed;
        inset: 0;
        z-index: 40;
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        grid-template-rows: repeat(4, 1fr);
        gap: 6px;
        padding: 6px;
        background: rgba(2, 5, 12, .95);
        pointer-events: none;
        user-select: none;
    }

    @media (min-width: 640px) {
        .ember-mosaic { grid-template-columns: repeat(4, 1fr); }
    }

    .ember-tile {
        border: 1px solid rgba(255, 138, 61, .2);
        background: rgba(16, 16, 19, .6);
        border-radius: 4px;
        padding: 10px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        font-family: 'JetBrains Mono', monospace;
        font-size: 10px;
        color: var(--ember-dim);
        transition: all .24s cubic-bezier(.22, 1, .36, 1);
    }

    .ember-tile.is-lit {
        border-color: rgba(255, 138, 61, .85);
        background: radial-gradient(circle at 50% 45%, rgba(255, 138, 61, .32), rgba(255, 138, 61, .08) 60%, rgba(2, 6, 23, .94));
        color: #FFD9BF;
        box-shadow: inset 0 0 26px rgba(255, 138, 61, .3), 0 0 18px rgba(255, 138, 61, .22);
    }

    .ember-tile.is-denied {
        border-color: rgba(244, 63, 94, .85);
        background: rgba(244, 63, 94, .22);
        color: #FFB4B4;
    }

    .ember-granted {
        position: fixed;
        inset: 0;
        z-index: 50;
        display: flex;
        align-items: center;
        justify-content: center;
        pointer-events: none;
    }

    .ember-granted__box {
        padding: 16px 24px;
        border-radius: 4px;
        background: rgba(10, 10, 12, .94);
        border: 1px solid rgba(255, 138, 61, .6);
        box-shadow: 0 0 45px rgba(255, 138, 61, .4);
        text-align: center;
        font-family: 'JetBrains Mono', monospace;
    }

    .ember-granted__box .t1 {
        font-size: 11px;
        letter-spacing: .22em;
        color: var(--amber);
        font-weight: 700;
    }

    .ember-granted__box .t2 {
        font-size: 17px;
        font-weight: 700;
        color: #EDEAE3;
        margin-top: 4px;
        letter-spacing: .02em;
    }

    @keyframes emberPulse {
        0%, 100% { opacity: 1; }
        50% { opacity: .35; }
    }

    @keyframes emberShake {
        15%, 85% { transform: translateX(-6px); }
        30%, 70% { transform: translateX(7px); }
        45%, 60% { transform: translateX(-8px); }
    }

    @media (max-width: 900px) {
        .ember-card { grid-template-columns: 1fr; min-height: 0; }
        .ember-visual { min-height: 340px; border-right: 0; border-bottom: 1px solid var(--ember-line-2); }
        .ember-form { padding: 28px 24px 26px; }
        .ember-head__mid { display: none; }
        .ember-eyes svg { width: min(300px, 88%); }
    }

    @media (max-width: 560px) {
        .ember-lock { display: none; }
        .ember-vnote { display: none; }
        .ember-form h1 { font-size: 24px; }
    }

    @media (prefers-reduced-motion: reduce) {
        .ember-eyes .e-led,
        .ember-lock i { animation: none !important; }
        .ember-card.is-denied { animation: none !important; }
    }
</style>

<div class="ember-page"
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
         blinkTimer: null,
         now: new Date(),
         clockTimer: null,
         init() {
             this.clockTimer = setInterval(() => { this.now = new Date(); }, 1000);
             this.blinkTimer = setInterval(() => {
                 if (!this.passFocused) {
                     this.blinking = true;
                     setTimeout(() => { this.blinking = false; }, 170);
                 }
             }, 4400);
         },
         get eyeClass() {
             if (this.passFocused && !this.showPassword) return 'is-closed';
             if (this.passFocused && this.showPassword) return 'is-peek';
             if (this.blinking) return 'is-blink';
             return '';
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
         get clockText() {
             return this.now.toLocaleTimeString('id-ID', {
                 timeZone: 'Asia/Jakarta',
                 hour12: false,
                 hour: '2-digit',
                 minute: '2-digit',
                 second: '2-digit'
             });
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
     }"
     @mousemove.window="handleMouseMove($event)">

    {{-- 16-Screen Mosaic Activation Overlay --}}
    <div x-show="mosaicActive" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="ember-mosaic">
        <template x-for="(state, idx) in mosaicStates" :key="idx">
            <div class="ember-tile"
                 :class="state === 'lit' ? 'is-lit' : (state === 'denied' ? 'is-denied' : '')">
                <div class="flex items-center justify-between">
                    <span x-text="'CAM-' + String(idx + 1).padStart(2, '0')"></span>
                    <span class="w-1.5 h-1.5 rounded-full"
                          :class="state === 'lit' ? 'bg-amber-400 animate-ping' : (state === 'denied' ? 'bg-rose-500' : 'bg-slate-700')"></span>
                </div>
                <div class="tracking-wider font-semibold"
                     x-text="state === 'lit' ? '● ONLINE // FEED ACTIVE' : (state === 'denied' ? '✕ ACCESS LOCKED' : 'STANDBY')"></div>
            </div>
        </template>
    </div>

    {{-- Access Granted Banner --}}
    <div x-show="loginGranted" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-90"
         x-transition:enter-end="opacity-100 scale-100"
         class="ember-granted">
        <div class="ember-granted__box">
            <div class="t1">● ACCESS GRANTED</div>
            <div class="t2">MENGAKTIFKAN 16-CH CCTV WALL...</div>
        </div>
    </div>

    {{-- Top Bar --}}
    <header class="ember-head">
        <div class="ember-logo">
            <div class="ember-logo__mark">EC</div>
            <div class="ember-logo__text">
                <b>Ember Command</b>
                <span>CCTV / NOC</span>
            </div>
        </div>

        <div class="ember-head__mid">Authentication node · sector alpha</div>

        <div class="ember-head__right">
            <span class="ember-lock"><i></i>System locked</span>
            <span class="ember-clock" x-text="clockText"></span>
            <span class="ember-clock" style="font-size:8px;letter-spacing:.2em;color:#5F5C56">WIB</span>
        </div>
    </header>

    {{-- Main Stage --}}
    <main class="ember-stage">
        <section class="ember-card"
                 :class="[loginGranted ? 'is-granted' : '', loginDenied ? 'is-denied' : '']">

            {{-- Visual Panel --}}
            <div class="ember-visual">
                <div class="ember-visual__grid"></div>

                <div class="ember-badges">
                    <span class="ember-badge is-on">Dual sentinel · 2× optic</span>
                    <span class="ember-badge">Node 01</span>
                    <span class="ember-badge">Encrypted</span>
                </div>

                <div class="ember-eyes" :class="eyeClass">
                    <svg x-ref="dualSvg" viewBox="0 0 280 150" aria-hidden="true">
                        <defs>
                            <clipPath id="emberClipLeft"><path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z"/></clipPath>
                            <clipPath id="emberClipRight"><path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z"/></clipPath>
                            <radialGradient id="emberIris" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#0A0A0C"/>
                                <stop offset="44%" stop-color="#9A4A12"/>
                                <stop offset="80%" stop-color="#FF8A3D"/>
                                <stop offset="100%" stop-color="#3B1B08"/>
                            </radialGradient>
                        </defs>

                        <path class="e-bracket" d="M10,40 L10,24 L26,24 M270,40 L270,24 L254,24 M10,110 L10,126 L26,126 M270,110 L270,126 L254,126"/>

                        <line x1="134" y1="75" x2="146" y2="75" class="e-bridge"/>
                        <circle cx="140" cy="75" r="3" class="e-led"/>

                        <path d="M16,75 Q78,24 134,75 Q78,126 16,75 Z" class="e-sclera"/>
                        <g clip-path="url(#emberClipLeft)">
                            <line x1="16" y1="75" x2="134" y2="75" class="e-cross"/>
                            <line x1="78" y1="24" x2="78" y2="126" class="e-cross"/>
                            <g class="e-pupil-group" :style="'transform: translate(' + leftX + 'px, ' + leftY + 'px)'">
                                <circle cx="78" cy="75" r="26" class="e-ring e-dash"/>
                                <circle cx="78" cy="75" r="20" fill="url(#emberIris)" class="e-iris"/>
                                <circle cx="78" cy="75" r="14" class="e-ring is-inner e-dash"/>
                                <circle cx="78" cy="75" r="8.5" class="e-pupil"/>
                                <circle cx="74" cy="70" r="2.8" class="e-glint"/>
                                <circle cx="83" cy="80" r="1.3" class="e-spark"/>
                            </g>
                            <rect class="e-lid e-lid-l-top" x="12" y="-12" width="126" height="46"/>
                            <rect class="e-lid e-lid-l-bot" x="12" y="116" width="126" height="46"/>
                        </g>

                        <path d="M146,75 Q202,24 264,75 Q202,126 146,75 Z" class="e-sclera"/>
                        <g clip-path="url(#emberClipRight)">
                            <line x1="146" y1="75" x2="264" y2="75" class="e-cross"/>
                            <line x1="202" y1="24" x2="202" y2="126" class="e-cross"/>
                            <g class="e-pupil-group" :style="'transform: translate(' + rightX + 'px, ' + rightY + 'px)'">
                                <circle cx="202" cy="75" r="26" class="e-ring e-dash"/>
                                <circle cx="202" cy="75" r="20" fill="url(#emberIris)" class="e-iris"/>
                                <circle cx="202" cy="75" r="14" class="e-ring is-inner e-dash"/>
                                <circle cx="202" cy="75" r="8.5" class="e-pupil"/>
                                <circle cx="198" cy="70" r="2.8" class="e-glint"/>
                                <circle cx="207" cy="80" r="1.3" class="e-spark"/>
                            </g>
                            <rect class="e-lid e-lid-r-top" x="142" y="-12" width="126" height="46"/>
                            <rect class="e-lid e-lid-r-bot" x="142" y="116" width="126" height="46"/>
                        </g>
                    </svg>
                </div>

                <div class="ember-caption" x-text="captionText"></div>

                <div class="ember-visual__foot">
                    <div class="ember-vstats">
                        <div class="ember-vstat">
                            <div class="k">Kamera</div>
                            <div class="v">{{ number_format($totalCameras ?? 0, 0, ',', '.') }}</div>
                        </div>
                        <div class="ember-vstat">
                            <div class="k">Portal</div>
                            <div class="v is-amber">{{ $totalPortals ?? 6 }} sync</div>
                        </div>
                        <div class="ember-vstat">
                            <div class="k">Privasi</div>
                            <div class="v" x-text="passFocused && !showPassword ? 'Terkunci' : (passFocused && showPassword ? 'Mengintip' : 'Aktif')"></div>
                        </div>
                    </div>
                    <div class="ember-vnote" x-text="statusBadge"></div>
                </div>
            </div>

            {{-- Form Panel --}}
            <div class="ember-form">
                <span class="ember-eyebrow"><i></i>System locked // auth required</span>
                <h1>Operator Access</h1>
                <p class="ember-sub">Otorisasi Admin &amp; Viewer untuk akses kendali video terpadu.</p>

                @if ($errors->any())
                    <div class="ember-alert" style="margin-top:16px">{{ $errors->first() }}</div>
                @endif

                <div x-show="ajaxError" x-cloak class="ember-alert" style="margin-top:16px" x-text="ajaxError"></div>

                <form method="POST" action="{{ route('login.attempt') }}" @submit.prevent="submitLogin($event)">
                    @csrf

                    <div class="ember-field">
                        <label for="email">Username / Email (Admin / Viewer)</label>
                        <div class="ember-input">
                            <input id="email"
                                   name="email"
                                   type="text"
                                   value="{{ old('email') }}"
                                   required
                                   autofocus
                                   autocomplete="username"
                                   placeholder="admin@sentinel.id"
                                   class="{{ $errors->has('email') ? 'is-invalid' : '' }}"
                                   @focus="focusUser()"
                                   @blur="userFocused = false">
                        </div>
                    </div>

                    <div class="ember-field">
                        <label for="password">Access key (password)</label>
                        <div class="ember-input">
                            <input id="password"
                                   x-ref="passInput"
                                   name="password"
                                   type="password"
                                   :type="showPassword ? 'text' : 'password'"
                                   required
                                   autocomplete="current-password"
                                   placeholder="••••••••••••"
                                   class="{{ $errors->has('password') ? 'is-invalid' : '' }}"
                                   @focus="passFocused = true; userFocused = false"
                                   @blur="setTimeout(() => { if (document.activeElement !== $refs.passInput) passFocused = false }, 120)">
                            <button type="button"
                                    class="ember-peek"
                                    @click="togglePasswordVisibility()"
                                    aria-label="Toggle password visibility">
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

                    <div class="ember-meta">
                        <label>
                            <input type="checkbox" name="remember" value="1">
                            <span>Pertahankan sesi</span>
                        </label>
                        <span class="rate">Rate limit: 5/min</span>
                    </div>

                    <button type="submit" class="ember-submit" :disabled="submitting">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        <span x-text="submitting ? 'Memverifikasi otorisasi...' : 'Buka akses command center'"></span>
                    </button>
                </form>

                <div class="ember-fine">
                    <span>CSRF · bcrypt · auth middleware</span>
                    <span class="credit">Created by xZeyyOne</span>
                </div>
            </div>
        </section>
    </main>
</div>
@endsection
