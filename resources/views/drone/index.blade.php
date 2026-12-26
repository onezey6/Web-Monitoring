@extends('layouts.app', ['initialTheme' => $preference->active_theme])

@section('title', 'Live Drone Command Portal // Tactical HUD')

@section('content')
<div x-data="dronePortal({
        baseUrl: '{{ url('/') }}',
        initialTheme: '{{ $preference->active_theme }}',
        isAdmin: @js($isAdmin ?? false),
        nextCode: '{{ $nextCode }}',
        droneConfig: @js($droneConfig),
     })"
     x-init="init()"
     class="min-h-screen flex flex-col">

    {{-- TOP TACTICAL HEADER (PORTAL DRONE TERPISAH) --}}
    <header class="sticky top-0 z-30 hud-glass border-b border-slate-300/80 dark:border-amber-500/30">
        <div class="w-full px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-lg bg-amber-500/15 border border-amber-500/50 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1 class="font-bold text-sm sm:text-base tracking-tight text-slate-900 dark:text-white truncate">Live Drone Portal</h1>
                        <span class="hidden sm:inline-flex items-center gap-1 font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/40">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            AERIAL OPS
                        </span>
                    </div>
                    <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400" x-text="liveClock"></p>
                </div>

                {{-- 2-Portal Switcher: Live CCTV & Live Drone --}}
                <nav aria-label="Pilih Portal Monitoring"
                     class="inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100/90 dark:bg-slate-900/90 p-0.5 ml-1 sm:ml-2 shrink-0">
                    <a href="{{ route('cctv') }}"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-semibold text-slate-700 dark:text-slate-200 hover:bg-cyan-500/15 hover:text-cyan-600 dark:hover:text-cyan-300 transition-colors">
                        <svg class="w-3.5 h-3.5 text-cyan-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                        <span>Live CCTV</span>
                    </a>
                    <a href="{{ route('drone.index') }}"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-semibold bg-amber-600 dark:bg-amber-500 text-white dark:text-slate-950 shadow-sm">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-300 dark:bg-slate-950 animate-pulse"></span>
                        <span>Live Drone</span>
                    </a>
                </nav>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button type="button"
                        @click.prevent="guideModalOpen = true"
                        class="hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-amber-500/50 bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 font-mono text-xs font-semibold transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Panduan DJI Pilot</span>
                </button>

                <button x-show="isAdmin" type="button"
                        @click.prevent="openCreateModal()"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 font-semibold text-xs transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span class="hidden sm:inline">Tambah Unit Drone</span>
                    <span class="sm:hidden">Tambah</span>
                </button>

                <button type="button"
                        @click.prevent="toggleTheme()"
                        title="Ganti Tema Dark / Light"
                        class="p-2 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-amber-400 hover:border-amber-500 transition-all cursor-pointer">
                    <svg x-show="theme === 'dark'" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <svg x-show="theme !== 'dark'" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                    </svg>
                </button>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            title="Keluar"
                            class="p-2 rounded-lg border border-rose-500/30 text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 transition-all cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </header>

    {{-- MAIN WORKSPACE --}}
    <main class="flex-1 max-w-[1600px] w-full mx-auto px-4 sm:px-6 py-5 space-y-4">

        {{-- KPI & RTMP GATEWAY BAR --}}
        <section class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Unit Drone</div>
                <div class="text-2xl font-bold font-mono text-slate-900 dark:text-white mt-0.5" x-text="kpi.total"></div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-emerald-500/30 p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Sedang Mengudara (Live)</div>
                <div class="text-2xl font-bold font-mono text-emerald-600 dark:text-emerald-400 mt-0.5 flex items-center gap-2">
                    <span x-text="kpi.live"></span>
                    <span x-show="kpi.live > 0" class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                </div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-amber-500/30 p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-amber-600 dark:text-amber-400">Standby Siaga</div>
                <div class="text-2xl font-bold font-mono text-amber-600 dark:text-amber-300 mt-0.5" x-text="kpi.standby"></div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-rose-500/30 p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-rose-600 dark:text-rose-400">Offline</div>
                <div class="text-2xl font-bold font-mono text-rose-600 dark:text-rose-400 mt-0.5" x-text="kpi.offline"></div>
            </div>
            <div class="col-span-2 lg:col-span-1 hud-card hud-bracket rounded-xl border border-cyan-500/30 p-3.5 flex flex-col justify-between">
                <div class="text-[10px] font-mono uppercase tracking-wider text-cyan-700 dark:text-cyan-300">Server Ingest RTMP</div>
                <div class="font-mono text-xs font-bold text-slate-900 dark:text-white truncate mt-1"
                     x-text="'rtmp://' + droneConfig.rtmp_host + ':' + droneConfig.rtmp_port + '/' + droneConfig.rtmp_app"></div>
            </div>
        </section>

        {{-- FILTER, MODE SWITCHER & SEARCH BAR --}}
        <section class="hud-glass rounded-xl border border-slate-200 dark:border-slate-800 p-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 p-0.5 text-xs font-mono">
                    <button type="button" @click.prevent="switchTab('wall')"
                            class="px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'wall' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Live Drone Wall
                    </button>
                    <button type="button" @click.prevent="switchTab('map')"
                            class="px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'map' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Peta Operasi Drone
                    </button>
                </div>

                <div class="inline-flex items-center gap-1 text-xs font-mono">
                    <template x-for="st in ['ALL', 'Live', 'Standby', 'Offline']" :key="st">
                        <button type="button" @click.prevent="statusFilter = st; fetchDrones()"
                                class="px-2.5 py-1.5 rounded-lg border transition-colors cursor-pointer"
                                :class="statusFilter === st
                                    ? 'border-amber-500 bg-amber-500/15 text-amber-700 dark:text-amber-300 font-bold'
                                    : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-amber-500/50'"
                                x-text="st === 'ALL' ? 'Semua' : st"></button>
                    </template>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 flex-1 sm:flex-initial justify-end">
                <input type="search"
                       x-model="search"
                       @input.debounce.300ms="fetchDrones()"
                       placeholder="Cari unit, model, pilot, misi..."
                       class="w-full sm:w-64 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950/80 px-3 py-1.5 text-xs font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none">

                <button type="button" @click.prevent="fetchDrones()"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-700 dark:text-slate-200 hover:border-amber-500 cursor-pointer">
                    Refresh
                </button>
            </div>
        </section>

        {{-- TOAST NOTIFICATION --}}
        <div x-show="toast.show" x-cloak x-transition
             class="fixed bottom-5 right-5 z-50 max-w-md rounded-xl border px-4 py-3 shadow-2xl font-mono text-xs flex items-center gap-2.5"
             :class="toast.type === 'error'
                 ? 'bg-rose-950/95 border-rose-500/60 text-rose-200'
                 : 'bg-slate-900/95 border-emerald-500/60 text-emerald-200'">
            <span class="w-2 h-2 rounded-full shrink-0" :class="toast.type === 'error' ? 'bg-rose-400' : 'bg-emerald-400'"></span>
            <span x-text="toast.message"></span>
        </div>

        {{-- TAB 1: LIVE DRONE WALL --}}
        <section x-show="activeTab === 'wall'" class="space-y-4">
            <div x-show="!loading && drones.length === 0" x-cloak
                 class="hud-card hud-bracket rounded-2xl border border-slate-200 dark:border-slate-800 p-10 text-center space-y-3">
                <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-500/15 border border-amber-500/40 flex items-center justify-center text-amber-500">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                </div>
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Belum Ada Unit Drone Terdaftar</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                    Tambahkan unit drone pertama Anda (misalnya DJI Mavic 2 Enterprise) untuk langsung mendapatkan Link RTMP &amp; Stream Key otomatis.
                </p>
                <button x-show="isAdmin" type="button" @click.prevent="openCreateModal()"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-semibold cursor-pointer">
                    + Tambah Unit Drone Pertama
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4">
                <template x-for="drone in drones" :key="drone.id">
                    <article class="hud-card hud-bracket hud-glow rounded-xl border border-slate-200 dark:border-slate-800 overflow-hidden flex flex-col"
                             x-data="dronePlayerCard(drone)"
                             x-init="initPlayer()"
                             @drone-reload-all.window="reconnect()"
                             @drone-signal-live.window="if ($event.detail?.id === drone.id && streamState !== 'live' && streamState !== 'connecting') reconnect()"
                             @drone-signal-standby.window="if ($event.detail?.id === drone.id) { destroyPlayer(); streamState = 'standby'; }">

                        {{-- Card Top Telemetry Header --}}
                        <div class="px-3.5 py-2.5 border-b border-slate-200 dark:border-slate-800/90 flex items-center justify-between gap-2 bg-slate-50/70 dark:bg-black/30">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300"
                                          x-text="drone.drone_code"></span>
                                    <h3 class="text-sm font-bold text-slate-900 dark:text-white truncate" x-text="drone.name"></h3>
                                </div>
                                <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                    <span x-text="drone.drone_model"></span>
                                    <template x-if="drone.pilot_name">
                                        <span x-text="' · Pilot: ' + drone.pilot_name"></span>
                                    </template>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-mono font-bold border"
                                      :class="streamState === 'live' || drone.status === 'Live'
                                          ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-600 dark:text-emerald-300'
                                          : (drone.status === 'Offline'
                                              ? 'bg-rose-500/15 border-rose-500/40 text-rose-600 dark:text-rose-300'
                                              : 'bg-amber-500/15 border-amber-500/40 text-amber-700 dark:text-amber-300')">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="streamState === 'live' || drone.status === 'Live' ? 'bg-emerald-400 animate-pulse' : (drone.status === 'Offline' ? 'bg-rose-400' : 'bg-amber-400')"></span>
                                    <span x-text="streamState === 'live' ? 'ON AIR' : drone.status.toUpperCase()"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Live Video Stage (16:9) --}}
                        <div class="relative aspect-video bg-slate-950 overflow-hidden group">
                            {{-- HLS Video Element --}}
                            <video x-show="useVideoElement()"
                                   x-ref="videoEl"
                                   autoplay muted playsinline controls
                                   class="w-full h-full object-cover bg-black"></video>

                            {{-- WebRTC / YouTube Embed Iframe --}}
                            <template x-if="!useVideoElement()">
                                <iframe :src="activeIframeUrl()"
                                        class="w-full h-full border-0 bg-black"
                                        allow="autoplay; fullscreen; picture-in-picture; encrypted-media"
                                        allowfullscreen></iframe>
                            </template>

                            {{-- Standby / Waiting RTMP Signal Overlay --}}
                            <div x-show="useVideoElement() && streamState !== 'live'"
                                 class="absolute inset-0 flex flex-col items-center justify-center p-4 text-center bg-slate-950/90 tv-static">
                                <div class="rounded-xl bg-black/80 border border-amber-500/35 px-4 py-3 max-w-sm space-y-2 backdrop-blur-md">
                                    <div class="inline-flex items-center gap-1.5 font-mono text-[10px] font-bold tracking-wider"
                                         :class="streamState === 'connecting' ? 'text-cyan-300' : 'text-amber-300'">
                                        <span class="w-2 h-2 rounded-full"
                                              :class="streamState === 'connecting' ? 'bg-cyan-400 animate-ping' : 'bg-amber-400'"></span>
                                        <span x-text="streamState === 'connecting' ? 'MENGHUBUNGKAN STREAM DRONE...' : 'STANDBY // MENUNGGU SINYAL PILOT'"></span>
                                    </div>
                                    <p class="text-[11px] text-slate-300" x-show="drone.stream_mode === 'RTMP_INGEST'">
                                        Tempel link RTMP di aplikasi <strong>DJI Pilot / DJI Fly</strong> lalu tekan <strong>Start Live</strong>, kemudian klik <strong>Reconnect</strong>.
                                    </p>
                                    <p class="text-[11px] text-slate-300" x-show="drone.stream_mode === 'HLS'">
                                        Menunggu stream HLS aktif dari URL tujuan.
                                    </p>
                                    <div class="flex items-center justify-center gap-2 pt-1">
                                        <button type="button" @click.prevent="reconnect()"
                                                class="px-3 py-1 rounded-md bg-amber-500 hover:bg-amber-400 text-slate-950 font-mono text-[11px] font-bold cursor-pointer">
                                            Reconnect
                                        </button>
                                        <button type="button" @click.prevent="probeDrone(drone)"
                                                class="px-3 py-1 rounded-md border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-200 font-mono text-[11px] cursor-pointer">
                                            Cek Sinyal
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Top-Right Playback Controls Overlay --}}
                            <div class="absolute top-2 right-2 flex items-center gap-1.5 z-10">
                                <template x-if="drone.stream_mode === 'RTMP_INGEST'">
                                    <button type="button"
                                            @click.prevent="toggleLowLatency()"
                                            :title="preferWebRtc ? 'Pindah ke HLS Proxy (Cadangan)' : 'Pindah ke WebRTC Realtime (<1 detik)'"
                                            class="px-2 py-1 rounded bg-black/75 border text-[10px] font-mono font-bold backdrop-blur cursor-pointer"
                                            :class="preferWebRtc ? 'border-emerald-400 text-emerald-300' : 'border-cyan-400/50 text-cyan-200'"
                                            x-text="preferWebRtc ? 'WEBRTC <1s' : 'HLS PROXY'"></button>
                                </template>
                                <button type="button"
                                        @click.prevent="openFocus(drone)"
                                        class="px-2 py-1 rounded bg-black/75 border border-white/20 hover:border-amber-400 text-white text-[10px] font-mono font-bold backdrop-blur cursor-pointer">
                                    FOKUS
                                </button>
                            </div>
                        </div>

                        {{-- RTMP Quick-Copy Box & Mission Details --}}
                        <div class="p-3.5 space-y-2.5 flex-1 flex flex-col justify-between">
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="text-slate-600 dark:text-slate-300 truncate"
                                          x-text="drone.sector_mission || 'Belum ada catatan misi/sektor'"></span>
                                    <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 shrink-0"
                                          x-text="drone.stream_mode"></span>
                                </div>

                                {{-- Link RTMP Siap Salin untuk Pilot --}}
                                <template x-if="drone.stream_mode === 'RTMP_INGEST'">
                                    <div class="rounded-lg border border-amber-500/30 bg-amber-500/[0.06] p-2 space-y-1">
                                        <div class="flex items-center justify-between text-[10px] font-mono text-amber-700 dark:text-amber-300">
                                            <span>LINK RTMP PILOT (DJI PILOT / FLY)</span>
                                            <button type="button" @click.prevent="copyText(drone.rtmp_ingest_url, 'Link RTMP ' + drone.drone_code + ' disalin!')"
                                                    class="font-bold underline hover:text-amber-200 cursor-pointer">
                                                Salin RTMP
                                            </button>
                                        </div>
                                        <div class="font-mono text-[11px] text-slate-800 dark:text-slate-200 truncate select-all"
                                             x-text="drone.rtmp_ingest_url"></div>
                                    </div>
                                </template>

                                <template x-if="drone.stream_mode !== 'RTMP_INGEST'">
                                    <div class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-black/30 p-2">
                                        <div class="flex items-center justify-between text-[10px] font-mono text-slate-500 dark:text-slate-400">
                                            <span>URL STREAM SUMBER</span>
                                            <button type="button" @click.prevent="copyText(drone.custom_stream_url || drone.resolved_playback_url, 'URL stream disalin!')"
                                                    class="text-cyan-500 font-bold underline cursor-pointer">
                                                Salin URL
                                            </button>
                                        </div>
                                        <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300 truncate select-all"
                                             x-text="drone.custom_stream_url || drone.resolved_playback_url"></div>
                                    </div>
                                </template>
                            </div>

                            {{-- Action Footer --}}
                            <div class="pt-2 border-t border-slate-200 dark:border-slate-800/80 flex flex-wrap items-center justify-between gap-2 text-[11px] font-mono">
                                <div class="flex items-center gap-1.5">
                                    <button type="button" @click.prevent="reconnect()"
                                            class="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 hover:border-amber-500 text-slate-700 dark:text-slate-200 cursor-pointer">
                                        Muat Ulang
                                    </button>
                                    <button type="button" @click.prevent="openPilotDetail(drone)"
                                            class="px-2 py-1 rounded border border-cyan-500/40 bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 hover:bg-cyan-500/20 cursor-pointer">
                                        Detail RTMP
                                    </button>
                                </div>

                                <div x-show="isAdmin" class="flex items-center gap-1.5">
                                    <button type="button" @click.prevent="cycleStatus(drone)"
                                            title="Ubah Status Cepat (Live / Standby / Offline)"
                                            class="px-2 py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/15 cursor-pointer"
                                            x-text="drone.status === 'Live' ? 'Set Standby' : 'Set Live'"></button>
                                    <button type="button" @click.prevent="openEditModal(drone)"
                                            class="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 hover:border-amber-500 text-slate-700 dark:text-slate-200 cursor-pointer">
                                        Edit
                                    </button>
                                    <button type="button" @click.prevent="deleteDrone(drone)"
                                            class="px-2 py-1 rounded border border-rose-500/40 text-rose-600 dark:text-rose-400 hover:bg-rose-500/15 cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        </section>

        {{-- TAB 2: PETA OPERASI KHUSUS DRONE --}}
        <section x-show="activeTab === 'map'" x-cloak class="space-y-3">
            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-3 flex flex-wrap items-center justify-between gap-2 text-xs font-mono">
                <span class="text-slate-700 dark:text-slate-200 font-semibold">
                    Peta Titik Terbang Drone (Terpisah dari 6.745 Titik CCTV)
                </span>
                <div class="inline-flex rounded-lg border border-slate-300 dark:border-slate-700 overflow-hidden text-[11px]">
                    <button type="button" @click.prevent="setMapLayer('google')"
                            class="px-2.5 py-1 cursor-pointer"
                            :class="mapLayer === 'google' ? 'bg-amber-600 text-white font-bold' : 'text-slate-400'">Google Maps</button>
                    <button type="button" @click.prevent="setMapLayer('satellite')"
                            class="px-2.5 py-1 cursor-pointer"
                            :class="mapLayer === 'satellite' ? 'bg-amber-600 text-white font-bold' : 'text-slate-400'">Satelit</button>
                    <button type="button" @click.prevent="setMapLayer('dark')"
                            class="px-2.5 py-1 cursor-pointer"
                            :class="mapLayer === 'dark' ? 'bg-amber-600 text-white font-bold' : 'text-slate-400'">Dark Modern</button>
                </div>
            </div>
            <div id="drone-tactical-map" class="w-full h-[68vh] rounded-xl border border-amber-500/30 overflow-hidden z-10"></div>
        </section>
    </main>

    {{-- MODAL FOKUS LAYAR BESAR + REKAM KLIP 15D --}}
    <div x-show="focusDrone" x-cloak
         class="fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-3 sm:p-6">
        <div class="w-full max-w-6xl hud-card hud-bracket rounded-2xl border border-amber-500/40 overflow-hidden flex flex-col max-h-[94vh]"
             @click.outside="closeFocus()">
            <div class="px-4 py-3 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-500/50 text-amber-300 font-mono text-xs font-bold"
                              x-text="focusDrone?.drone_code"></span>
                        <h3 class="font-bold text-white truncate" x-text="focusDrone?.name"></h3>
                    </div>
                    <p class="text-xs font-mono text-slate-400 truncate mt-0.5"
                       x-text="(focusDrone?.drone_model || '') + (focusDrone?.pilot_name ? ' · Pilot: ' + focusDrone.pilot_name : '') + (focusDrone?.sector_mission ? ' · ' + focusDrone.sector_mission : '')"></p>
                </div>

                <div class="flex items-center gap-2">
                    <span x-show="focusDrone && focusDrone.stream_mode === 'RTMP_INGEST'"
                          class="px-2 py-1 rounded-md border font-mono text-[10px] font-bold"
                          :class="focusMode === 'webrtc' ? 'border-emerald-500/60 bg-emerald-500/15 text-emerald-300' : 'border-cyan-500/60 bg-cyan-500/15 text-cyan-200'"
                          x-text="focusMode === 'webrtc' ? '● WEBRTC REALTIME <1s' : '● HLS PROXY'"></span>
                    <button type="button"
                            x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                            @click.prevent="recordFocusClip()"
                            :disabled="recordingClip"
                            class="px-3 py-1.5 rounded-lg border border-rose-500/60 bg-rose-500/15 hover:bg-rose-500/30 text-rose-200 font-mono text-xs font-bold cursor-pointer disabled:opacity-60"
                            x-text="recordingClip ? ('● MEREKAM ' + clipCountdown + 's') : '● Rekam Klip 15d'"></button>
                    <button type="button" @click.prevent="closeFocus()"
                            class="px-3 py-1.5 rounded-lg border border-slate-700 hover:border-amber-400 text-slate-200 font-mono text-xs cursor-pointer">
                        Tutup (Esc)
                    </button>
                </div>
            </div>

            <div class="relative aspect-video bg-black flex-1 min-h-0">
                <video x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                       x-ref="focusVideoEl"
                       autoplay muted playsinline controls
                       class="w-full h-full object-cover bg-black"></video>
                <template x-if="focusDrone && (focusDrone.stream_mode === 'WEBRTC' || focusDrone.stream_mode === 'YOUTUBE_EMBED')">
                    <iframe :src="focusDrone.resolved_playback_url"
                            class="w-full h-full border-0 bg-black"
                            allow="autoplay; fullscreen; picture-in-picture"
                            allowfullscreen></iframe>
                </template>
            </div>
        </div>
    </div>

    {{-- MODAL DETAIL LINK RTMP & STREAM KEY PILOT --}}
    <div x-show="pilotDetailDrone" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-xl hud-card hud-bracket rounded-2xl border border-amber-500/40 p-5 space-y-4 max-h-[90vh] overflow-y-auto"
             @click.outside="pilotDetailDrone = null">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white" x-text="'Konfigurasi Stream: ' + (pilotDetailDrone?.name || '')"></h3>
                    <p class="text-xs font-mono text-amber-500" x-text="(pilotDetailDrone?.drone_code || '') + ' · ' + (pilotDetailDrone?.drone_model || '')"></p>
                </div>
                <button type="button" @click.prevent="pilotDetailDrone = null" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <div class="space-y-3 text-xs">
                <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 space-y-1.5">
                    <div class="flex items-center justify-between font-mono text-[11px] font-bold text-amber-600 dark:text-amber-300">
                        <span>1. FULL RTMP URL (Tempel di DJI Pilot / DJI Fly)</span>
                        <button type="button" @click.prevent="copyText(pilotDetailDrone.rtmp_ingest_url, 'Full RTMP URL disalin!')"
                                class="px-2 py-0.5 rounded bg-amber-500 text-slate-950 font-bold cursor-pointer">Salin</button>
                    </div>
                    <div class="font-mono text-xs text-slate-900 dark:text-white break-all select-all" x-text="pilotDetailDrone?.rtmp_ingest_url"></div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div class="rounded-lg border border-slate-300 dark:border-slate-700 p-2.5 space-y-1">
                        <div class="flex justify-between font-mono text-[10px] text-slate-500 dark:text-slate-400">
                            <span>SERVER URL (OBS)</span>
                            <button type="button" @click.prevent="copyText(pilotDetailDrone.rtmp_server_url, 'Server URL disalin!')" class="text-cyan-400 underline cursor-pointer">Salin</button>
                        </div>
                        <div class="font-mono text-[11px] break-all select-all" x-text="pilotDetailDrone?.rtmp_server_url"></div>
                    </div>
                    <div class="rounded-lg border border-slate-300 dark:border-slate-700 p-2.5 space-y-1">
                        <div class="flex justify-between font-mono text-[10px] text-slate-500 dark:text-slate-400">
                            <span>STREAM KEY</span>
                            <button type="button" @click.prevent="copyText(pilotDetailDrone.stream_key, 'Stream Key disalin!')" class="text-cyan-400 underline cursor-pointer">Salin</button>
                        </div>
                        <div class="font-mono text-[11px] break-all select-all" x-text="pilotDetailDrone?.stream_key"></div>
                    </div>
                </div>

                <div class="rounded-lg border border-slate-300 dark:border-slate-800 p-3 space-y-1 font-mono text-[11px]">
                    <div class="text-slate-500 dark:text-slate-400">HLS PLAYBACK (MediaMTX):</div>
                    <div class="text-cyan-600 dark:text-cyan-300 break-all select-all" x-text="pilotDetailDrone?.hls_playback_url"></div>
                    <div class="text-slate-500 dark:text-slate-400 pt-1">WEBRTC LOW-LATENCY:</div>
                    <div class="text-emerald-600 dark:text-emerald-300 break-all select-all" x-text="pilotDetailDrone?.webrtc_playback_url"></div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <button x-show="isAdmin" type="button" @click.prevent="regenerateKey(pilotDetailDrone)"
                            class="px-3 py-1.5 rounded-lg border border-rose-500/50 text-rose-600 dark:text-rose-300 hover:bg-rose-500/15 font-mono text-xs cursor-pointer">
                        Ganti Stream Key Baru
                    </button>
                    <button type="button" @click.prevent="pilotDetailDrone = null"
                            class="px-4 py-1.5 rounded-lg bg-slate-800 text-white font-mono text-xs cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL PANDUAN DJI PILOT & INSTALASI SERVER MEDIAMTX --}}
    <div x-show="guideModalOpen" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-2xl hud-card hud-bracket rounded-2xl border border-amber-500/40 p-6 space-y-4 max-h-[90vh] overflow-y-auto"
             @click.outside="guideModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Panduan Live Stream Drone (DJI Mavic 2 Enterprise &amp; Multi-Drone)</h3>
                <button type="button" @click.prevent="guideModalOpen = false" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <div class="space-y-3 text-xs text-slate-700 dark:text-slate-300 leading-relaxed">
                <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 space-y-1.5">
                    <div class="font-bold text-amber-700 dark:text-amber-300 font-mono">LANGKAH 1 — NYALAKAN MEDIAMTX DI SERVER PROXMOX (1X SAJA)</div>
                    <p>Jalankan perintah ini di terminal Proxmox (<code class="font-mono">100.11.3.55</code>) agar server siap menerima sinyal RTMP dari banyak drone sekaligus 24 jam:</p>
                    <pre class="p-2.5 rounded bg-black/80 text-emerald-300 font-mono text-[11px] overflow-x-auto select-all">sudo bash /var/www/web-monitoring/scripts/install-mediamtx-proxmox.sh</pre>
                </div>

                <div class="rounded-xl border border-slate-300 dark:border-slate-700 p-3.5 space-y-1.5">
                    <div class="font-bold text-cyan-700 dark:text-cyan-300 font-mono">LANGKAH 2 — SETTING DI DJI PILOT (MAVIC 2 ENTERPRISE)</div>
                    <ol class="list-decimal list-inside space-y-1">
                        <li>Hubungkan HP / Smart Controller pilot ke internet via <strong>Tailscale / VPN kantor</strong> (atau jaringan yang bisa mengakses <code class="font-mono" x-text="droneConfig.rtmp_host"></code>).</li>
                        <li>Buka <strong>DJI Pilot</strong> → masuk ke tampilan kamera → tekan ikon titik tiga <strong>(...)</strong> di pojok kanan atas.</li>
                        <li>Pilih menu <strong>Live Broadcast</strong> → pilih platform <strong>RTMP</strong>.</li>
                        <li>Klik <strong>Salin RTMP</strong> pada kartu unit drone di portal ini, lalu tempel ke kolom RTMP Address di DJI Pilot.</li>
                        <li>Pilih resolusi <strong>720p (2–3 Mbps)</strong> agar stabil di sinyal 4G/Starlink, lalu tekan <strong>Start Live</strong>.</li>
                    </ol>
                </div>

                <div class="rounded-xl border border-slate-300 dark:border-slate-700 p-3.5 space-y-1.5">
                    <div class="font-bold text-emerald-700 dark:text-emerald-300 font-mono">MODE CADANGAN (TANPA VPN / BEDA MEREK DRONE)</div>
                    <p>Untuk <strong>DJI Mavic 3 / Matrice (DJI Pilot 2 / DJI Fly)</strong>, <strong>Autel</strong>, atau <strong>OBS Studio</strong>, cukup tambah unit baru dan pakai Link RTMP uniknya. Jika di lokasi darurat tanpa VPN, pilih mode <strong>YOUTUBE_EMBED</strong> (YouTube Live Unlisted) atau <strong>HLS</strong> saat menambah unit drone.</p>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="button" @click.prevent="guideModalOpen = false"
                        class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-mono text-xs font-bold cursor-pointer">
                    Mengerti
                </button>
            </div>
        </div>
    </div>

    {{-- MODAL TAMBAH / EDIT UNIT DRONE (ADMIN) --}}
    <div x-show="formModalOpen" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <form @submit.prevent="saveDrone()"
              @click.outside="formModalOpen = false"
              class="w-full max-w-xl hud-card hud-bracket rounded-2xl border border-amber-500/40 p-5 space-y-4 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white"
                        x-text="editingDroneId ? 'Edit Unit Drone' : 'Tambah Unit Drone Baru'"></h3>
                    <p class="text-xs font-mono text-amber-500"
                       x-text="editingDroneId ? form.drone_code : ('Kode Otomatis: ' + nextCode)"></p>
                </div>
                <button type="button" @click.prevent="formModalOpen = false" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <div x-show="formError" x-cloak class="rounded-lg border border-rose-500/50 bg-rose-500/15 px-3 py-2 text-xs font-mono text-rose-300" x-text="formError"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="sm:col-span-2">
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Nama Unit Drone *</label>
                    <input type="text" x-model="form.name" required placeholder="Contoh: Mavic 2 Enterprise #2 (Bravo)"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Tipe / Model Drone</label>
                    <input type="text" x-model="form.drone_model" list="droneModelPresets" placeholder="DJI Mavic 2 Enterprise"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                    <datalist id="droneModelPresets">
                        <option value="DJI Mavic 2 Enterprise"></option>
                        <option value="DJI Mavic 2 Enterprise Advanced"></option>
                        <option value="DJI Mavic 3 Enterprise"></option>
                        <option value="DJI Mavic 3 Thermal"></option>
                        <option value="DJI Matrice 30T"></option>
                        <option value="DJI Matrice 350 RTK"></option>
                        <option value="Autel EVO II Enterprise"></option>
                        <option value="FPV / OBS HDMI Capture"></option>
                    </datalist>
                </div>

                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Nama Pilot / Regu</label>
                    <input type="text" x-model="form.pilot_name" placeholder="Contoh: Tim Udara 02"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Sektor / Giat Operasi</label>
                    <input type="text" x-model="form.sector_mission" placeholder="Contoh: Pengamanan Sekitar Monas & DPR/MPR"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Mode Jalur Live Stream *</label>
                    <select x-model="form.stream_mode"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                        <option value="RTMP_INGEST">RTMP Mandiri (Link RTMP Otomatis DJI)</option>
                        <option value="HLS">Custom HLS (.m3u8 Manual)</option>
                        <option value="WEBRTC">Custom WebRTC / WHEP Embed</option>
                        <option value="YOUTUBE_EMBED">YouTube Live Unlisted</option>
                    </select>
                </div>

                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Status Awal</label>
                    <select x-model="form.status"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                        <option value="Standby">Standby</option>
                        <option value="Live">Live (Mengudara)</option>
                        <option value="Offline">Offline</option>
                    </select>
                </div>

                <div class="sm:col-span-2" x-show="form.stream_mode !== 'RTMP_INGEST'">
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">URL Stream Manual *</label>
                    <input type="url" x-model="form.custom_stream_url"
                           :required="form.stream_mode !== 'RTMP_INGEST'"
                           placeholder="https://.../index.m3u8 atau https://www.youtube.com/live/..."
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-mono text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Latitude (Peta Operasi)</label>
                    <input type="number" step="0.0000001" x-model="form.latitude" placeholder="-6.1753924"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-mono text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>
                <div>
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Longitude (Peta Operasi)</label>
                    <input type="number" step="0.0000001" x-model="form.longitude" placeholder="106.8271528"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 font-mono text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none">
                </div>

                <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" x-model="form.use_proxy" class="rounded border-slate-600 text-amber-500 focus:ring-amber-500">
                        <span class="font-mono text-[11px] text-slate-600 dark:text-slate-300">Gunakan Proxy Laravel Anti-CORS (Disarankan untuk HLS/RTMP)</span>
                    </label>
                    <div class="flex items-center gap-1.5 font-mono text-[10px]">
                        <button type="button" @click.prevent="form.latitude = -6.1753924; form.longitude = 106.8271528" class="px-2 py-0.5 rounded border border-slate-700 text-slate-400 hover:text-amber-300 cursor-pointer">GPS Monas</button>
                        <button type="button" @click.prevent="form.latitude = -6.2096; form.longitude = 106.8001" class="px-2 py-0.5 rounded border border-slate-700 text-slate-400 hover:text-amber-300 cursor-pointer">GPS DPR</button>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" @click.prevent="formModalOpen = false"
                        class="px-4 py-2 rounded-lg border border-slate-700 text-slate-300 font-mono text-xs cursor-pointer">
                    Batal
                </button>
                <button type="submit" :disabled="saving"
                        class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-mono text-xs font-bold cursor-pointer disabled:opacity-60"
                        x-text="saving ? 'Menyimpan...' : (editingDroneId ? 'Simpan Perubahan' : 'Buat Unit & Link RTMP')"></button>
            </div>
        </form>
    </div>
