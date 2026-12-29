@extends('layouts.app', ['initialTheme' => $preference->active_theme])

@section('title', 'Simulator Drone & FPV 3D // MONITORBOS COMMAND')

@section('content')
<style>
    /* Zero-flicker static HUD styles: uses data-active/data-connected instead of mutating class
       so Tailwind Play CDN's MutationObserver never rewrites <style> tags during flight,
       and avoids contain:paint / will-change:transform DirectComposition tile flicker over WebGL. */
    .sim-hud-layer {
        -webkit-font-smoothing: antialiased;
    }
    .sim-cockpit button:focus {
        outline: none;
    }
    .sim-pill {
        color: #cbd5e1;
        background-color: transparent;
    }
    .sim-pill:hover { color: #ffffff; }
    .sim-pill-emerald { color: #6ee7b7; }
    .sim-pill-emerald[data-active="1"] { background-color: #10b981; color: #020617; }
    .sim-pill-cyan[data-active="1"] { background-color: #22c55e; color: #020617; }
    .sim-pill-rose { color: #fda4af; }
    .sim-pill-rose[data-active="1"] { background-color: #e11d48; color: #ffffff; }

    .sim-usb-btn {
        border-color: rgba(251, 191, 36, 0.7);
        background-color: rgba(245, 158, 11, 0.2);
        color: #fde68a;
    }
    .sim-usb-btn:hover { background-color: rgba(245, 158, 11, 0.32); }
    .sim-usb-btn[data-connected="1"] {
        border-color: #34d399;
        background-color: rgba(16, 185, 129, 0.25);
        color: #a7f3d0;
    }

    .sim-pad-btn {
        border-color: rgba(34, 197, 94, 0.5);
        background-color: rgba(34, 197, 94, 0.15);
        color: #a7f3d0;
    }
    .sim-pad-btn:hover { background-color: rgba(34, 197, 94, 0.25); }
    .sim-pad-btn[data-connected="1"] {
        border-color: #34d399;
        background-color: rgba(16, 185, 129, 0.22);
        color: #6ee7b7;
    }

    .sim-dot-amber { background-color: #fbbf24; }
    .sim-dot-cyan { background-color: #4ade80; }
    .sim-dot-amber[data-connected="1"],
    .sim-dot-cyan[data-connected="1"] { background-color: #34d399; }

    .sim-sfx-btn {
        border-color: #334155;
        background-color: transparent;
        color: #94a3b8;
    }
    .sim-sfx-btn:hover { color: #ffffff; }
    .sim-sfx-btn[data-active="1"] {
        border-color: rgba(16, 185, 129, 0.65);
        background-color: rgba(16, 185, 129, 0.18);
        color: #6ee7b7;
    }

    .sim-opt {
        border-color: #2a3b31;
        background-color: #0e1915;
        color: #d2e1d7;
    }
    .sim-opt:hover { background-color: #182a23; color: #ffffff; }
    .sim-opt-cyan[data-active="1"] { border-color: #4ade80; background-color: rgba(34, 197, 94, 0.28); color: #ffffff; font-weight: 700; }
    .sim-opt-emerald[data-active="1"] { border-color: #34d399; background-color: rgba(16, 185, 129, 0.28); color: #a7f3d0; font-weight: 700; }
    .sim-opt-amber { color: #fcd34d; }
    .sim-opt-amber[data-active="1"] { border-color: #fbbf24; background-color: rgba(245, 158, 11, 0.30); color: #fef3c7; font-weight: 700; }
    .sim-opt-rose[data-active="1"] { border-color: #fb7185; background-color: rgba(244, 63, 94, 0.30); color: #ffe4e6; font-weight: 700; }
    .sim-opt-sky[data-active="1"] { border-color: #38bdf8; background-color: rgba(14, 165, 233, 0.30); color: #ffffff; font-weight: 700; }
    .sim-opt-indigo[data-active="1"] { border-color: #818cf8; background-color: rgba(99, 102, 241, 0.30); color: #e0e7ff; font-weight: 700; }
    .sim-opt-slate[data-active="1"] { border-color: #cbd5e1; background-color: rgba(100, 116, 139, 0.35); color: #ffffff; font-weight: 700; }

    .sim-chip {
        border-color: #334155;
        background-color: #0f172a;
        color: #94a3b8;
    }
    .sim-chip-amber[data-active="1"] { border-color: #fbbf24; background-color: rgba(245, 158, 11, 0.25); color: #fde68a; }
    .sim-chip-cyan[data-active="1"] { border-color: #4ade80; background-color: rgba(34, 197, 94, 0.25); color: #a7f3d0; }

    .sim-arm-btn {
        border-color: #475569;
        background-color: #1e293b;
        color: #e2e8f0;
    }
    .sim-arm-btn[data-active="1"] {
        border-color: #fb7185;
        background-color: #e11d48;
        color: #ffffff;
    }
</style>
<script defer src="https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.min.js" integrity="sha384-qOkzR5Ke/XkQxuGVJ9hpFEpDlcoLtWwVYhnJf06cLIZa2vaIptSqaubivErzmD5O" crossorigin="anonymous"></script>
<script defer src="{{ asset('js/drone-dji-serial.js') }}?v=4"></script>
<script defer src="{{ asset('js/drone-sim-cinematic-fx.js') }}?v=3"></script>
<script defer src="{{ asset('js/drone-fpv-simulator.js') }}?v=20"></script>

<div x-data="droneSimulatorPage()"
     x-init="init()"
     @fullscreenchange.window="handleFullscreenChange()"
     @keydown.window="handleGlobalShortcut($event)"
     class="sim-cockpit h-screen w-screen overflow-hidden flex flex-col bg-[#060D14] text-slate-100 select-none">

    {{-- TOP COCKPIT COMMAND BAR --}}
    <header x-show="!realFullscreen"
            @click="const b = $event.target.closest('button'); if (b) b.blur();"
            class="sim-hud-layer shrink-0 min-h-[3.5rem] px-2.5 sm:px-4 py-1.5 bg-[#060d14] border-b border-cyan-500/30 flex items-center justify-between gap-2 z-30 overflow-x-auto no-scrollbar">
        <div class="flex items-center gap-2 min-w-0">
            <a href="{{ route('drone.index') }}"
               class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-amber-500/50 bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 font-mono text-xs font-bold transition-colors shrink-0">
                <span>&larr; Live Drone</span>
            </a>
            <a href="{{ route('cctv') }}"
               class="hidden md:inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-700 hover:border-cyan-400 text-slate-300 font-mono text-xs transition-colors shrink-0">
                Live CCTV
            </a>
            <div class="hidden lg:block pl-2 border-l border-slate-700 min-w-0">
                <div class="font-bold text-sm text-white truncate">Simulator Drone &amp; FPV 3D</div>
                <div class="font-mono text-[10px] text-cyan-300 truncate">Latihan Lapangan · DJI Mavic 2 Enterprise &amp; FPV Acro</div>
            </div>
        </div>

        {{-- Flight Mode Switcher --}}
        <div class="inline-flex items-center rounded-lg border border-slate-700 bg-black/60 p-0.5 font-mono text-[11px] shrink-0">
            <button type="button" @click.prevent="setFlightMode('mavic_gps')"
                    class="sim-pill sim-pill-emerald px-2.5 py-1 rounded-md font-bold cursor-pointer"
                    :data-active="state.flightMode === 'mavic_gps' ? '1' : '0'">
                Mavic GPS
            </button>
            <button type="button" @click.prevent="setFlightMode('fpv_angle')"
                    class="sim-pill sim-pill-cyan px-2.5 py-1 rounded-md font-bold cursor-pointer"
                    :data-active="state.flightMode === 'fpv_angle' ? '1' : '0'">
                FPV Angle
            </button>
            <button type="button" @click.prevent="setFlightMode('fpv_acro')"
                    class="sim-pill sim-pill-rose px-2.5 py-1 rounded-md font-bold cursor-pointer"
                    :data-active="state.flightMode === 'fpv_acro' ? '1' : '0'">
                FPV Acro
            </button>
        </div>

        {{-- Arena, Mode Latihan/Tempur, Remote Setup & Reset --}}
        <div class="flex items-center gap-1.5 shrink-0 font-mono text-xs">
            {{-- Mode Pemula vs Latihan vs Mode Tempur Switcher --}}
            <div class="inline-flex items-center rounded-lg border border-slate-700 bg-black/60 p-0.5 text-[11px]">
                <button type="button" @click.prevent="setSimMode('beginner')"
                        title="Sekolah Pilot Pemula — 7 Tahap Panduan Interaktif Step-by-Step"
                        class="sim-pill sim-pill-emerald px-2 py-1 rounded-md font-bold cursor-pointer"
                        :data-active="state.simMode === 'beginner' ? '1' : '0'">
                    Pemula
                </button>
                <button type="button" @click.prevent="setSimMode('training')"
                        class="sim-pill sim-pill-cyan px-2 py-1 rounded-md font-bold cursor-pointer"
                        :data-active="state.simMode === 'training' ? '1' : '0'">
                    Latihan
                </button>
                <button type="button" @click.prevent="setSimMode('combat')"
                        class="sim-pill sim-pill-rose px-2 py-1 rounded-md font-bold cursor-pointer"
                        :data-active="state.simMode === 'combat' ? '1' : '0'">
                    Mode Tempur
                </button>
            </div>

            <select x-show="state.simMode === 'training'" x-model="selectedArena" @change="setArena(selectedArena)"
                    style="color-scheme: dark"
                    class="rounded-lg border border-slate-700 bg-slate-900/90 px-2.5 py-1.5 text-[11px] text-amber-300 font-semibold cursor-pointer max-w-[195px] truncate">
                <option value="training">Lv.1: Taman &amp; Hanggar</option>
                <option value="city">Lv.2: Kota Monas &amp; Sungai</option>
                <option value="coastal">Lv.3: Pantai &amp; Mercusuar</option>
                <option value="mountain">Lv.4: Gunung &amp; Turbin</option>
                <option value="gegana">Lv.5: Mako Gegana Kelapa Dua</option>
            </select>

            <button type="button" @click.prevent="connectDjiUsb(true)"
                    title="Hubungkan langsung Remote DJI Mavic 2 Enterprise via Kabel USB (Web Serial Chrome/Edge)"
                    class="sim-usb-btn inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border font-bold text-[11px] cursor-pointer tabular-nums"
                    :data-connected="djiSerial.connected ? '1' : '0'">
                <span class="sim-dot-amber w-2 h-2 rounded-full" :data-connected="djiSerial.connected ? '1' : '0'"></span>
                <span x-text="djiSerial.connected ? ('DJI USB OK (' + djiSerial.stickFramesRx + ')') : 'Colok Remote DJI'"></span>
            </button>

            <button type="button" @click.prevent="remoteModalOpen = true"
                    class="sim-pad-btn inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border font-bold text-[11px] cursor-pointer"
                    :data-connected="state.gamepad.connected ? '1' : '0'">
                <span class="sim-dot-cyan w-2 h-2 rounded-full" :data-connected="state.gamepad.connected ? '1' : '0'"></span>
                <span x-text="state.gamepad.connected ? 'Kalibrasi OK' : 'Setup Remote'"></span>
            </button>

            <button type="button" @click.prevent="toggleSound()"
                    :title="soundOn ? 'Matikan Suara Motor' : 'Aktifkan Suara Motor Drone'"
                    class="sim-sfx-btn px-2.5 py-1.5 rounded-lg border text-[11px] font-bold cursor-pointer"
                    :data-active="soundOn ? '1' : '0'"
                    x-text="soundOn ? 'SFX ON' : 'SFX OFF'"></button>

            <button type="button" @click.prevent="enterRealFullscreen()"
                    title="Mode Full Layar Latihan Real (Sembunyikan Header & Panel · Tekan Esc untuk Keluar)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-cyan-400/70 bg-cyan-500/20 hover:bg-cyan-500/35 text-cyan-200 text-[11px] font-bold cursor-pointer">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                </svg>
                <span>Full Layar</span>
            </button>

            <button type="button" @click.prevent="resetDrone()"
                    title="Reset Posisi ke Helipad H (Tombol R)"
                    class="px-2.5 py-1.5 rounded-lg border border-rose-500/50 bg-rose-500/15 hover:bg-rose-500/30 text-rose-200 text-[11px] font-bold cursor-pointer">
                Reset [R]
            </button>
        </div>
    </header>

    {{-- MAIN 3D FLIGHT VIEWPORT --}}
    <main class="relative flex-1 min-h-0 overflow-hidden bg-[#08131d]" style="isolation: isolate;">
        {{-- Three.js WebGL Mount --}}
        <div x-ref="simContainer" class="absolute inset-0 w-full h-full z-0"></div>

        {{-- Zero-cost static CSS FPV Optical Vignette (replaces per-frame Canvas2D radial gradient) --}}
        <div x-show="state.cameraView === 'fpv'"
             class="absolute inset-0 pointer-events-none z-[5]"
             style="background: radial-gradient(circle at center, rgba(0,0,0,0) 46%, rgba(0,0,0,0.08) 76%, rgba(0,0,0,0.42) 100%);"></div>

        {{-- Artificial Horizon & Gate Indicator Canvas --}}
        <canvas x-ref="osdCanvas" class="absolute inset-0 w-full h-full pointer-events-none z-10"></canvas>

        {{-- Loading Notice --}}
        <div x-show="!engineReady" class="absolute inset-0 z-30 flex items-center justify-center bg-[#060D14]/95">
            <div class="text-center font-mono space-y-2">
                <div class="text-sm font-bold text-cyan-300 animate-pulse">MEMUAT ENGINE SIMULATOR 3D...</div>
                <div class="text-xs text-slate-400" x-text="initError || 'Menyiapkan fisika drone & arena latihan'"></div>
            </div>
        </div>

        {{-- REAL FULLSCREEN FLOATING MINI-CONTROLS (TOP-RIGHT) --}}
        <div x-show="realFullscreen" x-cloak
             @click="const b = $event.target.closest('button'); if (b) b.blur();"
             class="sim-hud-layer absolute top-3 right-3 z-30 flex items-center gap-1.5 font-mono text-[10px]">
            <button type="button" @click.prevent="toggleFullscreenPanels()"
                    title="Tampilkan / Sembunyikan Panel Telemetri & Misi (Tombol H)"
                    class="px-2.5 py-1.5 rounded-lg border border-cyan-400/60 text-cyan-200 font-bold cursor-pointer shadow-lg"
                    style="background-color: #071018;"
                    x-text="fullscreenShowPanels ? 'Sembunyi Panel [H]' : 'Tampil Panel [H]'"></button>
            <button type="button" @click.prevent="cycleCameraView()"
                    title="Ganti Sudut Kamera (Tombol C)"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-600 text-slate-200 font-bold cursor-pointer shadow-lg"
                    style="background-color: #071018;"
                    x-text="'Kamera: ' + (state.cameraView === 'fpv' ? 'FPV' : (state.cameraView === 'chase' ? '3D' : 'LOS'))"></button>
            <button type="button" @click.prevent="exitRealFullscreen()"
                    title="Keluar dari Mode Full Layar (Tombol Esc)"
                    class="px-2.5 py-1.5 rounded-lg border border-rose-500/70 text-rose-200 font-bold cursor-pointer shadow-lg"
                    style="background-color: #23080e;">
                Keluar [Esc]
            </button>
        </div>

        {{-- REAL FULLSCREEN MINIMAL GOGGLES TELEMETRY STRIP (BOTTOM-LEFT, only when Betaflight FPV OSD is not active) --}}
        <div x-show="realFullscreen && !fullscreenShowPanels && !(state.cameraView === 'fpv' && (state.simMode === 'combat' || state.flightMode !== 'mavic_gps' || state.mavicSpeedTier === 'sport'))" x-cloak
             class="sim-hud-layer absolute bottom-3 left-3 z-20 pointer-events-none flex flex-wrap items-center gap-2 px-3 py-1.5 rounded-lg border border-cyan-500/40 font-mono text-[11px] text-slate-100 shadow-lg"
             style="background-color: #071018;">
            <span class="font-bold text-white" x-text="'ALT ' + state.altitude + 'm'"></span>
            <span class="text-slate-500">&middot;</span>
            <span class="font-bold text-cyan-300" x-text="state.speedKmh + ' km/h'"></span>
            <span class="text-slate-500">&middot;</span>
            <span class="font-bold" :style="{ color: state.batteryPct > 30 ? '#34d399' : '#fb7185' }" x-text="'BAT ' + state.batteryPct + '%'"></span>
            <span class="text-slate-500">&middot;</span>
            <span class="text-amber-300 font-bold" x-text="(state.flightMode === 'mavic_gps' ? 'GMB ' + state.gimbalPitchDeg : 'TILT ' + state.fpvUptiltDeg) + '°'"></span>
            <span class="text-slate-500">&middot;</span>
            <span x-show="state.simMode === 'beginner'" x-cloak class="text-cyan-300 font-bold" x-text="'PEMULA TAHAP ' + state.beginnerStepNumber + '/' + state.beginnerTotalSteps + ' (' + state.beginnerProgress + '%)'"></span>
            <span x-show="state.simMode === 'training'" class="text-emerald-300 font-bold" x-text="'GATE ' + state.nextGate + '/' + state.totalGates"></span>
            <span x-show="state.simMode === 'combat'" x-cloak class="text-rose-300 font-bold" x-text="'TARGET ' + state.targetsDestroyed + '/' + state.totalCombatTargets + ' · SISA ' + state.dronesRemaining"></span>
        </div>

        {{-- LEFT FLOATING TELEMETRY & FLIGHT TUNING PANEL --}}
        <aside x-show="!realFullscreen || fullscreenShowPanels"
               class="sim-hud-layer absolute top-3 left-3 z-20 w-56 max-h-[calc(100%-6.5rem)] overflow-y-auto no-scrollbar space-y-2 font-mono text-[11px]">
            <div class="rounded-xl border border-cyan-500/45 p-3 space-y-2 shadow-md"
                 style="background-color: #071018;">
                <div class="flex items-center justify-between text-[10px] text-cyan-300 font-bold"
                     :style="leftHudOpen ? 'border-bottom:1px solid rgba(51,65,85,0.85);padding-bottom:6px' : ''">
                    <span class="tracking-wide">TELEMETRI DRONE</span>
                    <div class="flex items-center gap-1.5">
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold"
                              :title="state.gpuName ? ('GPU: ' + state.gpuName) : 'WebGL FPS'"
                              :style="{
                                  backgroundColor: state.fps >= 50 ? '#064e3b' : (state.fps >= 30 ? '#451a03' : '#4c0519'),
                                  color: state.fps >= 50 ? '#6ee7b7' : (state.fps >= 30 ? '#fcd34d' : '#fda4af')
                              }"
                              x-text="state.fps + ' FPS'"></span>
                        <span x-text="state.airborne ? 'TERBANG' : 'DARAT'"
                              :style="{ color: state.airborne ? '#34d399' : '#fcd34d' }"></span>
                        <button type="button" @click.prevent="leftHudOpen = !leftHudOpen"
                                :title="leftHudOpen ? 'Sembunyikan Panel Telemetri' : 'Tampilkan Panel Telemetri'"
                                class="ml-0.5 px-1.5 py-0.5 rounded border border-slate-600 bg-slate-800 hover:border-cyan-400 text-slate-200 text-[9px] leading-none cursor-pointer"
                                x-text="leftHudOpen ? '−' : '+'"></button>
                    </div>
                </div>

                <div x-show="leftHudOpen" class="space-y-2">
                <div class="grid grid-cols-2 gap-1.5 tabular-nums">
                    <div class="rounded-lg border border-slate-700/80 px-2 py-1.5" style="background-color: #0f1a24;">
                        <div class="text-[9px] text-slate-300 font-semibold">TINGGI (ALT)</div>
                        <div class="text-sm font-bold text-white" x-text="state.altitude + ' m'"></div>
                    </div>
                    <div class="rounded-lg border border-slate-700/80 px-2 py-1.5" style="background-color: #0f1a24;">
                        <div class="text-[9px] text-slate-300 font-semibold">KECEPATAN</div>
                        <div class="text-sm font-bold text-cyan-300" x-text="state.speedKmh + ' km/h'"></div>
                    </div>
                    <div class="rounded-lg border border-slate-700/80 px-2 py-1.5" style="background-color: #0f1a24;">
                        <div class="text-[9px] text-slate-300 font-semibold">BATERAI</div>
                        <div class="text-sm font-bold"
                             :style="{ color: state.batteryPct > 30 ? '#34d399' : '#fb7185' }"
                             x-text="state.batteryPct + '%'"></div>
                    </div>
                    <div class="rounded-lg border border-slate-700/80 px-2 py-1.5" style="background-color: #0f1a24;">
                        <div class="text-[9px] text-slate-300 font-semibold" x-text="state.flightMode === 'mavic_gps' ? 'GIMBAL' : 'UPTILT'"></div>
                        <div class="text-sm font-bold text-amber-300"
                             x-text="(state.flightMode === 'mavic_gps' ? state.gimbalPitchDeg : state.fpvUptiltDeg) + '°'"></div>
                    </div>
                </div>

                {{-- Camera View Quick Selector --}}
                <div class="pt-1 space-y-1">
                    <div class="text-[9px] text-slate-300 font-semibold tracking-wide">SUDUT KAMERA [C]</div>
                    <div class="grid grid-cols-3 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setCameraView('fpv')"
                                class="sim-opt sim-opt-cyan py-1 rounded border cursor-pointer"
                                :data-active="state.cameraView === 'fpv' ? '1' : '0'">FPV</button>
                        <button type="button" @click.prevent="setCameraView('chase')"
                                class="sim-opt sim-opt-cyan py-1 rounded border cursor-pointer"
                                :data-active="state.cameraView === 'chase' ? '1' : '0'">3D</button>
                        <button type="button" @click.prevent="setCameraView('los')"
                                class="sim-opt sim-opt-cyan py-1 rounded border cursor-pointer"
                                :data-active="state.cameraView === 'los' ? '1' : '0'">LOS</button>
                    </div>
                </div>

                {{-- Mavic Speed Tier or FPV Camera Uptilt --}}
                <div x-show="state.flightMode === 'mavic_gps'" class="pt-1 space-y-1">
                    <div class="text-[9px] text-slate-300 font-semibold tracking-wide">SPEED MAVIC 2</div>
                    <div class="grid grid-cols-3 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setMavicTier('tripod')"
                                class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                                :data-active="state.mavicSpeedTier === 'tripod' ? '1' : '0'">Tripod</button>
                        <button type="button" @click.prevent="setMavicTier('normal')"
                                class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                                :data-active="state.mavicSpeedTier === 'normal' ? '1' : '0'">P-GPS</button>
                        <button type="button" @click.prevent="setMavicTier('sport')"
                                class="sim-opt sim-opt-amber py-1 rounded border cursor-pointer"
                                :data-active="state.mavicSpeedTier === 'sport' ? '1' : '0'">Sport</button>
                    </div>
                </div>

                <div x-show="state.flightMode !== 'mavic_gps'" x-cloak class="pt-1 space-y-1">
                    <div class="flex justify-between text-[9px] text-slate-300 font-semibold tracking-wide">
                        <span>CAMERA UPTILT FPV</span>
                        <span class="text-amber-300 tabular-nums" x-text="state.fpvUptiltDeg + '°'"></span>
                    </div>
                    <input type="range" min="0" max="40" step="2" :value="state.fpvUptiltDeg"
                           @input="setFpvUptilt($event.target.value)"
                           class="w-full accent-amber-400 cursor-pointer">
                </div>

                {{-- Wind Resistance Selector --}}
                <div class="pt-1 space-y-1">
                    <div class="text-[9px] text-slate-300 font-semibold tracking-wide">SIMULASI ANGIN LAPANGAN</div>
                    <div class="grid grid-cols-3 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setWind(0)"
                                class="sim-opt sim-opt-cyan py-1 rounded border cursor-pointer"
                                :data-active="state.windLevel === 0 ? '1' : '0'">0 m/s</button>
                        <button type="button" @click.prevent="setWind(4)"
                                class="sim-opt sim-opt-amber py-1 rounded border cursor-pointer"
                                :data-active="state.windLevel === 4 ? '1' : '0'">4 m/s</button>
                        <button type="button" @click.prevent="setWind(9)"
                                class="sim-opt sim-opt-rose py-1 rounded border cursor-pointer"
                                :data-active="state.windLevel === 9 ? '1' : '0'">9 m/s</button>
                    </div>
                </div>

                {{-- Atmospheric Time-of-Day Selector --}}
                <div class="pt-1.5 space-y-1 border-t border-slate-700/80">
                    <div class="text-[9px] text-slate-300 font-semibold tracking-wide">WAKTU / SUASANA</div>
                    <div class="grid grid-cols-3 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setTimeOfDay('day')"
                                class="sim-opt sim-opt-sky py-1 rounded border cursor-pointer"
                                :data-active="state.timeOfDay === 'day' ? '1' : '0'">Siang</button>
                        <button type="button" @click.prevent="setTimeOfDay('sunset')"
                                class="sim-opt sim-opt-amber py-1 rounded border cursor-pointer"
                                :data-active="state.timeOfDay === 'sunset' ? '1' : '0'">Sore</button>
                        <button type="button" @click.prevent="setTimeOfDay('night')"
                                class="sim-opt sim-opt-indigo py-1 rounded border cursor-pointer"
                                :data-active="state.timeOfDay === 'night' ? '1' : '0'">Malam</button>
                    </div>
                </div>

                {{-- Graphics Quality Preset Selector --}}
                <div class="pt-1 space-y-1">
                    <div class="flex items-center justify-between text-[9px] text-slate-300 font-semibold tracking-wide">
                        <span>KUALITAS GRAFIK</span>
                        <button type="button" @click.prevent="realCamFilter = !realCamFilter; toggleRealCamOptics()"
                                class="sim-chip sim-chip-amber px-1.5 py-0.5 rounded border text-[9px] font-bold cursor-pointer"
                                :data-active="realCamFilter ? '1' : '0'"
                                x-text="realCamFilter ? 'OPTIK: REAL' : 'OPTIK: VIVID'"></button>
                    </div>
                    <div class="grid grid-cols-3 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setQuality('low')"
                                class="sim-opt sim-opt-slate py-1 rounded border cursor-pointer"
                                :data-active="state.quality === 'low' ? '1' : '0'">Ringan</button>
                        <button type="button" @click.prevent="setQuality('hd')"
                                class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                                :data-active="state.quality === 'hd' ? '1' : '0'">HD</button>
                        <button type="button" @click.prevent="setQuality('ultra')"
                                class="sim-opt sim-opt-cyan py-1 rounded border cursor-pointer"
                                :data-active="state.quality === 'ultra' ? '1' : '0'">Ultra</button>
                    </div>
                </div>

                {{-- Colour Grade & GPU Motion Blur FX --}}
                <div class="pt-1.5 space-y-1 border-t border-slate-700/80">
                    <div class="flex items-center justify-between text-[9px] text-slate-300 font-semibold tracking-wide">
                        <span>COLOUR GRADE</span>
                        <button type="button" @click.prevent="toggleMotionBlur()"
                                class="sim-chip sim-chip-cyan px-1.5 py-0.5 rounded border text-[9px] font-bold cursor-pointer"
                                :data-active="state.motionBlurEnabled ? '1' : '0'"
                                x-text="state.motionBlurEnabled ? 'M.BLUR: ON' : 'M.BLUR: OFF'"></button>
                    </div>
                    <div class="grid grid-cols-2 gap-1 text-[10px]">
                        <button type="button" @click.prevent="setColorGrade('cinematic')"
                                class="sim-opt sim-opt-amber py-1 rounded border cursor-pointer"
                                :data-active="state.colorGrade === 'cinematic' ? '1' : '0'">Sinematik</button>
                        <button type="button" @click.prevent="setColorGrade('tactical')"
                                class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                                :data-active="state.colorGrade === 'tactical' ? '1' : '0'">Taktis FPV</button>
                        <button type="button" @click.prevent="setColorGrade('natural')"
                                class="sim-opt sim-opt-sky py-1 rounded border cursor-pointer"
                                :data-active="state.colorGrade === 'natural' ? '1' : '0'">Natural</button>
                        <button type="button" @click.prevent="setColorGrade('dramatic')"
                                class="sim-opt sim-opt-rose py-1 rounded border cursor-pointer"
                                :data-active="state.colorGrade === 'dramatic' ? '1' : '0'">Dramatis</button>
                    </div>
                </div>
                </div>
            </div>
        </aside>

        {{-- RIGHT FLOATING BEGINNER ACADEMY, GATE CIRCUIT OR COMBAT MISSION PANEL --}}
        <aside x-show="!realFullscreen || fullscreenShowPanels"
               class="sim-hud-layer absolute right-3 z-20 max-h-[calc(100%-6.5rem)] overflow-y-auto no-scrollbar font-mono text-[11px] space-y-2"
               :style="{ top: realFullscreen ? '3rem' : '0.75rem', width: state.simMode === 'beginner' ? '16rem' : '14rem' }">

            {{-- BEGINNER ACADEMY 7-STEP INTERACTIVE PANEL --}}
            <div x-show="state.simMode === 'beginner'" x-cloak
                 class="rounded-xl border border-cyan-400/55 p-3 space-y-2.5 shadow-md"
                 style="background-color: #071018;">
                <div class="flex items-center justify-between text-[10px] font-bold text-cyan-300"
                     :style="rightHudOpen ? 'border-bottom:1px solid rgba(51,65,85,0.85);padding-bottom:6px' : ''">
                    <span>AKADEMI PILOT PEMULA</span>
                    <div class="flex items-center gap-1.5">
                        <span class="px-1.5 py-0.5 rounded bg-emerald-950 border border-emerald-500/50 text-emerald-200"
                              x-text="'TAHAP ' + state.beginnerStepNumber + '/' + state.beginnerTotalSteps"></span>
                        <button type="button" @click.prevent="rightHudOpen = !rightHudOpen"
                                class="px-1.5 py-0.5 rounded border border-slate-600 bg-slate-800 hover:border-cyan-400 text-slate-200 text-[9px] leading-none cursor-pointer"
                                x-text="rightHudOpen ? '−' : '+'"></button>
                    </div>
                </div>

                <div x-show="rightHudOpen" class="space-y-2.5">
                    {{-- 7 Step Progress Indicators (inline style prevents Tailwind CDN MutationObserver flicker) --}}
                    <div class="grid grid-cols-7 gap-1">
                        <template x-for="n in [1,2,3,4,5,6,7]" :key="n">
                            <div class="h-5 rounded flex items-center justify-center text-[9px] font-bold border"
                                 :style="state.beginnerCompleted || n < state.beginnerStepNumber
                                     ? { backgroundColor: '#064e3b', borderColor: '#34d399', color: '#a7f3d0' }
                                     : (n === state.beginnerStepNumber
                                         ? { backgroundColor: '#0e7490', borderColor: '#67e8f9', color: '#ffffff' }
                                         : { backgroundColor: '#0f172a', borderColor: '#334155', color: '#64748b' })"
                                 x-text="state.beginnerCompleted || n < state.beginnerStepNumber ? '✓' : n"></div>
                        </template>
                    </div>

                    {{-- Current Step Title & Plain Instruction --}}
                    <div class="space-y-1">
                        <div class="text-xs font-bold text-white leading-snug" x-text="state.beginnerStepTitle"></div>
                        <p class="text-[10px] text-slate-200 leading-relaxed font-sans" x-text="state.beginnerStepInstruction"></p>
                    </div>

                    {{-- Highlighted Key / Stick Action Badge --}}
                    <div class="rounded-lg border border-cyan-400/50 px-2.5 py-1.5 text-center text-[10px] font-bold text-cyan-200 tracking-wide"
                         style="background-color: #0b2633;"
                         x-text="state.beginnerStepKeys"></div>

                    {{-- Live Step Progress Bar (GPU scaleX transform — zero layout reflow / zero text blink) --}}
                    <div class="space-y-1">
                        <div class="flex justify-between text-[9px] text-slate-300">
                            <span>PROGRES TAHAP INI</span>
                            <span class="font-bold text-emerald-300 tabular-nums" x-text="state.beginnerProgress + '%'"></span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-900 border border-slate-700 overflow-hidden">
                            <div class="h-full w-full"
                                 style="background: linear-gradient(90deg, #22d3ee, #34d399); transform-origin: left center; will-change: transform;"
                                 :style="{ transform: 'scaleX(' + (state.beginnerProgress / 100) + ')' }"></div>
                        </div>
                    </div>

                    {{-- Helpful Pilot Coach Tip --}}
                    <div class="rounded-lg border border-slate-700/80 px-2.5 py-1.5 text-[9.5px] text-amber-200 font-sans leading-snug"
                         style="background-color: #0f172a;">
                        <strong class="font-mono text-amber-300">TIPS:</strong>
                        <span x-text="state.beginnerStepTip"></span>
                    </div>

                    {{-- Beginner Action Buttons --}}
                    <div class="grid grid-cols-2 gap-1.5 pt-1 border-t border-slate-700/80 text-[10px]">
                        <button type="button" @click.prevent="restartBeginner()"
                                class="py-1.5 rounded-lg border border-slate-600 bg-slate-900 hover:border-amber-400 text-slate-200 font-bold cursor-pointer">
                            Ulang Tahap 1
                        </button>
                        <button type="button" @click.prevent="skipBeginnerStep()"
                                :disabled="state.beginnerCompleted"
                                class="py-1.5 rounded-lg border border-cyan-500/60 bg-cyan-950 hover:bg-cyan-900 text-cyan-100 font-bold cursor-pointer disabled:opacity-40">
                            Lewati &rarr;
                        </button>
                    </div>
                </div>
            </div>

            {{-- Beginner Step Achievement Toast --}}
            <div x-show="state.simMode === 'beginner' && state.beginnerToast" x-cloak
                 class="rounded-xl border border-emerald-400 px-3 py-2 text-center text-[10px] font-bold text-emerald-100 shadow-md"
                 style="background-color: #042f2e;">
                <span x-text="state.beginnerToast"></span>
            </div>

            {{-- TRAINING MODE PANEL --}}
            <div x-show="state.simMode === 'training'" class="rounded-xl border border-emerald-500/45 p-3 space-y-1.5 shadow-md"
                 style="background-color: #071018;">
                <div class="flex items-center justify-between text-[10px] font-bold text-emerald-300"
                     :style="rightHudOpen ? 'border-bottom:1px solid rgba(51,65,85,0.85);padding-bottom:6px' : ''">
                    <span>MISI LATIHAN GATE</span>
                    <div class="flex items-center gap-1.5">
                        <span class="px-1.5 py-0.5 rounded bg-amber-500/25 text-amber-200" x-text="'LV ' + state.levelNumber + '/5'"></span>
                        <button type="button" @click.prevent="rightHudOpen = !rightHudOpen"
                                :title="rightHudOpen ? 'Sembunyikan Panel Misi' : 'Tampilkan Panel Misi'"
                                class="px-1.5 py-0.5 rounded border border-slate-600 bg-slate-800/90 hover:border-emerald-400 text-slate-200 text-[9px] leading-none cursor-pointer"
                                x-text="rightHudOpen ? '−' : '+'"></button>
                    </div>
                </div>
                <div x-show="rightHudOpen" class="space-y-1.5 tabular-nums">
                <div class="text-[10px] font-bold text-white leading-snug" x-text="state.levelTitle"></div>
                <div class="text-[9px] text-slate-300 leading-snug pb-1 border-b border-slate-700/80" x-text="state.levelSubtitle"></div>

                <div class="flex justify-between">
                    <span class="text-slate-300">Target:</span>
                    <span class="font-bold text-white" x-text="'GATE ' + state.nextGate + ' / ' + state.totalGates"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-300">Dilewati:</span>
                    <span class="font-bold text-emerald-400" x-text="state.gatesPassed"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-300">Waktu Lap:</span>
                    <span class="font-bold text-amber-300" x-text="state.lapElapsedSec.toFixed(1) + 's'"></span>
                </div>
                <div class="flex justify-between" x-show="state.bestLapSec !== null" x-cloak>
                    <span class="text-slate-300">Best Lap:</span>
                    <span class="font-bold text-cyan-300" x-text="state.bestLapSec + 's'"></span>
                </div>

                {{-- Quick Level Switch Buttons --}}
                <div class="pt-1.5 border-t border-slate-700/80 grid grid-cols-5 gap-1 text-[10px]">
                    <button type="button" @click.prevent="setArena('training')"
                            class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                            :data-active="state.arena === 'training' ? '1' : '0'">L1</button>
                    <button type="button" @click.prevent="setArena('city')"
                            class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                            :data-active="state.arena === 'city' ? '1' : '0'">L2</button>
                    <button type="button" @click.prevent="setArena('coastal')"
                            class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                            :data-active="state.arena === 'coastal' ? '1' : '0'">L3</button>
                    <button type="button" @click.prevent="setArena('mountain')"
                            class="sim-opt sim-opt-emerald py-1 rounded border cursor-pointer"
                            :data-active="state.arena === 'mountain' ? '1' : '0'">L4</button>
                    <button type="button" @click.prevent="setArena('gegana')"
                            title="Level 5: Mako Gegana Kelapa Dua (Lapangan Satbantek, Satya Haprabu & Lapangan Tembak)"
                            class="sim-opt sim-opt-amber py-1 rounded border cursor-pointer"
                            :data-active="state.arena === 'gegana' ? '1' : '0'">L5</button>
                </div>
                </div>
            </div>

            {{-- COMBAT MODE PANEL (FPV KAMIKAZE & TACTICAL DROP) --}}
            <div x-show="state.simMode === 'combat'" x-cloak class="rounded-xl border border-rose-500/55 p-3 space-y-2 shadow-md"
                 style="background-color: #14080d;">
                <div class="flex items-center justify-between text-[10px] font-bold text-rose-300"
                     :style="rightHudOpen ? 'border-bottom:1px solid rgba(136,19,55,0.7);padding-bottom:6px' : ''">
                    <span>MISI TEMPUR FPV</span>
                    <div class="flex items-center gap-1.5">
                        <span class="px-1.5 py-0.5 rounded bg-rose-500/30 text-rose-100" x-text="'WAVE ' + state.combatWave"></span>
                        <button type="button" @click.prevent="rightHudOpen = !rightHudOpen"
                                :title="rightHudOpen ? 'Sembunyikan Panel Tempur' : 'Tampilkan Panel Tempur'"
                                class="px-1.5 py-0.5 rounded border border-rose-700 bg-rose-950/90 hover:border-rose-400 text-rose-100 text-[9px] leading-none cursor-pointer"
                                x-text="rightHudOpen ? '−' : '+'"></button>
                    </div>
                </div>

                <div x-show="rightHudOpen" class="space-y-2">
                <div class="space-y-1">
                    <div class="flex justify-between">
                        <span class="text-slate-300">Target Hancur:</span>
                        <span class="font-bold text-emerald-400" x-text="state.targetsDestroyed + ' / ' + state.totalCombatTargets"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-300">Drone FPV Sisa:</span>
                        <span class="font-bold" :style="{ color: state.dronesRemaining > 2 ? '#fcd34d' : '#fb7185' }" x-text="state.dronesRemaining + ' unit'"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-300">Skor Tempur:</span>
                        <span class="font-bold text-cyan-300" x-text="state.combatScore"></span>
                    </div>
                </div>

                {{-- Combat Action Controls --}}
                <div class="pt-1.5 border-t border-rose-900/60 space-y-1.5">
                    <button type="button" @click.prevent="toggleArmed()"
                            class="sim-arm-btn w-full py-1.5 rounded-lg border font-bold text-[10px] cursor-pointer"
                            :data-active="state.armed ? '1' : '0'"
                            x-text="state.armed ? '● ARMED: KAMIKAZE AKTIF [F]' : '○ SAFE MODE (KLIK ARM) [F]'"></button>

                    <div class="grid grid-cols-2 gap-1.5 text-[10px]">
                        <button type="button" @click.prevent="dropMunition()"
                                class="py-1.5 rounded-lg border border-amber-500/70 bg-amber-500/25 hover:bg-amber-500/40 text-amber-100 font-bold transition-colors cursor-pointer">
                            Drop Bom [G]
                        </button>
                        <button type="button" @click.prevent="detonateNow()"
                                class="py-1.5 rounded-lg border border-rose-500/70 bg-rose-500/25 hover:bg-rose-500/40 text-rose-100 font-bold transition-colors cursor-pointer">
                            Ledakkan [X]
                        </button>
                    </div>
                </div>

                <div class="text-[9px] text-slate-300 leading-snug pt-0.5">
                    Tukikkan drone langsung ke <span class="text-rose-300 font-semibold">Tank/Radar/Konvoi/Bunker</span> untuk serangan Kamikaze, atau arahkan gimbal ke bawah lalu tekan <span class="text-amber-300 font-semibold">G</span>.
                </div>
                </div>
            </div>

            {{-- Kill Feed Toast --}}
            <div x-show="state.simMode === 'combat' && state.lastKillFeed" x-cloak
                 class="rounded-xl bg-amber-950/95 border border-amber-400 px-3 py-2 text-center text-[10px] font-bold text-amber-100 shadow-lg">
                <span x-text="state.lastKillFeed"></span>
            </div>

            {{-- Level Completed Celebration Banner (Training) --}}
            <div x-show="state.simMode === 'training' && state.levelCompleted" x-cloak
                 class="rounded-xl bg-emerald-950/95 border border-emerald-400 p-3 space-y-2 shadow-xl">
                <div class="text-[11px] font-black text-emerald-300">LEVEL SELESAI!</div>
                <div class="text-[10px] text-slate-200"
                     x-text="'Semua gate tuntas' + (state.completedLapTime ? (' dalam ' + state.completedLapTime + 's!') : '!')"></div>
                <div class="flex gap-1.5 pt-0.5">
                    <button type="button" @click.prevent="nextLevel()"
                            class="flex-1 py-1.5 px-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-[10px] transition-colors cursor-pointer"
                            x-text="state.nextLevelKey ? ('Lanjut LV ' + (state.levelNumber + 1) + ' →') : 'Ulang ke LV 1 →'"></button>
                    <button type="button" @click.prevent="dismissLevelBanner()"
                            class="py-1.5 px-2 rounded-lg border border-slate-600 hover:border-slate-400 text-slate-200 text-[10px] transition-colors cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>

            <div x-show="state.landedScore" x-cloak
                 class="rounded-xl bg-emerald-950/90 border border-emerald-400 px-3 py-2 text-center text-[10px] font-bold text-emerald-200">
                <span x-text="state.landedScore"></span>
            </div>
        </aside>

        {{-- BEGINNER ACADEMY GRADUATION CELEBRATION OVERLAY --}}
        <div x-show="state.simMode === 'beginner' && state.beginnerCompleted" x-cloak
             class="absolute inset-0 z-30 bg-black/70 flex items-center justify-center p-4">
            <div class="rounded-2xl bg-slate-950/95 border-2 border-emerald-400 p-6 max-w-md text-center font-mono space-y-3.5 shadow-2xl">
                <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-emerald-500/20 border border-emerald-400 text-2xl mx-auto">🏆</div>
                <div class="text-lg font-black text-emerald-300">LULUS AKADEMI PILOT PEMULA!</div>
                <p class="text-xs text-slate-200 font-sans leading-relaxed">
                    Selamat! Anda telah menyelesaikan seluruh <strong>7 tahap dasar menerbangkan drone</strong> (Lepas Landas, Hover, Pitch, Roll, Yaw 360°, Gimbal, Manuver Gerbang, dan Pendaratan Presisi).
                </p>
                <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                    <button type="button" @click.prevent="setSimMode('training')"
                            class="px-4 py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-xs cursor-pointer">
                        Lanjut Latihan Sirkuit &rarr;
                    </button>
                    <button type="button" @click.prevent="setSimMode('combat')"
                            class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs cursor-pointer">
                        Coba Mode Tempur FPV &rarr;
                    </button>
                    <button type="button" @click.prevent="restartBeginner()"
                            class="px-3.5 py-2 rounded-lg border border-slate-600 hover:border-cyan-400 text-slate-200 text-xs cursor-pointer">
                        Ulang Mode Pemula
                    </button>
                </div>
            </div>
        </div>

        {{-- COMBAT VICTORY / OUT OF DRONES OVERLAY --}}
        <div x-show="state.simMode === 'combat' && state.missionStatus !== 'active'" x-cloak
             class="absolute inset-0 z-30 bg-black/65 flex items-center justify-center p-4">
            <div class="rounded-2xl bg-slate-950/95 border-2 p-6 max-w-md text-center font-mono space-y-3 shadow-2xl"
                 :style="{ borderColor: state.missionStatus === 'victory' ? '#34d399' : '#f43f5e' }">
                <div class="text-lg font-black"
                     :style="{ color: state.missionStatus === 'victory' ? '#34d399' : '#fb7185' }"
                     x-text="state.missionStatus === 'victory' ? ('MISI WAVE ' + state.combatWave + ' BERHASIL!') : 'UNIT DRONE FPV HABIS'"></div>
                <p class="text-xs text-slate-200"
                   x-text="'Target dihancurkan: ' + state.targetsDestroyed + ' / ' + state.totalCombatTargets + ' · Total Skor: ' + state.combatScore"></p>
                <div class="flex items-center justify-center gap-2 pt-1">
                    <button x-show="state.missionStatus === 'victory'" type="button" @click.prevent="nextCombatWave()"
                            class="px-4 py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-xs cursor-pointer">
                        Lanjut Wave Berikutnya &rarr;
                    </button>
                    <button type="button" @click.prevent="restartCombatMission()"
                            class="px-4 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs cursor-pointer">
                        Ulang Misi Tempur
                    </button>
                </div>
            </div>
        </div>

        {{-- CRASH OVERLAY --}}
        <div x-show="state.crashed" x-cloak
             class="absolute inset-0 z-30 bg-rose-950/60 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="rounded-2xl bg-slate-950/95 border-2 border-rose-500 p-6 max-w-md text-center font-mono space-y-3 shadow-2xl">
                <div class="text-lg font-black text-rose-400">IMPACT DETECTED</div>
                <p class="text-xs text-slate-200" x-text="state.crashMessage"></p>
                <button type="button" @click.prevent="resetDrone()"
                        class="px-5 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs cursor-pointer">
                    Reset ke Helipad H [R]
                </button>
            </div>
        </div>

        {{-- BOTTOM DUAL-STICK VISUALIZER (MODE 2) — Isolated from static shortcut bar below --}}
        <div x-show="!realFullscreen || fullscreenShowPanels"
             class="sim-hud-layer absolute bottom-11 inset-x-0 z-20 flex justify-center pointer-events-none">
            <div class="flex items-center gap-2.5 sm:gap-4 px-3 sm:px-4 py-2 rounded-2xl border border-cyan-500/35 shadow-[0_12px_32px_rgba(0,0,0,0.7)]"
                 style="background-color: #071018;">
                {{-- Left Stick: Throttle / Yaw --}}
                <div class="flex items-center gap-2.5">
                    <div class="relative w-14 h-14 rounded-full border border-cyan-500/50 bg-slate-950">
                        <div class="absolute inset-x-0 top-1/2 h-px bg-cyan-500/20"></div>
                        <div class="absolute inset-y-0 left-1/2 w-px bg-cyan-500/20"></div>
                        <div class="absolute left-1/2 top-1/2 -ml-[7px] -mt-[7px] w-3.5 h-3.5 rounded-full bg-amber-400 border border-white shadow"
                             :style="'transform: translate3d(' + (state.sticks.yaw * 20).toFixed(1) + 'px,' + (-state.sticks.throttle * 20).toFixed(1) + 'px,0)'"></div>
                    </div>
                    <div class="font-mono text-[10px] leading-tight">
                        <div class="text-amber-300 font-bold">STIK KIRI</div>
                        <div class="text-slate-300">THR / YAW</div>
                        <div class="text-slate-200">W·S / A·D</div>
                    </div>
                </div>

                <div class="h-10 w-px bg-slate-700"></div>

                {{-- Right Stick: Pitch / Roll --}}
                <div class="flex items-center gap-2.5">
                    <div class="font-mono text-[10px] leading-tight text-right">
                        <div class="text-cyan-300 font-bold">STIK KANAN</div>
                        <div class="text-slate-300">PITCH / ROLL</div>
                        <div class="text-slate-200">&uarr;&darr; / &larr;&rarr;</div>
                    </div>
                    <div class="relative w-14 h-14 rounded-full border border-cyan-500/50 bg-slate-950">
                        <div class="absolute inset-x-0 top-1/2 h-px bg-cyan-500/20"></div>
                        <div class="absolute inset-y-0 left-1/2 w-px bg-cyan-500/20"></div>
                        <div class="absolute left-1/2 top-1/2 -ml-[7px] -mt-[7px] w-3.5 h-3.5 rounded-full bg-cyan-400 border border-white shadow"
                             :style="'transform: translate3d(' + (state.sticks.roll * 20).toFixed(1) + 'px,' + (-state.sticks.pitch * 20).toFixed(1) + 'px,0)'"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- STATIC BOTTOM SHORTCUT GUIDE PILL (100% Opaque Solid Layer — Zero Dynamic Children) --}}
        <div x-show="!realFullscreen || fullscreenShowPanels"
             class="sim-hud-layer hidden sm:flex absolute bottom-2.5 inset-x-0 z-20 justify-center pointer-events-none">
            <div class="px-3.5 py-1 rounded-full border border-slate-700 font-mono text-[10px] text-slate-200 shadow-lg"
                 style="background-color: #071018;">
                <span x-show="state.simMode === 'combat'" x-cloak>F: Arm/Safe &middot; G: Drop Bom &middot; X: Detonate &middot; Q/E: Gimbal &middot; C: Kamera &middot; M: Mode Terbang &middot; R: Luncur Ulang</span>
                <span x-show="state.simMode !== 'combat'">Q/E: Gimbal Kamera &middot; C: Ganti Kamera &middot; M: Ganti Mode Terbang &middot; Space: Rem Hover &middot; R: Reset Helipad</span>
            </div>
        </div>
    </main>

    {{-- MODAL KALIBRASI REMOTE USB & PANDUAN DJI MAVIC 2 ENTERPRISE --}}
    <div x-show="remoteModalOpen" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-2xl hud-card hud-bracket rounded-2xl border border-cyan-500/45 p-5 space-y-4 max-h-[92vh] overflow-y-auto select-text"
             @click.outside="remoteModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h2 class="text-base font-bold text-white">Setup &amp; Kalibrasi Remote USB (DJI Mavic 2 Enterprise / FPV)</h2>
                    <p class="text-xs font-mono text-cyan-300">Web Gamepad API · Mode 2 Real-Time Stick Calibration</p>
                </div>
                <button type="button" @click.prevent="remoteModalOpen = false" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            {{-- Direct DJI USB Serial Connection Panel (Chrome / Edge Web Serial API) --}}
            <div class="rounded-xl border border-amber-500/50 bg-amber-500/10 p-3.5 font-mono text-xs space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="font-bold text-amber-300">KONEKSI LANGSUNG REMOTE DJI MAVIC 2 (USB SERIAL TANPA vJoy)</div>
                        <div class="text-[10px] text-slate-300 mt-0.5"
                             x-text="djiSerial.connected ? (djiSerial.portLabel + ' · RX Paket: ' + djiSerial.packetsRx + ' · Frame Stik: ' + djiSerial.stickFramesRx) : 'Colok kabel USB dari Remote DJI Mavic 2 Enterprise ke laptop lalu klik tombol di kanan.'"></div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button x-show="!djiSerial.connected" type="button" @click.prevent="connectDjiUsb(true)"
                                class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[11px] cursor-pointer">
                            Hubungkan Remote DJI
                        </button>
                        <button x-show="!djiSerial.connected" type="button" @click.prevent="connectDjiUsb(false)"
                                title="Tampilkan semua port COM USB di Windows"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-600 hover:border-amber-400 text-slate-200 text-[11px] cursor-pointer">
                            Semua Port COM
                        </button>
                        <button x-show="djiSerial.connected" x-cloak type="button" @click.prevent="disconnectDjiUsb()"
                                class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-[11px] cursor-pointer">
                            Putuskan USB
                        </button>
                    </div>
                </div>
                <div x-show="djiSerial.error" x-cloak class="rounded bg-rose-950/80 border border-rose-500/50 px-2.5 py-1.5 text-[11px] text-rose-200" x-text="djiSerial.error"></div>
                <div x-show="djiSerial.connected && djiSerial.lastHex" x-cloak class="text-[10px] text-cyan-300" x-text="'Diagnostik DUML terakhir: ' + djiSerial.lastHex"></div>
            </div>

            {{-- Live Detection Status --}}
            <div class="rounded-xl border p-3.5 font-mono text-xs space-y-2"
                 :style="state.gamepad.connected
                     ? { borderColor: 'rgba(16,185,129,0.5)', backgroundColor: 'rgba(16,185,129,0.1)' }
                     : { borderColor: 'rgba(245,158,11,0.4)', backgroundColor: 'rgba(245,158,11,0.1)' }">
                <div class="flex items-center justify-between">
                    <span class="font-bold" :style="{ color: state.gamepad.connected ? '#6ee7b7' : '#fcd34d' }"
                          x-text="state.gamepad.connected ? '● REMOTE USB TERDETEKSI' : '○ BELUM ADA GAMEPAD / REMOTE TERDETEKSI'"></span>
                    <span class="text-[10px] text-slate-400" x-show="state.gamepad.connected" x-text="state.gamepad.axes.length + ' Axis'"></span>
                </div>
                <div class="text-[11px] text-slate-200 break-all" x-text="state.gamepad.connected ? state.gamepad.name : 'Colokkan remote USB lalu gerakkan salah satu stik agar browser mengenalinya.'"></div>

                {{-- Raw Live Axis Monitor --}}
                <div x-show="state.gamepad.connected && state.gamepad.axes.length > 0" class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2">
                    <template x-for="(val, idx) in state.gamepad.axes.slice(0, 8)" :key="idx">
                        <div class="rounded bg-black/50 border border-slate-800 p-1.5">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-cyan-300" x-text="'Axis ' + idx"></span>
                                <span class="text-white" x-text="val.toFixed(2)"></span>
                            </div>
                            <div class="mt-1 h-1.5 rounded bg-slate-800 overflow-hidden relative">
                                <div class="absolute top-0 bottom-0 bg-emerald-400"
                                     :style="'left:' + Math.min(50, (val + 1) * 50) + '%; width:' + Math.abs(val * 50) + '%;'"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Channel Mapping Controls --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs font-mono">
                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5 space-y-1.5">
                    <div class="text-amber-300 font-bold text-[10px]">THROTTLE (NAIK/TURUN)</div>
                    <select x-model.number="cal.throttleAxis" @change="applyCal()" style="color-scheme:dark" class="w-full rounded bg-slate-900 border border-slate-700 px-2 py-1 text-white">
                        <template x-for="i in [0,1,2,3,4,5,6,7]" :key="i"><option :value="i" x-text="'Axis ' + i"></option></template>
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-[10px] text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="cal.invertThrottle" @change="applyCal()" class="rounded"> Invert
                    </label>
                </div>

                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5 space-y-1.5">
                    <div class="text-amber-300 font-bold text-[10px]">YAW (PUTAR)</div>
                    <select x-model.number="cal.yawAxis" @change="applyCal()" style="color-scheme:dark" class="w-full rounded bg-slate-900 border border-slate-700 px-2 py-1 text-white">
                        <template x-for="i in [0,1,2,3,4,5,6,7]" :key="i"><option :value="i" x-text="'Axis ' + i"></option></template>
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-[10px] text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="cal.invertYaw" @change="applyCal()" class="rounded"> Invert
                    </label>
                </div>

                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5 space-y-1.5">
                    <div class="text-cyan-300 font-bold text-[10px]">PITCH (MAJU/MUNDUR)</div>
                    <select x-model.number="cal.pitchAxis" @change="applyCal()" style="color-scheme:dark" class="w-full rounded bg-slate-900 border border-slate-700 px-2 py-1 text-white">
                        <template x-for="i in [0,1,2,3,4,5,6,7]" :key="i"><option :value="i" x-text="'Axis ' + i"></option></template>
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-[10px] text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="cal.invertPitch" @change="applyCal()" class="rounded"> Invert
                    </label>
                </div>

                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5 space-y-1.5">
                    <div class="text-cyan-300 font-bold text-[10px]">ROLL (KIRI/KANAN)</div>
                    <select x-model.number="cal.rollAxis" @change="applyCal()" style="color-scheme:dark" class="w-full rounded bg-slate-900 border border-slate-700 px-2 py-1 text-white">
                        <template x-for="i in [0,1,2,3,4,5,6,7]" :key="i"><option :value="i" x-text="'Axis ' + i"></option></template>
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-[10px] text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="cal.invertRoll" @change="applyCal()" class="rounded"> Invert
                    </label>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs font-mono">
                <label class="rounded-lg border border-slate-800 bg-black/40 p-2.5 flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" x-model="cal.centeredThrottle" @change="applyCal()" class="rounded">
                    <span class="text-[10px] text-slate-300">Stik Throttle Pegas Tengah (Remote DJI Mavic 2)</span>
                </label>
                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5">
                    <div class="flex justify-between text-[10px] text-slate-400">
                        <span>Deadzone</span>
                        <span class="text-white" x-text="Math.round(cal.deadzone * 100) + '%'"></span>
                    </div>
                    <input type="range" min="0" max="0.18" step="0.01" x-model.number="cal.deadzone" @input="applyCal()" class="w-full accent-cyan-400">
                </div>
                <div class="rounded-lg border border-slate-800 bg-black/40 p-2.5">
                    <div class="flex justify-between text-[10px] text-slate-400">
                        <span>Expo (Kehalusan Stik)</span>
                        <span class="text-white" x-text="Math.round(cal.expo * 100) + '%'"></span>
                    </div>
                    <input type="range" min="0" max="0.6" step="0.05" x-model.number="cal.expo" @input="applyCal()" class="w-full accent-amber-400">
                </div>
            </div>

            {{-- Step-by-Step Guide for DJI Mavic 2 Enterprise Remote --}}
            <div class="rounded-xl border border-amber-500/35 bg-amber-500/[0.08] p-3.5 text-xs text-slate-200 space-y-1.5 leading-relaxed">
                <div class="font-mono font-bold text-amber-300 text-[11px]">CARA PAKAI REMOTE DJI SMART CONTROLLER (RM500) / MAVIC 2 DI LAPTOP:</div>
                <ol class="list-decimal list-inside space-y-1 text-[11px] text-slate-300">
                    <li><strong>Jika Daftar Port Serial Kosong (Smart Controller RM500):</strong> Saat kabel USB-C dicolok, <strong>JANGAN pilih "Transfer File / MTP"</strong> di layar Smart Controller (mode MTP mematikan port COM Serial). Usap layar Smart Controller dari atas &rarr; ketuk notifikasi USB &rarr; ganti ke <strong>Hanya Mengisi Daya (Charging)</strong> atau aktifkan <strong>USB Debugging</strong>, lalu cabut-colok ulang kabel USB-C sampai muncul <em>USB Serial Device (COMx)</em>.</li>
                    <li><strong>Hubungkan di Chrome / Edge:</strong> Klik <strong>Hubungkan Remote DJI</strong> (atau <strong>Semua Port COM</strong>) di atas lalu pilih port <em>USB Serial Device (COMx)</em>. Driver bawaan Windows 10/11 (<code>usbser</code>) sudah mendukung tanpa perlu vJoy.</li>
                    <li>Begitu terhubung, gerakkan stik kiri &amp; kanan &rarr; panel <strong>Axis 0–4</strong> langsung bergerak. Roda jempol kiri (Axis 4) otomatis menggerakkan <strong>Gimbal Kamera</strong>!</li>
                </ol>
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                <button type="button" @click.prevent="resetCal()"
                        class="px-3 py-1.5 rounded-lg border border-slate-700 hover:border-amber-400 text-slate-300 font-mono text-xs cursor-pointer">
                    Reset Kalibrasi Default
                </button>
                <button type="button" @click.prevent="remoteModalOpen = false"
                        class="px-4 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white font-mono text-xs font-bold cursor-pointer">
                    Selesai &amp; Terbang
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function droneSimulatorPage() {
    // Keep Three.js WebGL engine & Web Serial driver outside Alpine's reactive Proxy
    let simEngine = null;
    let djiDriver = null;

    return {
        engineReady: false,
        initError: '',
        selectedArena: 'training',
        soundOn: false,
        remoteModalOpen: false,
        leftHudOpen: true,
        rightHudOpen: true,
        realFullscreen: false,
        fullscreenShowPanels: false,
        realCamFilter: true,
        djiSerial: {
            supported: true,
            connected: false,
            portLabel: '',
            packetsRx: 0,
            stickFramesRx: 0,
            lastHex: '',
            error: '',
            axes: [0, 0, 0, 0, 0],
        },
        cal: {
            throttleAxis: 1,
            yawAxis: 0,
            pitchAxis: 3,
            rollAxis: 2,
            invertThrottle: true,
            invertYaw: false,
            invertPitch: true,
            invertRoll: false,
            deadzone: 0.06,
            expo: 0.25,
            centeredThrottle: true,
        },
        state: {
            simMode: 'training',
            arena: 'training',
            levelNumber: 1,
            levelTitle: 'Level 1 · Sirkuit Taman & Hanggar',
            levelSubtitle: 'Lapangan Hijau · Danau Kecil · Hanggar · Windsock',
            nextLevelKey: 'city',
            levelCompleted: false,
            completedLapTime: null,
            beginnerStepIndex: 0,
            beginnerStepNumber: 1,
            beginnerTotalSteps: 7,
            beginnerStepTitle: 'Lepas Landas & Hover Stabil',
            beginnerStepInstruction: 'Tahan [W] (atau dorong Stik Kiri ke atas) hingga masuk cincin biru di atas Helipad (≥ 3.5 m), lalu lepas stik agar melayang tenang.',
            beginnerStepKeys: 'TAHAN [W] / STIK KIRI ↑',
            beginnerStepTip: 'Lepas semua tombol saat sudah di dalam cincin — GPS otomatis menahan posisi drone.',
            beginnerProgress: 0,
            beginnerCompleted: false,
            beginnerToast: '',
            armed: true,
            combatWave: 1,
            combatScore: 0,
            targetsDestroyed: 0,
            totalCombatTargets: 12,
            dronesRemaining: 10,
            ewJamPct: 0,
            signalLost: false,
            missionStatus: 'active',
            lastKillFeed: '',
            fps: 60,
            gpuName: '',
            isSoftwareGpu: false,
            flightMode: 'mavic_gps',
            mavicSpeedTier: 'normal',
            cameraView: 'fpv',
            fpvUptiltDeg: 22,
            windLevel: 0,
            quality: 'hd',
            timeOfDay: 'day',
            colorGrade: 'cinematic',
            motionBlurEnabled: true,
            altitude: 0,
            speedKmh: 0,
            heading: 0,
            gimbalPitchDeg: -10,
            batteryPct: 100,
            airborne: false,
            crashed: false,
            crashMessage: '',
            landedScore: '',
            nextGate: 1,
            totalGates: 10,
            gatesPassed: 0,
            lapElapsedSec: 0,
            bestLapSec: null,
            sticks: { throttle: 0, yaw: 0, pitch: 0, roll: 0 },
            gamepad: { connected: false, name: '', axes: [], buttonsCount: 0 },
        },

        init() {
            const boot = () => {
                if (!window.THREE || !window.DroneFpvSimulator || !window.DroneSimCinematicFx) {
                    setTimeout(boot, 80);
                    return;
                }
                try {
                    simEngine = new window.DroneFpvSimulator.DroneSimulatorEngine(
                        this.$refs.simContainer,
                        this.$refs.osdCanvas,
                        (snapshot) => {
                            for (const key in snapshot) {
                                if (key === 'calibration') continue;
                                if (key === 'sticks') {
                                    const s = snapshot.sticks;
                                    const st = this.state.sticks;
                                    if (st.throttle !== s.throttle) st.throttle = s.throttle;
                                    if (st.yaw !== s.yaw) st.yaw = s.yaw;
                                    if (st.pitch !== s.pitch) st.pitch = s.pitch;
                                    if (st.roll !== s.roll) st.roll = s.roll;
                                    continue;
                                }
                                if (key === 'gamepad') {
                                    const g = snapshot.gamepad;
                                    const gp = this.state.gamepad;
                                    if (gp.connected !== g.connected) gp.connected = g.connected;
                                    if (gp.name !== g.name) gp.name = g.name;
                                    if (this.remoteModalOpen) {
                                        gp.axes = g.axes;
                                        gp.buttonsCount = g.buttonsCount;
                                    }
                                    continue;
                                }
                                if (this.state[key] !== snapshot[key]) {
                                    this.state[key] = snapshot[key];
                                }
                            }
                        }
                    );
                    this.cal = { ...simEngine.calibration };
                    const ok = simEngine.init();
                    this.engineReady = ok;
                    if (!ok) {
                        this.initError = 'WebGL tidak tersedia di browser ini.';
                    }
                    if (window.DjiSerialController) {
                        let lastDjiUiSync = 0;
                        djiDriver = new window.DjiSerialController((status) => {
                            // Always deliver raw stick axes to 3D engine at full 40 Hz (zero latency)
                            simEngine?.setSerialRemoteInput(status.connected, status.portLabel, status.axes);
                            // Throttle Alpine DOM updates to 400ms (or immediately on connect/disconnect/error)
                            // and patch fields in-place so header never repaints 55x/sec!
                            const now = performance.now();
                            const stateChanged =
                                this.djiSerial.connected !== status.connected ||
                                this.djiSerial.error !== status.error ||
                                this.djiSerial.portLabel !== status.portLabel;
                            if (stateChanged || this.remoteModalOpen || now - lastDjiUiSync >= 400) {
                                lastDjiUiSync = now;
                                if (this.djiSerial.connected !== status.connected) this.djiSerial.connected = status.connected;
                                if (this.djiSerial.portLabel !== status.portLabel) this.djiSerial.portLabel = status.portLabel;
                                if (this.djiSerial.error !== status.error) this.djiSerial.error = status.error;
                                if (this.djiSerial.stickFramesRx !== status.stickFramesRx) this.djiSerial.stickFramesRx = status.stickFramesRx;
                                if (this.remoteModalOpen) {
                                    this.djiSerial.packetsRx = status.packetsRx;
                                    this.djiSerial.lastHex = status.lastHex;
                                    this.djiSerial.axes = status.axes;
                                }
                            }
                        });
                        this.djiSerial.supported = window.DjiSerialController.isSupported();
                    }
                } catch (e) {
                    this.initError = 'Gagal memulai WebGL 3D: ' + (e?.message || 'Unknown error');
                }
            };
            this.$nextTick(boot);
        },

        async connectDjiUsb(filterDjiOnly = true) {
            if (!djiDriver) {
                this.djiSerial.error = 'Driver Web Serial belum termuat. Muat ulang halaman.';
                this.remoteModalOpen = true;
                return;
            }
            const ok = await djiDriver.connect(filterDjiOnly);
            if (!ok) {
                this.remoteModalOpen = true;
            }
        },

        async disconnectDjiUsb() {
            if (djiDriver) {
                await djiDriver.disconnect();
            }
        },

        setFlightMode(mode) { simEngine?.setFlightMode(mode); },
        setSimMode(mode) {
            if (mode === 'beginner' && !this.soundOn) {
                this.soundOn = true;
                simEngine?.setSoundEnabled(true);
            }
            simEngine?.setSimMode(mode);
            if (simEngine && mode === 'training') {
                this.selectedArena = simEngine.arena;
            }
        },
        restartBeginner() { simEngine?.restartBeginner(); },
        skipBeginnerStep() { simEngine?.skipBeginnerStep(); },
        toggleArmed() { simEngine?.toggleArmed(); },
        dropMunition() { simEngine?.dropMunition(); },
        detonateNow() { simEngine?.triggerKamikazeDetonate('DETONASI MANUAL!'); },
        nextCombatWave() { simEngine?.nextCombatWave(); },
        restartCombatMission() { simEngine?.restartCombatMission(); },
        setArena(name) {
            this.selectedArena = name;
            simEngine?.setArena(name);
        },
        nextLevel() {
            simEngine?.nextLevel();
            if (simEngine) {
                this.selectedArena = simEngine.arena;
            }
        },
        dismissLevelBanner() { simEngine?.dismissLevelBanner(); },
        setCameraView(view) { simEngine?.setCameraView(view); },
        setMavicTier(tier) { simEngine?.setMavicSpeedTier(tier); },
        setWind(mps) { simEngine?.setWindLevel(mps); },
        setFpvUptilt(deg) { simEngine?.setFpvUptilt(deg); },
        setQuality(q) { simEngine?.setQuality(q); },
        setTimeOfDay(tod) { simEngine?.setTimeOfDay(tod); },
        setColorGrade(grade) { simEngine?.setColorGrade(grade); },
        toggleMotionBlur() { simEngine?.setMotionBlur(!this.state.motionBlurEnabled); },
        toggleRealCamOptics() { simEngine?.setRealCamOptics(this.realCamFilter); },
        resetDrone() { simEngine?.resetDrone(); },

        toggleSound() {
            this.soundOn = !this.soundOn;
            simEngine?.setSoundEnabled(this.soundOn);
        },

        applyCal() {
            simEngine?.updateCalibration(this.cal);
        },

        resetCal() {
            simEngine?.resetCalibration();
            if (simEngine) {
                this.cal = { ...simEngine.calibration };
            }
        },

        triggerViewportResize() {
            this.$nextTick(() => simEngine?.handleResize());
            setTimeout(() => simEngine?.handleResize(), 80);
            setTimeout(() => simEngine?.handleResize(), 240);
        },

        enterRealFullscreen() {
            this.realFullscreen = true;
            this.fullscreenShowPanels = false;
            const el = document.documentElement;
            if (el && el.requestFullscreen && !document.fullscreenElement) {
                el.requestFullscreen().catch(() => {});
            }
            this.triggerViewportResize();
        },

        exitRealFullscreen() {
            this.realFullscreen = false;
            this.fullscreenShowPanels = false;
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(() => {});
            }
            this.triggerViewportResize();
        },

        handleFullscreenChange() {
            if (!document.fullscreenElement && this.realFullscreen) {
                this.realFullscreen = false;
                this.fullscreenShowPanels = false;
            }
            this.triggerViewportResize();
        },

        toggleFullscreenPanels() {
            this.fullscreenShowPanels = !this.fullscreenShowPanels;
        },

        cycleCameraView() {
            const order = ['fpv', 'chase', 'los'];
            const next = order[(order.indexOf(this.state.cameraView) + 1) % order.length];
            simEngine?.setCameraView(next);
        },

        handleGlobalShortcut(e) {
            const tag = (e.target && e.target.tagName ? e.target.tagName : '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
            if (e.repeat) return;
            if (e.code === 'KeyH' && this.realFullscreen) {
                e.preventDefault();
                this.toggleFullscreenPanels();
            } else if (e.code === 'Escape' && this.realFullscreen && !document.fullscreenElement) {
                this.exitRealFullscreen();
            }
        },
    };
}
</script>
@endsection