</div>

<script>
async function connectWhepStream(webrtcBaseUrl, videoEl, onDisconnect) {
    if (!webrtcBaseUrl || typeof RTCPeerConnection === 'undefined' || !videoEl) {
        return { ok: false, reason: 'unsupported' };
    }

    const whepUrl = webrtcBaseUrl.replace(/\/+$/, '') + '/whep';
    const pc = new RTCPeerConnection({
        iceServers: [{ urls: 'stun:stun.l.google.com:19302' }],
    });
    const remoteStream = new MediaStream();
    let trackAttached = false;
    let disconnectTimer = null;

    pc.addTransceiver('video', { direction: 'recvonly' });
    pc.addTransceiver('audio', { direction: 'recvonly' });

    pc.ontrack = (event) => {
        if (event.track) {
            remoteStream.addTrack(event.track);
        }
        if (!trackAttached) {
            trackAttached = true;
            videoEl.srcObject = remoteStream;
            videoEl.play().catch(() => {});
        }
    };

    pc.onconnectionstatechange = () => {
        const state = pc.connectionState;
        if (state === 'connected') {
            clearTimeout(disconnectTimer);
        } else if (state === 'failed' || state === 'closed') {
            clearTimeout(disconnectTimer);
            if (typeof onDisconnect === 'function') {
                onDisconnect(trackAttached);
            }
        } else if (state === 'disconnected') {
            clearTimeout(disconnectTimer);
            disconnectTimer = setTimeout(() => {
                if (pc.connectionState === 'disconnected' || pc.connectionState === 'failed') {
                    if (typeof onDisconnect === 'function') {
                        onDisconnect(trackAttached);
                    }
                }
            }, 3500);
        }
    };

    try {
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);

        await new Promise((resolve) => {
            if (pc.iceGatheringState === 'complete') {
                resolve();
                return;
            }
            const timer = setTimeout(resolve, 350);
            pc.onicegatheringstatechange = () => {
                if (pc.iceGatheringState === 'complete') {
                    clearTimeout(timer);
                    resolve();
                }
            };
        });

        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 4000);
        const res = await fetch(whepUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/sdp' },
            body: pc.localDescription.sdp,
            signal: controller.signal,
        });
        clearTimeout(timeoutId);

        if (res.status === 404) {
            pc.close();
            return { ok: false, reason: 'not_live' };
        }
        if (!res.ok) {
            pc.close();
            return { ok: false, reason: 'http_error', status: res.status };
        }

        const answerSdp = await res.text();
        await pc.setRemoteDescription({ type: 'answer', sdp: answerSdp });
        return { ok: true, pc };
    } catch (e) {
        try { pc.close(); } catch (_) {}
        return { ok: false, reason: 'network_error' };
    }
}

function dronePlayerCard(drone) {
    return {
        drone,
        hls: null,
        pc: null,
        streamState: 'standby',
        preferWebRtc: true,

        useVideoElement() {
            return this.drone.stream_mode === 'RTMP_INGEST' || this.drone.stream_mode === 'HLS';
        },

        activeIframeUrl() {
            return this.drone.resolved_playback_url;
        },

        playbackUrl() {
            if (this.drone.use_proxy) {
                return this.drone.proxy_stream_url;
            }
            return this.drone.resolved_playback_url;
        },

        initPlayer() {
            if (!this.useVideoElement()) {
                this.streamState = 'live';
                return;
            }
            if (this.drone.stream_mode === 'RTMP_INGEST' && this.drone.status !== 'Live') {
                this.streamState = 'standby';
                return;
            }
            this.$nextTick(() => this.attachStream());
        },

        toggleLowLatency() {
            this.preferWebRtc = !this.preferWebRtc;
            this.destroyPlayer();
            if (this.drone.status === 'Live' || this.streamState === 'live') {
                this.$nextTick(() => this.attachStream());
            }
        },

        destroyPlayer() {
            if (this.pc) {
                try { this.pc.onconnectionstatechange = null; this.pc.close(); } catch (_) {}
                this.pc = null;
            }
            if (this.hls) {
                this.hls.destroy();
                this.hls = null;
            }
            const video = this.$refs.videoEl;
            if (video) {
                try {
                    video.pause();
                    video.srcObject = null;
                    video.removeAttribute('src');
                    video.load();
                } catch (_) {}
            }
        },

        reconnect() {
            this.destroyPlayer();
            if (!this.useVideoElement()) {
                return;
            }
            this.attachStream();
        },

        async attachStream() {
            const video = this.$refs.videoEl;
            if (!video) return;

            this.destroyPlayer();
            this.streamState = 'connecting';

            if (this.drone.stream_mode === 'RTMP_INGEST' && this.preferWebRtc && this.drone.webrtc_playback_url) {
                const result = await connectWhepStream(
                    this.drone.webrtc_playback_url,
                    video,
                    (hadVideo) => {
                        if (!hadVideo && this.drone.status === 'Live') {
                            this.preferWebRtc = false;
                            this.attachHls();
                        } else {
                            this.destroyPlayer();
                            this.streamState = 'standby';
                        }
                    }
                );

                if (result.ok) {
                    this.pc = result.pc;
                    this.streamState = 'live';
                    return;
                }

                if (result.reason === 'not_live') {
                    this.streamState = 'standby';
                    return;
                }
            }

            this.attachHls();
        },

        attachHls() {
            const video = this.$refs.videoEl;
            if (!video) return;

            this.destroyPlayer();
            this.streamState = 'connecting';
            const src = this.playbackUrl();

            if (window.Hls && window.Hls.isSupported()) {
                const hls = new window.Hls({
                    lowLatencyMode: true,
                    liveSyncDurationCount: 1,
                    maxBufferLength: 6,
                    manifestLoadingTimeOut: 6000,
                    manifestLoadingMaxRetry: 1,
                    levelLoadingMaxRetry: 1,
                });
                this.hls = hls;
                hls.loadSource(src);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                    this.streamState = 'live';
                    video.play().catch(() => {});
                });
                hls.on(window.Hls.Events.ERROR, (_, data) => {
                    if (data && data.fatal) {
                        this.destroyPlayer();
                        this.streamState = 'standby';
                    }
                });
            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                video.src = src;
                video.onloadedmetadata = () => {
                    this.streamState = 'live';
                    video.play().catch(() => {});
                };
                video.onerror = () => {
                    this.streamState = 'standby';
                };
            } else {
                this.streamState = 'standby';
            }
        },
    };
}

function dronePortal(config) {
    return {
        baseUrl: config.baseUrl,
        theme: config.initialTheme || 'dark',
        isAdmin: Boolean(config.isAdmin),
        nextCode: config.nextCode || 'DRN-001',
        droneConfig: config.droneConfig || {},
        liveClock: '',
        activeTab: 'wall',
        search: '',
        statusFilter: 'ALL',
        loading: true,
        drones: [],
        kpi: { total: 0, live: 0, standby: 0, offline: 0 },
        toast: { show: false, message: '', type: 'success', timer: null },
        guideModalOpen: false,
        formModalOpen: false,
        editingDroneId: null,
        saving: false,
        formError: '',
        pilotDetailDrone: null,
        focusDrone: null,
        focusHls: null,
        focusPc: null,
        focusMode: 'webrtc',
        syncingLive: false,
        recordingClip: false,
        clipCountdown: 15,
        mapInstance: null,
        mapTileLayer: null,
        mapMarkersLayer: null,
        mapLayer: 'dark',
        form: {
            drone_code: '',
            name: '',
            drone_model: 'DJI Mavic 2 Enterprise',
            pilot_name: '',
            sector_mission: '',
            stream_mode: 'RTMP_INGEST',
            custom_stream_url: '',
            use_proxy: true,
            latitude: -6.1753924,
            longitude: 106.8271528,
            status: 'Standby',
            notes: '',
        },

        init() {
            this.updateClock();
            setInterval(() => this.updateClock(), 1000);
            window.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.focusDrone) {
                    this.closeFocus();
                }
            });
            this.fetchDrones().then(() => {
                this.syncLiveStatuses();
            });
            setInterval(() => {
                if (!document.hidden) {
                    this.syncLiveStatuses();
                }
            }, 4000);
        },

        async syncLiveStatuses() {
            if (this.syncingLive) return;
            this.syncingLive = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/sync-live`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        search: this.search.trim(),
                        status: this.statusFilter,
                    }),
                });
                if (!res.ok) return;
                const json = await res.json();
                if (json.kpi) {
                    this.kpi = json.kpi;
                }

                const freshList = json.data || [];
                const newlyLiveIds = new Set(json.newly_live_ids || []);
                const newlyStandbyIds = new Set(json.newly_standby_ids || []);
                const freshById = new Map(freshList.map((d) => [d.id, d]));

                const currentIds = this.drones.map((d) => d.id).join(',');
                const freshIds = freshList.map((d) => d.id).join(',');

                if (currentIds !== freshIds) {
                    this.drones = freshList;
                } else {
                    this.drones.forEach((existing) => {
                        const updated = freshById.get(existing.id);
                        if (!updated) return;
                        existing.status = updated.status;
                        existing.last_live_at = updated.last_live_at;
                    });
                }

                freshList.forEach((d) => {
                    if (d.status === 'Live') {
                        window.dispatchEvent(new CustomEvent('drone-signal-live', { detail: { id: d.id } }));
                        if (newlyLiveIds.has(d.id)) {
                            this.showToast(`Sinyal LIVE aktif: ${d.drone_code} (${d.name})`);
                        }
                    } else if (newlyStandbyIds.has(d.id)) {
                        window.dispatchEvent(new CustomEvent('drone-signal-standby', { detail: { id: d.id } }));
                    }
                });

                if (json.changed && this.activeTab === 'map') {
                    this.$nextTick(() => this.renderMapMarkers());
                }
            } catch (_) {
                // Silent retry on next interval
            } finally {
                this.syncingLive = false;
            }
        },

        updateClock() {
            const now = new Date();
            this.liveClock = now.toLocaleTimeString('id-ID', { hour12: false }) + ' WIB · ' + now.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        showToast(message, type = 'success') {
            clearTimeout(this.toast.timer);
            this.toast = { show: true, message, type, timer: null };
            this.toast.timer = setTimeout(() => { this.toast.show = false; }, 3400);
        },

        toggleTheme() {
            const next = this.theme === 'dark' ? 'light' : 'dark';
            this.theme = next;
            localStorage.setItem('cctv_theme', next);
            document.documentElement.classList.toggle('dark', next === 'dark');
            fetch(`${this.baseUrl}/preferences`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken(), 'Accept': 'application/json' },
                body: JSON.stringify({ active_theme: next }),
            }).catch(() => {});
        },

        async fetchDrones() {
            this.loading = true;
            try {
                const params = new URLSearchParams();
                if (this.search.trim()) params.set('search', this.search.trim());
                if (this.statusFilter !== 'ALL') params.set('status', this.statusFilter);
                const res = await fetch(`${this.baseUrl}/api/drones?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                this.drones = json.data || [];
                this.kpi = json.kpi || this.kpi;
                if (json.next_code) this.nextCode = json.next_code;
                if (this.activeTab === 'map') {
                    this.$nextTick(() => this.renderMapMarkers());
                }
            } catch (e) {
                this.showToast('Gagal memuat daftar unit drone.', 'error');
            } finally {
                this.loading = false;
            }
        },

        switchTab(tab) {
            this.activeTab = tab;
            if (tab === 'map') {
                this.$nextTick(() => this.initMap());
            }
        },

        openCreateModal() {
            this.editingDroneId = null;
            this.formError = '';
            this.form = {
                drone_code: this.nextCode,
                name: '',
                drone_model: 'DJI Mavic 2 Enterprise',
                pilot_name: '',
                sector_mission: '',
                stream_mode: 'RTMP_INGEST',
                custom_stream_url: '',
                use_proxy: true,
                latitude: -6.1753924,
                longitude: 106.8271528,
                status: 'Standby',
                notes: '',
            };
            this.formModalOpen = true;
        },

        openEditModal(drone) {
            this.editingDroneId = drone.id;
            this.formError = '';
            this.form = {
                drone_code: drone.drone_code,
                name: drone.name || '',
                drone_model: drone.drone_model || 'DJI Mavic 2 Enterprise',
                pilot_name: drone.pilot_name || '',
                sector_mission: drone.sector_mission || '',
                stream_mode: drone.stream_mode || 'RTMP_INGEST',
                custom_stream_url: drone.custom_stream_url || '',
                use_proxy: Boolean(drone.use_proxy),
                latitude: drone.latitude ?? '',
                longitude: drone.longitude ?? '',
                status: drone.status || 'Standby',
                notes: drone.notes || '',
            };
            this.formModalOpen = true;
        },

        async saveDrone() {
            this.saving = true;
            this.formError = '';
            const payload = {
                ...this.form,
                latitude: this.form.latitude === '' ? null : Number(this.form.latitude),
                longitude: this.form.longitude === '' ? null : Number(this.form.longitude),
            };
            const url = this.editingDroneId
                ? `${this.baseUrl}/api/drones/${this.editingDroneId}`
                : `${this.baseUrl}/api/drones`;
            const method = this.editingDroneId ? 'PUT' : 'POST';

            try {
                const res = await fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(payload),
                });
                const json = await res.json();
                if (!res.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'Gagal menyimpan unit drone.');
                    this.formError = firstErr;
                    return;
                }
                this.formModalOpen = false;
                this.showToast(json.message || 'Unit drone tersimpan.');
                await this.fetchDrones();
                if (!this.editingDroneId && json.drone && json.drone.stream_mode === 'RTMP_INGEST') {
                    this.pilotDetailDrone = json.drone;
                }
            } catch (e) {
                this.formError = 'Terjadi gangguan koneksi ke server.';
            } finally {
                this.saving = false;
            }
        },

        async cycleStatus(drone) {
            const nextStatus = drone.status === 'Live' ? 'Standby' : 'Live';
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${drone.id}/status`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({ status: nextStatus }),
                });
                const json = await res.json();
                if (res.ok) {
                    this.showToast(json.message);
                    await this.fetchDrones();
                }
            } catch (e) {
                this.showToast('Gagal mengubah status drone.', 'error');
            }
        },

        async regenerateKey(drone) {
            if (!confirm(`Buat Stream Key RTMP baru untuk ${drone.drone_code}? Link RTMP lama tidak akan bisa dipakai lagi.`)) return;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${drone.id}/regenerate-key`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                const json = await res.json();
                if (res.ok && json.drone) {
                    this.pilotDetailDrone = json.drone;
                    this.showToast(json.message);
                    await this.fetchDrones();
                }
            } catch (e) {
                this.showToast('Gagal mengganti stream key.', 'error');
            }
        },

        async deleteDrone(drone) {
            if (!confirm(`Hapus unit ${drone.drone_code} (${drone.name}) dari Portal Drone?`)) return;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${drone.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                const json = await res.json();
                if (res.ok) {
                    this.showToast(json.message);
                    await this.fetchDrones();
                }
            } catch (e) {
                this.showToast('Gagal menghapus unit drone.', 'error');
            }
        },

        async probeDrone(drone) {
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${drone.id}/probe`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                const json = await res.json();
                this.showToast(json.message, json.reachable ? 'success' : 'error');
                if (json.reachable) {
                    await this.fetchDrones();
                }
            } catch (e) {
                this.showToast('Gagal memeriksa sinyal drone.', 'error');
            }
        },

        openPilotDetail(drone) {
            this.pilotDetailDrone = drone;
        },

        openFocus(drone) {
            this.focusDrone = drone;
            if (drone.stream_mode === 'RTMP_INGEST' || drone.stream_mode === 'HLS') {
                this.$nextTick(async () => {
                    const video = this.$refs.focusVideoEl;
                    if (!video) return;
                    this.cleanupFocusPlayers();

                    if (drone.stream_mode === 'RTMP_INGEST' && drone.webrtc_playback_url) {
                        this.focusMode = 'webrtc';
                        const res = await connectWhepStream(drone.webrtc_playback_url, video, (hadVideo) => {
                            if (!hadVideo && this.focusDrone && this.focusDrone.id === drone.id) {
                                this.attachFocusHls(drone, video);
                            }
                        });
                        if (res.ok && this.focusDrone && this.focusDrone.id === drone.id) {
                            this.focusPc = res.pc;
                            return;
                        }
                        if (res.pc) {
                            try { res.pc.close(); } catch (_) {}
                        }
                    }

                    if (this.focusDrone && this.focusDrone.id === drone.id) {
                        this.attachFocusHls(drone, video);
                    }
                });
            }
        },

        attachFocusHls(drone, video) {
            this.cleanupFocusPlayers();
            this.focusMode = 'hls';
            const src = drone.use_proxy ? drone.proxy_stream_url : drone.resolved_playback_url;
            if (window.Hls && window.Hls.isSupported()) {
                const hls = new window.Hls({ lowLatencyMode: true, liveSyncDurationCount: 1 });
                this.focusHls = hls;
                hls.loadSource(src);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.MANIFEST_PARSED, () => video.play().catch(() => {}));
            } else {
                video.src = src;
                video.play().catch(() => {});
            }
        },

        cleanupFocusPlayers() {
            if (this.focusPc) {
                try { this.focusPc.onconnectionstatechange = null; this.focusPc.close(); } catch (_) {}
                this.focusPc = null;
            }
            if (this.focusHls) {
                this.focusHls.destroy();
                this.focusHls = null;
            }
            const video = this.$refs.focusVideoEl;
            if (video) {
                try {
                    video.pause();
                    video.srcObject = null;
                    video.removeAttribute('src');
                } catch (_) {}
            }
        },

        closeFocus() {
            this.cleanupFocusPlayers();
            this.focusDrone = null;
        },

        recordFocusClip() {
            const video = this.$refs.focusVideoEl;
            if (!video || video.readyState < 2 || this.recordingClip) {
                this.showToast('Video live belum aktif untuk direkam.', 'error');
                return;
            }
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth || 1280;
            canvas.height = video.videoHeight || 720;
            const ctx = canvas.getContext('2d');
            const stream = canvas.captureStream(25);
            const recorder = new MediaRecorder(stream, { mimeType: MediaRecorder.isTypeSupported('video/webm;codecs=vp9') ? 'video/webm;codecs=vp9' : 'video/webm' });
            const chunks = [];
            recorder.ondataavailable = (e) => { if (e.data.size > 0) chunks.push(e.data); };
            recorder.onstop = () => {
                const blob = new Blob(chunks, { type: 'video/webm' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `${this.focusDrone?.drone_code || 'DRONE'}_${Date.now()}.webm`;
                a.click();
                this.recordingClip = false;
                this.showToast('Klip video drone 15 detik berhasil diunduh.');
            };

            this.recordingClip = true;
            this.clipCountdown = 15;
            recorder.start();
            const drawLoop = setInterval(() => {
                if (video.readyState >= 2) ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            }, 40);
            const countLoop = setInterval(() => {
                this.clipCountdown--;
                if (this.clipCountdown <= 0) {
                    clearInterval(drawLoop);
                    clearInterval(countLoop);
                    recorder.stop();
                }
            }, 1000);
        },

        copyText(text, msg) {
            if (!text) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => this.showToast(msg)).catch(() => this.fallbackCopy(text, msg));
            } else {
                this.fallbackCopy(text, msg);
            }
        },

        fallbackCopy(text, msg) {
            const el = document.createElement('textarea');
            el.value = text;
            document.body.appendChild(el);
            el.select();
            document.execCommand('copy');
            document.body.removeChild(el);
            this.showToast(msg);
        },

        initMap() {
            if (!window.L) return;
            if (!this.mapInstance) {
                this.mapInstance = window.L.map('drone-tactical-map').setView([-6.1754, 106.8272], 13);
                this.mapMarkersLayer = window.L.layerGroup().addTo(this.mapInstance);
                this.setMapLayer(this.mapLayer);
            }
            setTimeout(() => {
                this.mapInstance.invalidateSize();
                this.renderMapMarkers();
            }, 120);
        },

        setMapLayer(style) {
            this.mapLayer = style;
            if (!this.mapInstance || !window.L) return;
            if (this.mapTileLayer) this.mapInstance.removeLayer(this.mapTileLayer);
            const urls = {
                google: 'https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}',
                satellite: 'https://mt1.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
                dark: 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
            };
            this.mapTileLayer = window.L.tileLayer(urls[style] || urls.dark, { maxZoom: 20 }).addTo(this.mapInstance);
        },

        renderMapMarkers() {
            if (!this.mapInstance || !this.mapMarkersLayer || !window.L) return;
            this.mapMarkersLayer.clearLayers();
            const bounds = [];

            this.drones.forEach((d) => {
                if (d.latitude == null || d.longitude == null) return;
                const isLive = d.status === 'Live';
                const icon = window.L.divIcon({
                    className: 'drone-map-pin',
                    html: `<div style="width:32px;height:32px;border-radius:999px;background:${isLive ? '#10B981' : '#F59E0B'};border:2px solid #09090B;display:grid;place-items:center;box-shadow:0 0 16px ${isLive ? 'rgba(16,185,129,0.7)' : 'rgba(245,158,11,0.6)'};">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#09090B" stroke-width="2.4"><path d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    </div>`,
                    iconSize: [32, 32],
                    iconAnchor: [16, 16],
                });

                const marker = window.L.marker([d.latitude, d.longitude], { icon }).addTo(this.mapMarkersLayer);
                marker.bindPopup(`
                    <div style="min-width:200px;font-family:monospace">
                        <div style="font-weight:700;color:#FDBA74">${d.drone_code} · ${d.status}</div>
                        <div style="font-weight:700;margin-top:2px">${d.name}</div>
                        <div style="font-size:11px;opacity:.8">${d.drone_model}</div>
                        <div style="font-size:11px;margin-top:4px">${d.sector_mission || '-'}</div>
                    </div>
                `);
                bounds.push([d.latitude, d.longitude]);
            });

            if (bounds.length > 0) {
                this.mapInstance.fitBounds(bounds, { padding: [48, 48], maxZoom: 15 });
            }
        },
    };
}
</script>
@endsection
