@extends('layouts.app', ['initialTheme' => $preference->active_theme])

@section('title', 'Live Drone Command Portal // Tactical HUD')

@section('content')
<script defer src="{{ asset('js/drone-ai-vision.js') }}?v=4"></script>
<div x-data="dronePortal({
        baseUrl: '{{ url('/') }}',
        initialTheme: '{{ $preference->active_theme }}',
        isAdmin: @js($isAdmin ?? false),
        nextCode: '{{ $nextCode }}',
        droneConfig: @js($droneConfig),
     })"
     x-init="init()"
     @drone-open-focus.window="openFocusById($event.detail?.id)"
     @drone-open-video-menu.window="openFocusVideoMenuById($event.detail?.id)"
     @drone-clip-recorded.window="onClipRecorded($event.detail)"
     @drone-toast.window="showToast($event.detail?.message || '', $event.detail?.type || 'success')"
     @fullscreenchange.window="if (!document.fullscreenElement && tvWallMode) tvWallMode = false"
     class="min-h-screen flex flex-col"
     :class="tvWallMode ? 'h-screen overflow-hidden bg-[#05080F]' : 'min-h-screen'">

    {{-- TV WALL COMMAND CENTER FLOATING BAR (ONLY IN TV WALL MODE) --}}
    <div x-show="tvWallMode" x-cloak
         class="shrink-0 mx-3 mt-2 rounded-xl hud-glass border border-emerald-400/45 px-4 py-2 flex flex-wrap items-center justify-between gap-3 z-40 shadow-[0_0_24px_rgba(16,185,129,0.2)]">
        <div class="flex items-center gap-3 font-mono text-xs">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/50 text-emerald-300 font-bold tracking-wider">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                DRONE TV WALL
            </span>
            <span class="text-amber-300 font-bold" x-text="(kpi.live || 0) + ' ON AIR · ' + (kpi.total || 0) + ' UNIT'"></span>
            <button type="button" @click.prevent="tvWallLiveOnly = !tvWallLiveOnly"
                    class="px-2.5 py-0.5 rounded border text-[11px] font-bold transition-colors cursor-pointer"
                    :class="tvWallLiveOnly ? 'border-emerald-400 bg-emerald-500/20 text-emerald-200' : 'border-slate-700 text-slate-300 hover:border-amber-400'"
                    x-text="tvWallLiveOnly ? 'Filter: Hanya ON AIR' : 'Filter: Semua Unit'"></button>
        </div>
        <div class="flex items-center gap-3 font-mono">
            <span class="text-sm font-extrabold text-white tracking-wider" x-text="liveClock"></span>
            <button type="button" @click.prevent="exitTvWall()"
                    class="px-3 py-1 rounded-lg bg-rose-500/20 hover:bg-rose-500/35 border border-rose-500/50 text-rose-200 text-xs font-semibold cursor-pointer">
                Keluar (Esc)
            </button>
        </div>
    </div>

    {{-- TOP TACTICAL HEADER (PORTAL DRONE TERPISAH) --}}
    <header x-show="!tvWallMode" class="sticky top-0 z-30 hud-glass border-b border-slate-300/80 dark:border-amber-500/30">
        <div class="w-full px-3 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-2 sm:gap-3">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-lg bg-amber-500/15 border border-amber-500/50 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4 sm:w-5 sm:h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <h1 class="font-bold text-sm sm:text-base tracking-tight text-slate-900 dark:text-white truncate">Live Drone Portal</h1>
                        <span class="hidden sm:inline-flex items-center gap-1 font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/40 shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            AERIAL OPS
                        </span>
                    </div>
                    <p class="font-mono text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 truncate" x-text="liveClock"></p>
                </div>

                {{-- 2-Portal Switcher (Desktop/Tablet): Live CCTV & Live Drone --}}
                <nav aria-label="Pilih Portal Monitoring"
                     class="hidden md:inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100/90 dark:bg-slate-900/90 p-0.5 ml-2 shrink-0">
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

            {{-- Desktop Actions --}}
            <div class="hidden md:flex items-center gap-2 shrink-0">
                <a href="{{ route('drone.simulator') }}"
                   title="Simulator Latihan Drone Mavic 2 Enterprise & FPV 3D (Mendukung Remote USB / Gamepad & Keyboard)"
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-cyan-500/60 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 font-mono text-xs font-bold transition-all">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="hidden lg:inline">Simulator FPV</span>
                </a>

                <button type="button"
                        @click.prevent="enterTvWall()"
                        title="Mode TV Wall Layar Penuh Ruang Komando"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-emerald-500/50 bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 font-mono text-xs font-bold transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h12a2 2 0 012 2v8a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm4 14h8m-4-4v4" />
                    </svg>
                    <span class="hidden lg:inline">TV Wall</span>
                </button>

                <button type="button"
                        @click.prevent="guideModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg border border-amber-500/50 bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 font-mono text-xs font-semibold transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="hidden xl:inline">Panduan DJI Pilot</span>
                    <span class="xl:hidden">Panduan</span>
                </button>

                <button x-show="isAdmin" type="button"
                        @click.prevent="openCreateModal()"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 font-semibold text-xs transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span class="hidden lg:inline">Tambah Unit Drone</span>
                    <span class="lg:hidden">Tambah</span>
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

            {{-- Mobile Compact Actions --}}
            <div class="flex md:hidden items-center gap-1.5 shrink-0">
                <button x-show="isAdmin" type="button"
                        @click.prevent="openCreateModal()"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-amber-600 dark:bg-amber-500 text-white dark:text-slate-950 font-semibold text-xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah</span>
                </button>
                <button type="button"
                        @click.prevent="mobileMenuOpen = !mobileMenuOpen"
                        aria-label="Menu Portal Drone"
                        class="p-2 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 cursor-pointer">
                    <svg x-show="!mobileMenuOpen" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg x-show="mobileMenuOpen" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobile Quick Portal Switcher Bar --}}
        <div class="md:hidden px-3 pb-2.5 flex items-center gap-1.5">
            <nav aria-label="Pilih Portal Mobile"
                 class="grid grid-cols-2 flex-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100/90 dark:bg-slate-900/90 p-0.5 text-[11px] font-mono font-semibold">
                <a href="{{ route('cctv') }}"
                   class="flex items-center justify-center gap-1.5 py-1.5 rounded-md text-slate-700 dark:text-slate-300">
                    <svg class="w-3.5 h-3.5 text-cyan-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                    </svg>
                    <span>Live CCTV</span>
                </a>
                <a href="{{ route('drone.index') }}"
                   class="flex items-center justify-center gap-1.5 py-1.5 rounded-md bg-amber-600 dark:bg-amber-500 text-white dark:text-slate-950 shadow-sm">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-300 dark:bg-slate-950 animate-pulse"></span>
                    <span>Live Drone</span>
                </a>
            </nav>
            <a href="{{ route('drone.simulator') }}"
               class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-cyan-500/60 bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 font-mono text-[11px] font-bold">
                <span>FPV ↗</span>
            </a>
        </div>

        {{-- Mobile Overflow Drawer --}}
        <div x-show="mobileMenuOpen" x-cloak @click.outside="mobileMenuOpen = false"
             class="md:hidden border-t border-slate-200 dark:border-slate-800 px-3 py-3 space-y-2 hud-glass">
            <div class="grid grid-cols-2 gap-2 font-mono text-xs">
                <a href="{{ route('drone.simulator') }}"
                   class="px-3 py-2 rounded-lg border border-cyan-500/50 bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-center font-bold">
                    Simulator FPV
                </a>
                <button type="button" @click.prevent="enterTvWall(); mobileMenuOpen = false"
                        class="px-3 py-2 rounded-lg border border-emerald-500/50 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold cursor-pointer">
                    Mode TV Wall
                </button>
                <button type="button" @click.prevent="guideModalOpen = true; mobileMenuOpen = false"
                        class="col-span-2 px-3 py-2 rounded-lg border border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300 font-semibold cursor-pointer">
                    Panduan DJI Pilot / RTMP
                </button>
            </div>
            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 dark:border-slate-800/80">
                <button type="button" @click.prevent="toggleTheme()"
                        class="px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-700 dark:text-slate-200 cursor-pointer">
                    Tema: <span x-text="theme === 'dark' ? 'DARK' : 'LIGHT'"></span>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            class="px-3 py-2 rounded-lg border border-rose-500/40 text-rose-600 dark:text-rose-400 text-xs font-mono cursor-pointer">
                        Keluar / Logout
                    </button>
                </form>
            </div>
        </div>
    </header>

    {{-- MAIN WORKSPACE --}}
    <main class="flex-1 w-full mx-auto space-y-3 sm:space-y-4"
          :class="tvWallMode ? 'p-2.5 sm:p-3 overflow-y-auto' : 'max-w-[1600px] px-3 sm:px-6 py-3.5 sm:py-5'">

        {{-- KPI & RTMP GATEWAY BAR --}}
        <section x-show="!tvWallMode" class="grid grid-cols-2 lg:grid-cols-5 gap-2 sm:gap-3">
            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-2.5 sm:p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">Total Unit Drone</div>
                <div class="text-xl sm:text-2xl font-bold font-mono text-slate-900 dark:text-white mt-0.5" x-text="kpi.total"></div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-emerald-500/30 p-2.5 sm:p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-emerald-600 dark:text-emerald-400 truncate">Mengudara (Live)</div>
                <div class="text-xl sm:text-2xl font-bold font-mono text-emerald-600 dark:text-emerald-400 mt-0.5 flex items-center gap-2">
                    <span x-text="kpi.live"></span>
                    <span x-show="kpi.live > 0" class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                </div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-amber-500/30 p-2.5 sm:p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-amber-600 dark:text-amber-400 truncate">Standby Siaga</div>
                <div class="text-xl sm:text-2xl font-bold font-mono text-amber-600 dark:text-amber-300 mt-0.5" x-text="kpi.standby"></div>
            </div>
            <div class="hud-card hud-bracket rounded-xl border border-rose-500/30 p-2.5 sm:p-3.5">
                <div class="text-[10px] font-mono uppercase tracking-wider text-rose-600 dark:text-rose-400 truncate">Offline</div>
                <div class="text-xl sm:text-2xl font-bold font-mono text-rose-600 dark:text-rose-400 mt-0.5" x-text="kpi.offline"></div>
            </div>
            <div class="col-span-2 lg:col-span-1 hud-card hud-bracket rounded-xl border border-cyan-500/30 p-2.5 sm:p-3.5 flex flex-col justify-between">
                <div class="text-[10px] font-mono uppercase tracking-wider text-cyan-700 dark:text-cyan-300">Server Ingest RTMP</div>
                <div class="font-mono text-[11px] sm:text-xs font-bold text-slate-900 dark:text-white truncate mt-1"
                     x-text="'rtmp://' + droneConfig.rtmp_host + ':' + droneConfig.rtmp_port + '/' + droneConfig.rtmp_app"></div>
            </div>
        </section>

        {{-- FILTER, MODE SWITCHER & SEARCH BAR --}}
        <section x-show="!tvWallMode" class="hud-glass rounded-xl border border-slate-200 dark:border-slate-800 p-2.5 sm:p-3 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 sm:gap-3">
            <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 min-w-0">
                <div class="w-full sm:w-auto flex items-center overflow-x-auto no-scrollbar whitespace-nowrap rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 p-0.5 text-[11px] sm:text-xs font-mono">
                    <button type="button" @click.prevent="switchTab('wall')"
                            class="shrink-0 px-2.5 sm:px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'wall' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Live Drone Wall
                    </button>
                    <button type="button" @click.prevent="switchTab('map')"
                            class="shrink-0 px-2.5 sm:px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'map' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Peta Operasi
                    </button>
                    <button type="button" @click.prevent="switchTab('logs')"
                            class="shrink-0 px-2.5 sm:px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'logs' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Log &amp; Temuan
                    </button>
                    <button type="button" @click.prevent="switchTab('reports')"
                            class="shrink-0 px-2.5 sm:px-3 py-1.5 rounded-md font-semibold transition-colors cursor-pointer"
                            :class="activeTab === 'reports' ? 'bg-amber-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:text-amber-400'">
                        Laporan Situasi
                    </button>
                    <a href="{{ route('drone.simulator') }}"
                       class="shrink-0 px-2.5 sm:px-3 py-1.5 rounded-md font-semibold transition-colors text-cyan-600 dark:text-cyan-300 hover:bg-cyan-500/15 inline-flex items-center gap-1">
                        <span>Simulator FPV ↗</span>
                    </a>
                </div>

                <div class="grid grid-cols-4 sm:inline-flex items-center gap-1 text-[11px] sm:text-xs font-mono">
                    <template x-for="st in ['ALL', 'Live', 'Standby', 'Offline']" :key="st">
                        <button type="button" @click.prevent="statusFilter = st; fetchDrones()"
                                class="px-2 sm:px-2.5 py-1.5 rounded-lg border text-center transition-colors cursor-pointer"
                                :class="statusFilter === st
                                    ? 'border-amber-500 bg-amber-500/15 text-amber-700 dark:text-amber-300 font-bold'
                                    : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-amber-500/50'"
                                x-text="st === 'ALL' ? 'Semua' : st"></button>
                    </template>
                </div>
            </div>

            <div class="flex items-center gap-2 w-full lg:w-auto lg:justify-end">
                <input type="search"
                       x-model="search"
                       @input.debounce.300ms="fetchDrones()"
                       placeholder="Cari unit, model, pilot, misi..."
                       class="flex-1 min-w-0 lg:w-64 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950/80 px-3 py-1.5 text-xs font-mono text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none">

                <button type="button" x-show="recordedClips.length > 0" x-cloak
                        @click.prevent="clipGalleryOpen = true; previewClip = previewClip || recordedClips[0] || null"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-rose-500/60 bg-rose-500/15 hover:bg-rose-500/25 text-xs font-mono font-bold text-rose-700 dark:text-rose-200 cursor-pointer">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    <span x-text="'Hasil Video (' + recordedClips.length + ')'"></span>
                </button>

                <button type="button" @click.prevent="fetchDrones()"
                        class="shrink-0 px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-700 dark:text-slate-200 hover:border-amber-500 cursor-pointer">
                    Refresh
                </button>
            </div>
        </section>

        {{-- TOAST NOTIFICATION --}}
        <div x-show="toast.show" x-cloak x-transition
             class="fixed bottom-3 left-3 right-3 sm:bottom-5 sm:left-auto sm:right-5 z-50 sm:max-w-md rounded-xl border px-3.5 py-2.5 sm:px-4 sm:py-3 shadow-2xl font-mono text-xs flex items-center gap-2.5"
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

            <div x-show="tvWallMode && tvWallLiveOnly && displayedDrones().length === 0" x-cloak
                 class="rounded-2xl border border-amber-500/35 bg-black/70 p-10 text-center space-y-3">
                <div class="font-mono text-sm font-bold text-amber-300">BELUM ADA DRONE YANG SEDANG ON AIR</div>
                <p class="text-xs font-mono text-slate-400">Menunggu sinyal live dari pilot di medan penugasan — layar ini akan otomatis menampilkan video begitu pilot memulai siaran.</p>
                <button type="button" @click.prevent="tvWallLiveOnly = false"
                        class="px-3 py-1.5 rounded-lg border border-amber-500/50 text-amber-300 font-mono text-xs cursor-pointer">
                    Tampilkan Semua Unit
                </button>
            </div>

            <div class="grid gap-4"
                 :class="tvWallMode
                     ? (displayedDrones().length <= 1 ? 'grid-cols-1' : (displayedDrones().length <= 4 ? 'grid-cols-1 lg:grid-cols-2' : 'grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3'))
                     : 'grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3'">
                <template x-for="drone in displayedDrones()" :key="drone.id">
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
                            {{-- HLS / WebRTC Video Element --}}
                            <video x-show="useVideoElement()"
                                   x-ref="videoEl"
                                   crossorigin="anonymous"
                                   autoplay muted playsinline controls
                                   class="w-full h-full object-cover bg-black"></video>

                            {{-- AI Bounding Box / Target Lock / Thermal Hotspot Overlay Canvas --}}
                            <canvas x-show="useVideoElement() && aiEnabled && streamState === 'live'" x-cloak
                                    x-ref="aiCanvasEl"
                                    class="absolute inset-0 w-full h-full pointer-events-none z-[5]"></canvas>

                            {{-- Click-to-Lock Target Capture Layer (leaves bottom 48px free for native video controls) --}}
                            <div x-show="useVideoElement() && aiEnabled && streamState === 'live'" x-cloak
                                 @click.stop="lockCardAtClick($event)"
                                 @contextmenu.prevent.stop="unlockCardTarget()"
                                 title="Klik objek untuk Kunci Target · Klik kanan untuk lepas"
                                 class="absolute inset-x-0 top-0 bottom-12 z-[6] cursor-crosshair"></div>

                            {{-- WebRTC / YouTube Embed Iframe --}}
                            <template x-if="!useVideoElement()">
                                <iframe :src="activeIframeUrl()"
                                        class="w-full h-full border-0 bg-black"
                                        allow="autoplay; fullscreen; picture-in-picture; encrypted-media"
                                        allowfullscreen></iframe>
                            </template>

                            {{-- Standby / Waiting RTMP Signal Overlay --}}
                            <div x-show="useVideoElement() && streamState !== 'live'"
                                 class="absolute inset-0 flex flex-col items-center justify-center p-2.5 sm:p-4 text-center bg-slate-950/90 tv-static">
                                <div class="rounded-xl bg-black/80 border border-amber-500/35 px-3 py-2 sm:px-4 sm:py-3 max-w-sm space-y-1.5 sm:space-y-2 backdrop-blur-md">
                                    <div class="inline-flex items-center gap-1.5 font-mono text-[9px] sm:text-[10px] font-bold tracking-wider"
                                         :class="streamState === 'connecting' ? 'text-cyan-300' : 'text-amber-300'">
                                        <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full shrink-0"
                                              :class="streamState === 'connecting' ? 'bg-cyan-400 animate-ping' : 'bg-amber-400'"></span>
                                        <span x-text="streamState === 'connecting' ? 'MENGHUBUNGKAN STREAM DRONE...' : 'STANDBY // MENUNGGU SINYAL'"></span>
                                    </div>
                                    <p class="hidden sm:block text-[11px] text-slate-300" x-show="drone.stream_mode === 'RTMP_INGEST'">
                                        Tempel link RTMP di aplikasi <strong>DJI Pilot / DJI Fly</strong> lalu tekan <strong>Start Live</strong>, kemudian klik <strong>Reconnect</strong>.
                                    </p>
                                    <p class="text-[10px] sm:text-[11px] text-slate-300" x-show="drone.stream_mode === 'HLS'">
                                        Menunggu stream HLS aktif dari URL tujuan.
                                    </p>
                                    <div class="flex items-center justify-center gap-2 pt-0.5 sm:pt-1">
                                        <button type="button" @click.prevent="reconnect()"
                                                class="px-2.5 sm:px-3 py-1 rounded-md bg-amber-500 hover:bg-amber-400 text-slate-950 font-mono text-[10px] sm:text-[11px] font-bold cursor-pointer">
                                            Reconnect
                                        </button>
                                        <button type="button" @click.prevent="probeDrone(drone)"
                                                class="px-2.5 sm:px-3 py-1 rounded-md border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-200 font-mono text-[10px] sm:text-[11px] cursor-pointer">
                                            Cek Sinyal
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Top-Left Live Telemetry HUD Overlay --}}
                            <div x-show="useVideoElement() && streamState === 'live'" x-cloak
                                 class="absolute top-1.5 left-1.5 sm:top-2 sm:left-2 z-10 flex flex-wrap items-center gap-1 font-mono text-[9px] sm:text-[10px] pointer-events-none">
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-black/75 border border-rose-500/50 text-rose-200 font-bold backdrop-blur">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                    <span x-text="'LIVE ' + liveDuration"></span>
                                </span>
                                <span x-show="cardRecording" x-cloak
                                      class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-600/95 border border-rose-300 text-white font-bold shadow">
                                    <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                    <span x-text="cardRecCountdown > 0 ? ('REC ' + cardRecCountdown + 'd · ' + cardRecSize) : ('REC ' + cardRecElapsed + ' · ' + cardRecSize)"></span>
                                </span>
                                <span x-show="telemetry.resolution"
                                      class="hidden sm:inline px-1.5 py-0.5 rounded bg-black/75 border border-white/15 text-slate-200 backdrop-blur"
                                      x-text="telemetry.resolution"></span>
                                <span x-show="telemetry.fps > 0"
                                      class="hidden sm:inline px-1.5 py-0.5 rounded bg-black/75 border border-white/15 text-cyan-300 backdrop-blur"
                                      x-text="telemetry.fps + ' FPS'"></span>
                                <span x-show="telemetry.rttMs !== null"
                                      class="px-1.5 py-0.5 rounded bg-black/75 border border-white/15 backdrop-blur"
                                      :class="telemetry.rttMs < 120 ? 'text-emerald-300' : (telemetry.rttMs < 260 ? 'text-amber-300' : 'text-rose-300')"
                                      x-text="telemetry.rttMs + 'ms'"></span>
                            </div>

                            {{-- Top-Right Playback Controls Overlay --}}
                            <div class="absolute top-1.5 right-1.5 sm:top-2 sm:right-2 flex items-center gap-1 sm:gap-1.5 z-20">
                                <button type="button"
                                        x-show="useVideoElement() && streamState === 'live'" x-cloak
                                        @click.prevent="toggleAi()"
                                        title="Aktifkan/Matikan Analisa AI Deteksi Orang, Kendaraan & Thermal"
                                        class="px-1.5 py-0.5 sm:px-2 sm:py-1 rounded bg-black/80 border text-[9px] sm:text-[10px] font-mono font-bold backdrop-blur cursor-pointer transition-colors"
                                        :class="aiEnabled
                                            ? (aiMode === 'thermal' ? 'border-orange-400 text-orange-300 bg-orange-500/20' : 'border-emerald-400 text-emerald-300 bg-emerald-500/20')
                                            : 'border-violet-400/50 text-violet-200 hover:border-violet-300'"
                                        x-text="aiStats.loading ? 'AI...' : (aiEnabled ? (aiMode === 'thermal' ? 'IR' : 'AI ON') : 'AI')"></button>
                                <button type="button"
                                        x-show="useVideoElement() && streamState === 'live'" x-cloak
                                        @click.prevent="captureCardSnapshot()"
                                        title="Ambil Foto Bukti + Kotak AI & Watermark WIB"
                                        class="px-1.5 py-0.5 sm:px-2 sm:py-1 rounded bg-black/75 border border-amber-400/50 hover:border-amber-300 text-amber-200 text-[9px] sm:text-[10px] font-mono font-bold backdrop-blur cursor-pointer">
                                    FOTO
                                </button>
                                {{-- Quick Ambil / Download Video Trigger on Card --}}
                                <button type="button"
                                        x-show="useVideoElement() && streamState === 'live'" x-cloak
                                        @click.prevent="cardRecording ? stopCardRecording() : (cardVideoMenuOpen = !cardVideoMenuOpen)"
                                        :title="cardRecording ? 'Berhenti Rekam & Langsung Download Video' : 'Buka Menu Ambil / Download Video dari Live Stream'"
                                        class="px-1.5 py-0.5 sm:px-2 sm:py-1 rounded border text-[9px] sm:text-[10px] font-mono font-bold backdrop-blur cursor-pointer transition-colors"
                                        :class="cardRecording
                                            ? 'bg-rose-600/95 border-rose-300 text-white animate-pulse'
                                            : (cardVideoMenuOpen
                                                ? 'bg-rose-600/90 border-rose-300 text-white'
                                                : 'bg-black/80 border-rose-400/60 hover:border-rose-300 text-rose-200')"
                                        x-text="cardRecording ? '■ STOP' : (cardVideoMenuOpen ? '● VIDEO ▴' : '● VIDEO ▾')"></button>
                                <template x-if="drone.stream_mode === 'RTMP_INGEST'">
                                    <button type="button"
                                            @click.prevent="toggleLowLatency()"
                                            :title="preferWebRtc ? 'Pindah ke HLS Proxy (Cadangan)' : 'Pindah ke WebRTC Realtime (<1 detik)'"
                                            class="px-1.5 py-0.5 sm:px-2 sm:py-1 rounded bg-black/75 border text-[9px] sm:text-[10px] font-mono font-bold backdrop-blur cursor-pointer"
                                            :class="preferWebRtc ? 'border-emerald-400 text-emerald-300' : 'border-cyan-400/50 text-cyan-200'">
                                        <span class="hidden sm:inline" x-text="preferWebRtc ? 'WEBRTC <1s' : 'HLS PROXY'"></span>
                                        <span class="sm:hidden" x-text="preferWebRtc ? 'RTC' : 'HLS'"></span>
                                    </button>
                                </template>
                                <button type="button"
                                        @click.prevent="openFocus(drone)"
                                        class="px-1.5 py-0.5 sm:px-2 sm:py-1 rounded bg-black/75 border border-white/20 hover:border-amber-400 text-white text-[9px] sm:text-[10px] font-mono font-bold backdrop-blur cursor-pointer">
                                    FOKUS
                                </button>
                            </div>

                            {{-- Bottom-Left Live AI Detection Summary Strip --}}
                            <div x-show="useVideoElement() && aiEnabled && streamState === 'live'" x-cloak
                                 class="absolute bottom-10 sm:bottom-11 left-1.5 right-1.5 sm:left-2 sm:right-2 z-10 flex flex-wrap items-center justify-between gap-1 font-mono text-[9px] sm:text-[10px]">
                                <div class="flex flex-wrap items-center gap-1">
                                    <button type="button" @click.prevent="switchAiMode()"
                                            class="px-1.5 py-0.5 rounded bg-black/80 border border-white/20 hover:border-amber-400 text-white font-bold backdrop-blur cursor-pointer"
                                            x-text="aiMode === 'thermal' ? 'MODE: THERMAL IR' : 'MODE: OBJEK RGB'"></button>
                                    <template x-if="aiMode === 'object'">
                                        <span class="px-1.5 py-0.5 rounded bg-black/80 border border-amber-400/60 text-amber-300 font-bold backdrop-blur"
                                              x-text="'TOTAL: ' + (aiStats.totalObjects || 0)"></span>
                                    </template>
                                    <template x-if="aiMode === 'object'">
                                        <span class="px-1.5 py-0.5 rounded bg-black/80 border border-emerald-400/50 text-emerald-300 font-bold backdrop-blur"
                                              x-text="'ORANG: ' + aiStats.people"></span>
                                    </template>
                                    <template x-if="aiMode === 'object'">
                                        <span class="px-1.5 py-0.5 rounded bg-black/80 border border-cyan-400/50 text-cyan-300 font-bold backdrop-blur"
                                              x-text="'KENDARAAN: ' + aiStats.vehicles"></span>
                                    </template>
                                    <template x-if="aiMode === 'thermal'">
                                        <span class="px-1.5 py-0.5 rounded bg-black/80 border border-orange-400/60 text-orange-300 font-bold backdrop-blur"
                                              x-text="'HOTSPOT: ' + aiStats.hotspots + ' · ' + aiStats.hotspotAreaPct + '%'"></span>
                                    </template>
                                    <template x-if="aiStats.lockedTarget">
                                        <button type="button" @click.prevent="unlockCardTarget()"
                                                title="Klik untuk melepas kunci target"
                                                class="px-1.5 py-0.5 rounded bg-rose-600/90 border border-rose-300 text-white font-bold backdrop-blur cursor-pointer"
                                                x-text="'LOCK ' + aiStats.lockedTarget.id + ' · ' + aiStats.lockedTarget.label + ' ✕'"></button>
                                    </template>
                                </div>
                                <span x-show="aiStats.crowdAlert" x-cloak
                                      class="px-2 py-0.5 rounded bg-rose-600/95 border border-rose-300 text-white font-bold animate-pulse">
                                    ⚠ KERAMAIAN (<span x-text="aiStats.people"></span>)
                                </span>
                            </div>
                        </div>

                        {{-- Quick Ambil & Download Video Bar (Non-Clipping, Mobile & TV Wall Friendly) --}}
                        <div x-show="useVideoElement() && streamState === 'live' && (cardVideoMenuOpen || cardRecording)"
                             x-cloak x-transition
                             class="px-3 py-2 border-b border-rose-500/35 bg-rose-950/35 dark:bg-rose-950/60 font-mono text-[10px] space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <span class="font-bold text-rose-700 dark:text-rose-200 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-rose-500" :class="cardRecording ? 'animate-ping' : ''"></span>
                                    <span x-text="cardRecording
                                        ? (cardRecCountdown > 0 ? ('MEREKAM · Auto-stop ' + cardRecCountdown + 'd · ' + cardRecSize) : ('MEREKAM · ' + cardRecElapsed + ' · ' + cardRecSize))
                                        : ('AMBIL VIDEO LIVE (' + detectBestDroneVideoFormat('auto').label + ')')"></span>
                                </span>
                                <button type="button" x-show="!cardRecording" @click.prevent="cardVideoMenuOpen = false"
                                        class="px-1.5 py-0.5 rounded border border-slate-400/50 dark:border-slate-700 text-slate-600 dark:text-slate-300 cursor-pointer">
                                    ✕
                                </button>
                                <button type="button" x-show="cardRecording" @click.prevent="stopCardRecording()"
                                        class="px-2.5 py-1 rounded-md bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer">
                                    ■ Stop &amp; Download
                                </button>
                            </div>
                            <div x-show="!cardRecording" class="flex flex-wrap items-center gap-1.5">
                                <button type="button" @click.prevent="startCardRecording(0)"
                                        class="px-2.5 py-1 rounded-md bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer">
                                    ● Rekam Bebas
                                </button>
                                <button type="button" @click.prevent="startCardRecording(15)"
                                        class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900 hover:border-rose-400 text-slate-800 dark:text-slate-100 font-bold cursor-pointer">
                                    15 dtk
                                </button>
                                <button type="button" @click.prevent="startCardRecording(30)"
                                        class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900 hover:border-rose-400 text-slate-800 dark:text-slate-100 font-bold cursor-pointer">
                                    30 dtk
                                </button>
                                <button type="button" @click.prevent="startCardRecording(60)"
                                        class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900 hover:border-rose-400 text-slate-800 dark:text-slate-100 font-bold cursor-pointer">
                                    60 dtk
                                </button>
                                <button type="button" @click.prevent="cardRecIncludeOverlay = !cardRecIncludeOverlay"
                                        class="px-2 py-1 rounded-md border font-bold cursor-pointer"
                                        :class="cardRecIncludeOverlay
                                            ? 'border-emerald-500/60 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : 'border-slate-300 dark:border-slate-700 bg-white/60 dark:bg-slate-900 text-slate-500 dark:text-slate-400'"
                                        x-text="cardRecIncludeOverlay ? 'Watermark+AI: ON' : 'Video Bersih'"></button>
                                <button type="button" @click.prevent="cardVideoMenuOpen = false; $dispatch('drone-open-video-menu', { id: drone.id })"
                                        class="px-2 py-1 rounded-md border border-cyan-500/50 bg-cyan-500/15 text-cyan-700 dark:text-cyan-200 font-bold cursor-pointer">
                                    Menu Lengkap ↗
                                </button>
                            </div>
                        </div>

                        {{-- RTMP Quick-Copy Box & Mission Details --}}
                        <div x-show="!tvWallMode" class="p-3.5 space-y-2.5 flex-1 flex flex-col justify-between">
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
                            <div class="pt-2 border-t border-slate-200 dark:border-slate-800/80 flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2 text-[11px] font-mono">
                                <div class="grid grid-cols-2 sm:flex sm:items-center gap-1.5">
                                    <button type="button" @click.prevent="reconnect()"
                                            class="px-2 py-1.5 sm:py-1 rounded border border-slate-300 dark:border-slate-700 hover:border-amber-500 text-slate-700 dark:text-slate-200 text-center cursor-pointer">
                                        Muat Ulang
                                    </button>
                                    <button type="button" @click.prevent="openPilotDetail(drone)"
                                            class="px-2 py-1.5 sm:py-1 rounded border border-cyan-500/40 bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 hover:bg-cyan-500/20 text-center cursor-pointer">
                                        Detail RTMP
                                    </button>
                                </div>

                                <div x-show="isAdmin" class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" @click.prevent="openShareModal(drone)"
                                            title="Buat Link Pantau Sementara (Kedaluwarsa Otomatis)"
                                            class="flex-1 sm:flex-initial px-2 py-1.5 sm:py-1 rounded border border-indigo-500/40 bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-500/20 text-center cursor-pointer">
                                        Share
                                    </button>
                                    <button type="button" @click.prevent="openIncidentModal(drone)"
                                            title="Catat Temuan / Insiden Udara"
                                            class="flex-1 sm:flex-initial px-2 py-1.5 sm:py-1 rounded border border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300 hover:bg-amber-500/20 text-center cursor-pointer">
                                        Temuan
                                    </button>
                                    <button type="button" @click.prevent="cycleStatus(drone)"
                                            title="Ubah Status Cepat (Live / Standby / Offline)"
                                            class="flex-1 sm:flex-initial px-2 py-1.5 sm:py-1 rounded border border-emerald-500/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/15 text-center whitespace-nowrap cursor-pointer"
                                            x-text="drone.status === 'Live' ? 'Set Standby' : 'Set Live'"></button>
                                    <button type="button" @click.prevent="openEditModal(drone)"
                                            class="flex-1 sm:flex-initial px-2 py-1.5 sm:py-1 rounded border border-slate-300 dark:border-slate-700 hover:border-amber-500 text-slate-700 dark:text-slate-200 text-center cursor-pointer">
                                        Edit
                                    </button>
                                    <button type="button" @click.prevent="deleteDrone(drone)"
                                            class="flex-1 sm:flex-initial px-2 py-1.5 sm:py-1 rounded border border-rose-500/40 text-rose-600 dark:text-rose-400 hover:bg-rose-500/15 text-center cursor-pointer">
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

        {{-- TAB 3: LOG RIWAYAT OPERASI & TEMUAN UDARA --}}
        <section x-show="activeTab === 'logs' && !tvWallMode" x-cloak class="space-y-4">
            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Log Riwayat Operasi &amp; Temuan Udara</h2>
                    <p class="text-xs font-mono text-slate-500 dark:text-slate-400">Sesi terbang live tercatat otomatis setiap drone mengudara, lengkap dengan catatan temuan lapangan.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 font-mono text-xs">
                    <select x-model="logTypeFilter" @change="fetchLogs()"
                            class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs text-slate-800 dark:text-slate-200">
                        <option value="">Semua Log</option>
                        <option value="flight_session">Sesi Terbang Live</option>
                        <option value="incident">Temuan / Insiden Udara</option>
                    </select>
                    <button x-show="isAdmin && drones.length > 0" type="button" @click.prevent="openIncidentModal(drones[0])"
                            class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold cursor-pointer">
                        + Catat Temuan
                    </button>
                    <a :href="baseUrl + '/api/drone-logs/export'"
                       class="px-3 py-1.5 rounded-lg border border-emerald-500/50 bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 font-bold">
                        Export CSV
                    </a>
                    <button type="button" @click.prevent="fetchLogs()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-amber-500 cursor-pointer">
                        Refresh
                    </button>
                </div>
            </div>

            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-mono">
                        <thead class="bg-slate-100 dark:bg-slate-900/90 text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Unit Drone</th>
                                <th class="px-4 py-3">Jenis</th>
                                <th class="px-4 py-3">Pilot / Sektor</th>
                                <th class="px-4 py-3">Catatan / Temuan</th>
                                <th class="px-4 py-3">Mulai - Selesai</th>
                                <th class="px-4 py-3">Durasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-800/80">
                            <tr x-show="logsLoading">
                                <td colspan="6" class="px-4 py-8 text-center text-slate-400">Memuat log operasi drone...</td>
                            </tr>
                            <tr x-show="!logsLoading && droneLogs.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat sesi terbang atau temuan udara tercatat.</td>
                            </tr>
                            <template x-for="log in droneLogs" :key="log.id">
                                <tr class="hover:bg-slate-50 dark:hover:bg-white/[0.02]">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300 font-bold" x-text="log.drone_code"></span>
                                        <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5" x-text="log.drone_name"></div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                              :class="log.log_type === 'flight_session'
                                                  ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-600 dark:text-emerald-300'
                                                  : (log.severity === 'critical'
                                                      ? 'bg-rose-500/15 border-rose-500/40 text-rose-500 dark:text-rose-300'
                                                      : (log.severity === 'warning'
                                                          ? 'bg-amber-500/15 border-amber-500/40 text-amber-600 dark:text-amber-300'
                                                          : 'bg-cyan-500/15 border-cyan-500/40 text-cyan-600 dark:text-cyan-300'))"
                                              x-text="log.log_type === 'flight_session' ? 'SESI LIVE' : ('TEMUAN · ' + (log.severity || 'INFO').toUpperCase())"></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-slate-800 dark:text-slate-200" x-text="log.pilot_name || '-'"></div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400" x-text="log.sector_mission || '-'"></div>
                                    </td>
                                    <td class="px-4 py-3 max-w-md text-slate-700 dark:text-slate-200 whitespace-pre-wrap" x-text="log.note || '-'"></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-[11px] text-slate-500 dark:text-slate-400">
                                        <div x-text="formatDateTime(log.started_at)"></div>
                                        <div x-show="log.log_type === 'flight_session'"
                                             :class="!log.ended_at ? 'text-emerald-400 font-bold' : ''"
                                             x-text="log.ended_at ? ('s/d ' + formatDateTime(log.ended_at)) : '● Sedang Mengudara'"></div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-amber-600 dark:text-amber-300 font-bold"
                                        x-text="log.log_type === 'flight_session' ? formatDuration(log.duration_seconds) : '-'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- TAB 4: LAPORAN SITUASI PEMANTAUAN UDARA (SITREP) --}}
        <section x-show="activeTab === 'reports' && !tvWallMode" x-cloak class="space-y-4">
            <div class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Laporan Situasi Pemantauan Udara (SITREP)</h2>
                    <p class="text-xs font-mono text-slate-500 dark:text-slate-400">Laporan resmi hasil analisa AI (demo, keramaian, patroli) lengkap dengan lampiran foto bukti &amp; cetak PDF / format WhatsApp.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 font-mono text-xs">
                    <button x-show="isAdmin && drones.length > 0" type="button" @click.prevent="openReportModal(drones[0], false)"
                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">
                        + Buat Laporan Situasi
                    </button>
                    <button type="button" @click.prevent="fetchReports()"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-amber-500 cursor-pointer">
                        Refresh
                    </button>
                </div>
            </div>

            <div x-show="reportsLoading" class="hud-card rounded-xl border border-slate-200 dark:border-slate-800 p-8 text-center font-mono text-xs text-slate-400">
                Memuat daftar laporan situasi...
            </div>
            <div x-show="!reportsLoading && droneReports.length === 0" x-cloak
                 class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-10 text-center space-y-2">
                <div class="font-mono text-sm font-bold text-amber-400">Belum Ada Laporan Situasi Tersimpan</div>
                <p class="text-xs text-slate-400 max-w-md mx-auto">Buka mode <strong>FOKUS</strong> pada drone yang sedang live, aktifkan <strong>AI Analisa</strong>, lalu klik <strong>Buat Laporan Situasi</strong> untuk membuat dokumen SITREP otomatis.</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4" x-show="!reportsLoading && droneReports.length > 0" x-cloak>
                <template x-for="rep in droneReports" :key="rep.id">
                    <article class="hud-card hud-bracket rounded-xl border border-slate-200 dark:border-slate-800 p-4 space-y-3 flex flex-col justify-between">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono text-[11px] font-bold text-amber-600 dark:text-amber-300" x-text="rep.report_number"></span>
                                <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold border"
                                      :class="rep.situation_status === 'DARURAT'
                                          ? 'bg-rose-500/15 border-rose-500/40 text-rose-400'
                                          : (rep.situation_status === 'SIAGA_PADAT'
                                              ? 'bg-orange-500/15 border-orange-500/40 text-orange-300'
                                              : (rep.situation_status === 'RAMAI_TERKENDALI'
                                                  ? 'bg-amber-500/15 border-amber-500/40 text-amber-300'
                                                  : 'bg-emerald-500/15 border-emerald-500/40 text-emerald-300'))"
                                      x-text="rep.situation_status.replace('_', ' ')"></span>
                            </div>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white" x-text="rep.title"></h3>
                            <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                                <span x-text="rep.drone_code + ' · ' + (rep.sector_mission || '-')"></span>
                                <span x-text="' · ' + formatDateTime(rep.observed_at)"></span>
                            </div>

                            <div class="grid grid-cols-3 gap-2 font-mono text-[11px] pt-1">
                                <div class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-black/30 p-2">
                                    <div class="text-[10px] text-slate-400">Puncak Orang</div>
                                    <div class="font-bold text-emerald-500 dark:text-emerald-300" x-text="rep.people_peak + ' org'"></div>
                                </div>
                                <div class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-black/30 p-2">
                                    <div class="text-[10px] text-slate-400">Kendaraan</div>
                                    <div class="font-bold text-cyan-600 dark:text-cyan-300" x-text="rep.vehicles_peak + ' unit'"></div>
                                </div>
                                <div class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-black/30 p-2">
                                    <div class="text-[10px] text-slate-400">Bukti Foto</div>
                                    <div class="font-bold text-amber-600 dark:text-amber-300" x-text="rep.evidence_count + ' foto'"></div>
                                </div>
                            </div>

                            <p class="text-xs text-slate-700 dark:text-slate-300 line-clamp-3 whitespace-pre-line" x-text="rep.summary_narrative"></p>
                        </div>

                        <div class="pt-2.5 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 font-mono text-[11px]">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <a :href="rep.print_url" target="_blank" rel="noopener"
                                   class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold">
                                    Cetak / PDF
                                </a>
                                <button type="button" @click.prevent="copySavedReportWa(rep)"
                                        class="px-2.5 py-1 rounded-lg border border-emerald-500/50 bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 font-bold cursor-pointer">
                                    Salin WA
                                </button>
                            </div>
                            <button x-show="isAdmin" type="button" @click.prevent="deleteReport(rep)"
                                    class="px-2 py-1 rounded-lg border border-rose-500/40 text-rose-500 hover:bg-rose-500/15 cursor-pointer">
                                Hapus
                            </button>
                        </div>
                    </article>
                </template>
            </div>
        </section>
    </main>

    {{-- MODAL FOKUS LAYAR BESAR + MENU AMBIL / DOWNLOAD VIDEO --}}
    <div x-show="focusDrone" x-cloak
         class="fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-2 sm:p-6">
        <div class="w-full max-w-6xl hud-card hud-bracket rounded-2xl border border-amber-500/40 overflow-y-auto flex flex-col max-h-[95vh]"
             @click.outside="closeFocus()">
            <div class="px-3 py-2.5 sm:px-4 sm:py-3 border-b border-slate-800 flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2 sm:gap-3">
                <div class="min-w-0 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="px-1.5 sm:px-2 py-0.5 rounded bg-amber-500/20 border border-amber-500/50 text-amber-300 font-mono text-[11px] sm:text-xs font-bold shrink-0"
                                  x-text="focusDrone?.drone_code"></span>
                            <h3 class="text-sm sm:text-base font-bold text-white truncate" x-text="focusDrone?.name"></h3>
                        </div>
                        <p class="text-[11px] sm:text-xs font-mono text-slate-400 truncate mt-0.5"
                           x-text="(focusDrone?.drone_model || '') + (focusDrone?.pilot_name ? ' · Pilot: ' + focusDrone.pilot_name : '') + (focusDrone?.sector_mission ? ' · ' + focusDrone.sector_mission : '')"></p>
                    </div>
                    <button type="button" @click.prevent="closeFocus()"
                            class="sm:hidden shrink-0 px-2.5 py-1 rounded-lg border border-slate-700 text-slate-200 font-mono text-xs cursor-pointer">
                        ✕
                    </button>
                </div>

                <div class="flex items-center overflow-x-auto no-scrollbar whitespace-nowrap sm:flex-wrap gap-1.5 sm:gap-2">
                    <span x-show="focusDrone && focusDrone.stream_mode === 'RTMP_INGEST'"
                          class="shrink-0 px-2 py-1 rounded-md border font-mono text-[10px] font-bold"
                          :class="focusMode === 'webrtc' ? 'border-emerald-500/60 bg-emerald-500/15 text-emerald-300' : 'border-cyan-500/60 bg-cyan-500/15 text-cyan-200'"
                          x-text="focusMode === 'webrtc' ? '● WEBRTC <1s' : '● HLS PROXY'"></span>
                    <button type="button"
                            x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                            @click.prevent="captureFocusSnapshot()"
                            class="shrink-0 px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg border border-amber-500/60 bg-amber-500/15 hover:bg-amber-500/30 text-amber-200 font-mono text-[11px] sm:text-xs font-bold cursor-pointer">
                        Snapshot
                    </button>
                    <button type="button"
                            x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                            @click.prevent="recordingClip ? stopFocusRecording() : (videoMenuOpen = !videoMenuOpen)"
                            class="shrink-0 inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg border font-mono text-[11px] sm:text-xs font-bold cursor-pointer transition-colors"
                            :class="recordingClip
                                ? 'border-rose-300 bg-rose-600 hover:bg-rose-500 text-white animate-pulse'
                                : (videoMenuOpen
                                    ? 'border-rose-400 bg-rose-500/30 text-white'
                                    : 'border-rose-500/60 bg-rose-500/15 hover:bg-rose-500/30 text-rose-200')">
                        <span class="w-2 h-2 rounded-full" :class="recordingClip ? 'bg-white' : 'bg-rose-400'"></span>
                        <span x-text="recordingClip
                            ? (clipTargetSeconds > 0 ? ('■ STOP & DOWNLOAD · ' + clipCountdown + 'd (' + clipSizeLabel + ')') : ('■ STOP & DOWNLOAD · ' + clipElapsed + ' (' + clipSizeLabel + ')'))
                            : (videoMenuOpen ? 'Ambil Video ▴' : 'Ambil Video ▾')"></span>
                    </button>
                    <button x-show="isAdmin && focusDrone" type="button"
                            @click.prevent="openReportModal(focusDrone, true)"
                            class="shrink-0 px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-mono text-[11px] sm:text-xs font-bold cursor-pointer">
                        Buat Laporan
                    </button>
                    <button x-show="isAdmin && focusDrone" type="button"
                            @click.prevent="openIncidentModal(focusDrone)"
                            class="shrink-0 px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-200 font-mono text-[11px] sm:text-xs font-bold cursor-pointer">
                        + Temuan
                    </button>
                    <button type="button" @click.prevent="closeFocus()"
                            class="hidden sm:inline-flex shrink-0 px-3 py-1.5 rounded-lg border border-slate-700 hover:border-amber-400 text-slate-200 font-mono text-xs cursor-pointer">
                        Tutup (Esc)
                    </button>
                </div>
            </div>

            {{-- PANEL MENU AMBIL & DOWNLOAD VIDEO LIVE STREAM --}}
            <div x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS') && (videoMenuOpen || recordingClip)"
                 x-cloak x-transition
                 class="px-3 py-2.5 sm:px-4 border-b border-rose-500/35 bg-gradient-to-r from-rose-950/60 via-slate-950/95 to-slate-950/95 space-y-2.5 font-mono text-[10px] sm:text-[11px]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <span class="px-2 py-0.5 rounded bg-rose-500/20 border border-rose-500/50 text-rose-200 font-bold tracking-wider">
                            MENU AMBIL &amp; DOWNLOAD VIDEO
                        </span>

                        <button type="button" x-show="!recordingClip"
                                @click.prevent="startFocusRecording(0)"
                                class="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold shadow cursor-pointer">
                            ● Mulai Rekam Bebas
                        </button>
                        <button type="button" x-show="recordingClip" x-cloak
                                @click.prevent="stopFocusRecording()"
                                class="px-3 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 border border-rose-300 text-white font-bold shadow cursor-pointer">
                            ■ Stop &amp; Download Video
                        </button>

                        <div x-show="!recordingClip" class="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-black/50 p-0.5">
                            <span class="px-1.5 text-slate-400 text-[10px]">Klip Otomatis:</span>
                            <button type="button" @click.prevent="startFocusRecording(15)"
                                    class="px-2 py-0.5 rounded bg-slate-800 hover:bg-rose-500/30 text-slate-100 font-bold cursor-pointer">
                                15 Detik
                            </button>
                            <button type="button" @click.prevent="startFocusRecording(30)"
                                    class="px-2 py-0.5 rounded bg-slate-800 hover:bg-rose-500/30 text-slate-100 font-bold cursor-pointer">
                                30 Detik
                            </button>
                            <button type="button" @click.prevent="startFocusRecording(60)"
                                    class="px-2 py-0.5 rounded bg-slate-800 hover:bg-rose-500/30 text-slate-100 font-bold cursor-pointer">
                                60 Detik
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <select x-model="videoRecConfig.format" :disabled="recordingClip"
                                title="Pilih format video unduhan (Otomatis memilih MP4 H.264 jika didukung browser)"
                                class="rounded-lg border border-slate-700 bg-black/75 px-2 py-1 text-[10px] text-cyan-200 font-bold disabled:opacity-50">
                            <option value="auto">Format: Otomatis (MP4/Terbaik)</option>
                            <option value="mp4">Format: MP4 (Siap HP/WA)</option>
                            <option value="webm">Format: WebM (VP9 Ringan)</option>
                        </select>

                        <select x-model.number="videoRecConfig.bitrateMbps" :disabled="recordingClip"
                                title="Kualitas ketajaman dan ukuran file video"
                                class="rounded-lg border border-slate-700 bg-black/75 px-2 py-1 text-[10px] text-slate-200 disabled:opacity-50">
                            <option value="1.5">Kualitas: Hemat (1.5 Mbps)</option>
                            <option value="3.5">Kualitas: Standar HD (3.5 Mbps)</option>
                            <option value="6">Kualitas: Tinggi (6 Mbps)</option>
                        </select>

                        <button type="button" :disabled="recordingClip"
                                @click.prevent="videoRecConfig.includeOverlay = !videoRecConfig.includeOverlay"
                                title="Sertakan stempel kode drone, waktu WIB, dan kotak AI ke dalam file video"
                                class="px-2 py-1 rounded-lg border font-bold cursor-pointer disabled:opacity-50"
                                :class="videoRecConfig.includeOverlay
                                    ? 'border-emerald-500/60 bg-emerald-500/15 text-emerald-300'
                                    : 'border-slate-700 bg-black/60 text-slate-400'"
                                x-text="videoRecConfig.includeOverlay ? 'Watermark + AI: ON' : 'Video Bersih (Tanpa Watermark)'"></button>

                        <span class="px-2 py-1 rounded bg-slate-900 border border-slate-700 text-slate-300 text-[10px]"
                              x-text="'Output: .' + activeVideoFormatInfo().ext.toUpperCase()"></span>
                    </div>
                </div>

                {{-- Live Recording Progress Strip --}}
                <div x-show="recordingClip" x-cloak
                     class="rounded-lg border border-rose-500/50 bg-rose-950/50 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2.5 text-rose-100">
                        <span class="inline-flex items-center gap-1.5 font-bold text-rose-300">
                            <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-ping"></span>
                            SEDANG MEREKAM LIVE STREAM
                        </span>
                        <span class="px-2 py-0.5 rounded bg-black/60 border border-rose-500/40 font-bold"
                              x-text="'Durasi: ' + clipElapsed"></span>
                        <span x-show="clipTargetSeconds > 0"
                              class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-200 font-bold"
                              x-text="'Auto-stop: ' + clipCountdown + ' detik'"></span>
                        <span class="px-2 py-0.5 rounded bg-black/60 border border-slate-700 text-cyan-200"
                              x-text="'Ukuran: ' + clipSizeLabel"></span>
                        <span class="px-2 py-0.5 rounded bg-black/60 border border-slate-700 text-slate-300"
                              x-text="clipFormatLabel"></span>
                    </div>
                    <span class="text-[10px] text-rose-200/90">File video otomatis terdownload saat dihentikan.</span>
                </div>

                {{-- Recent Session Clips Quick Strip --}}
                <div x-show="recordedClips.length > 0" x-cloak
                     class="pt-1.5 border-t border-slate-800/80 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                        <span class="text-slate-400 font-bold shrink-0" x-text="'Hasil Sesi Ini (' + recordedClips.length + '):'"></span>
                        <template x-for="clip in recordedClips.slice(0, 3)" :key="clip.id">
                            <div class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg border border-slate-700 bg-black/60 text-[10px]">
                                <span class="text-amber-300 font-bold" x-text="clip.droneCode"></span>
                                <span class="text-slate-300" x-text="clip.durationLabel + ' · ' + clip.sizeLabel + ' · ' + clip.ext.toUpperCase()"></span>
                                <button type="button" @click.prevent="openClipPreview(clip)"
                                        class="px-1.5 py-0.5 rounded bg-cyan-500/20 hover:bg-cyan-500/35 text-cyan-200 font-bold cursor-pointer">
                                    Putar
                                </button>
                                <button type="button" @click.prevent="downloadRecordedClip(clip)"
                                        class="px-1.5 py-0.5 rounded bg-emerald-500/20 hover:bg-emerald-500/35 text-emerald-200 font-bold cursor-pointer">
                                    Download
                                </button>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click.prevent="clipGalleryOpen = true; previewClip = previewClip || recordedClips[0] || null"
                            class="px-2.5 py-1 rounded-lg border border-cyan-500/40 bg-cyan-500/10 hover:bg-cyan-500/20 text-cyan-200 font-bold cursor-pointer shrink-0">
                        Kelola Semua Video (<span x-text="recordedClips.length"></span>)
                    </button>
                </div>
            </div>

            {{-- AI VISION & THERMAL ANALYTICS CONTROL BAR (FOCUS MODAL) --}}
            <div x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                 class="px-3 py-2 sm:px-4 border-b border-slate-800 bg-slate-950/90 flex flex-wrap items-center justify-between gap-2 font-mono text-[10px] sm:text-[11px]">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button"
                            @click.prevent="toggleFocusAi()"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg border font-bold transition-all cursor-pointer"
                            :class="focusAiEnabled
                                ? 'border-emerald-400 bg-emerald-500/20 text-emerald-300'
                                : 'border-violet-500/60 bg-violet-500/15 hover:bg-violet-500/25 text-violet-200'">
                        <span class="w-2 h-2 rounded-full" :class="focusAiEnabled ? 'bg-emerald-400 animate-pulse' : 'bg-violet-400'"></span>
                        <span x-text="focusAiStats.loading ? (focusAiStats.loadingText || 'MEMUAT MODEL AI...') : (focusAiEnabled ? 'AI ANALISA: ON' : 'AKTIFKAN AI ANALISA')"></span>
                    </button>

                    <div x-show="focusAiEnabled" x-cloak class="inline-flex rounded-lg border border-slate-700 bg-black/50 p-0.5 text-[10px]">
                        <button type="button" @click.prevent="setFocusAiMode('object')"
                                class="px-2 py-0.5 rounded font-bold cursor-pointer"
                                :class="focusAiConfig.mode === 'object' ? 'bg-emerald-500 text-slate-950' : 'text-slate-300 hover:text-white'">
                            Objek (RGB)
                        </button>
                        <button type="button" @click.prevent="setFocusAiMode('thermal')"
                                class="px-2 py-0.5 rounded font-bold cursor-pointer"
                                :class="focusAiConfig.mode === 'thermal' ? 'bg-orange-500 text-slate-950' : 'text-slate-300 hover:text-white'">
                            Thermal (IR/MSX)
                        </button>
                    </div>

                    <select x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                            x-model="focusAiConfig.engine" @change="applyFocusAiConfig()"
                            title="YOLOv8n ONNX (640px WebGPU/WASM) jauh lebih akurat mendeteksi manusia dari drone; MobileNetV2 lebih ringan untuk HP/laptop spek rendah"
                            class="rounded-lg border border-amber-500/60 bg-black/75 px-2 py-1 text-[10px] text-amber-300 font-bold">
                        <option value="yolo">Model: YOLOv8n ONNX (Pro 640px)</option>
                        <option value="coco">Model: MobileNetV2 (Ringan)</option>
                    </select>

                    <label x-show="focusAiEnabled && focusAiConfig.mode === 'object' && focusAiConfig.engine === 'yolo'" x-cloak
                           title="Muat file model .onnx kustom dari komputer (mis. YOLOv8 VisDrone best.onnx — diproses 100% di browser)"
                           class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-violet-500/50 bg-violet-500/15 hover:bg-violet-500/25 text-violet-200 text-[10px] font-bold cursor-pointer">
                        <span>+ .ONNX</span>
                        <input type="file" accept=".onnx" class="hidden" @change="handleCustomOnnxUpload($event)">
                    </label>

                    <select x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                            x-model="focusAiConfig.scanMode" @change="applyFocusAiConfig()"
                            title="Mode Udara (SAHI) membagi layar menjadi petak zoom agar manusia kecil dari ketinggian drone terdeteksi jauh lebih akurat"
                            class="rounded-lg border border-emerald-500/50 bg-black/70 px-2 py-1 text-[10px] text-emerald-300 font-bold">
                        <option value="aerial_2x2">Scan: Udara 2×2 (SAHI)</option>
                        <option value="aerial_3x2">Scan: Udara Tinggi 3×2</option>
                        <option value="standard">Scan: Standar (Cepat)</option>
                    </select>

                    <select x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                            x-model="focusAiConfig.filter" @change="applyFocusAiConfig()"
                            class="rounded-lg border border-slate-700 bg-black/70 px-2 py-1 text-[10px] text-slate-200">
                        <option value="all">Target: Semua Objek</option>
                        <option value="person">Target: Hanya Orang</option>
                        <option value="vehicle">Target: Hanya Kendaraan</option>
                    </select>

                    <label x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                           class="inline-flex items-center gap-1 text-[10px] text-slate-400">
                        <span>Sensitivitas:</span>
                        <select x-model.number="focusAiConfig.minScore" @change="applyFocusAiConfig()"
                                class="rounded border border-slate-700 bg-black/70 px-1.5 py-0.5 text-cyan-300">
                            <option value="0.18">Udara Sangat Jauh (18%)</option>
                            <option value="0.25">Tinggi / Drone (25%)</option>
                            <option value="0.35">Standar (35%)</option>
                            <option value="0.50">Ketat (50%)</option>
                            <option value="0.68">Sangat Ketat (68%)</option>
                        </select>
                    </label>

                    <button x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                            type="button"
                            @click.prevent="focusAiConfig.aerialFilter = !focusAiConfig.aerialFilter; applyFocusAiConfig()"
                            title="Menyaring salah-deteksi khas sudut atas drone (mis. orang jongkok terbaca burung atau spanduk terbaca orang)"
                            class="px-2 py-0.5 rounded border text-[10px] cursor-pointer"
                            :class="focusAiConfig.aerialFilter ? 'border-emerald-500/50 text-emerald-300' : 'border-slate-700 text-slate-500'"
                            x-text="focusAiConfig.aerialFilter ? 'Filter Udara: ON' : 'Filter Udara: OFF'"></button>

                    <label x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                           class="inline-flex items-center gap-1 text-[10px] text-slate-400">
                        <span>Alert Keramaian:</span>
                        <select x-model.number="focusAiConfig.crowdThreshold" @change="applyFocusAiConfig()"
                                class="rounded border border-slate-700 bg-black/70 px-1.5 py-0.5 text-amber-300">
                            <option value="5">&ge; 5 org</option>
                            <option value="10">&ge; 10 org</option>
                            <option value="15">&ge; 15 org</option>
                            <option value="20">&ge; 20 org</option>
                            <option value="30">&ge; 30 org</option>
                            <option value="50">&ge; 50 org</option>
                        </select>
                    </label>

                    <button x-show="focusAiEnabled && focusAiConfig.mode === 'object'" x-cloak
                            type="button"
                            @click.prevent="focusAiConfig.soundEnabled = !focusAiConfig.soundEnabled; applyFocusAiConfig()"
                            class="px-2 py-0.5 rounded border text-[10px] cursor-pointer"
                            :class="focusAiConfig.soundEnabled ? 'border-cyan-500/50 text-cyan-300' : 'border-slate-700 text-slate-500'"
                            x-text="focusAiConfig.soundEnabled ? 'Suara: ON' : 'Suara: OFF'"></button>

                    {{-- Target Lock Controls --}}
                    <button x-show="focusAiEnabled && !focusAiStats.lockedTarget" x-cloak
                            type="button"
                            @click.prevent="lockFocusPrimaryTarget()"
                            title="Kunci otomatis objek utama (atau klik langsung objek pada video)"
                            class="px-2.5 py-0.5 rounded border border-rose-500/60 bg-rose-500/15 hover:bg-rose-500/30 text-rose-200 text-[10px] font-bold cursor-pointer">
                        ⊕ Kunci Target
                    </button>
                    <button x-show="focusAiEnabled && focusAiStats.lockedTarget" x-cloak
                            type="button"
                            @click.prevent="unlockFocusTarget()"
                            title="Lepas Kunci Target (Shortcut: U atau Klik Kanan)"
                            class="px-2.5 py-0.5 rounded border border-rose-400 bg-rose-600/90 hover:bg-rose-500 text-white text-[10px] font-bold cursor-pointer animate-pulse"
                            x-text="'✕ Lepas ' + (focusAiStats.lockedTarget?.id || 'Target') + ' [U]'"></button>
                </div>

                <div x-show="focusAiEnabled" x-cloak class="flex flex-wrap items-center gap-1.5 text-[11px]">
                    <template x-if="focusAiConfig.mode === 'object'">
                        <span class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/60 text-amber-200 font-bold"
                              :title="'Puncak Total: ' + (focusAiStats.totalObjectsPeak || 0)"
                              x-text="'TOTAL: ' + (focusAiStats.totalObjects || 0)"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'object'">
                        <span class="px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-300 font-bold"
                              x-text="'ORANG: ' + focusAiStats.people"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'object'">
                        <span class="px-2 py-0.5 rounded bg-cyan-500/15 border border-cyan-500/40 text-cyan-300 font-bold"
                              x-text="'MOBIL: ' + (focusAiStats.cars || 0)"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'object'">
                        <span class="px-2 py-0.5 rounded bg-sky-500/15 border border-sky-500/40 text-sky-300 font-bold"
                              x-text="'MOTOR: ' + (focusAiStats.motorcycles || 0)"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'object' && (focusAiStats.heavyVehicles || 0) > 0">
                        <span class="px-2 py-0.5 rounded bg-indigo-500/15 border border-indigo-400/50 text-indigo-300 font-bold"
                              x-text="'BUS/TRUK: ' + focusAiStats.heavyVehicles"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'object' && (focusAiStats.others || 0) > 0">
                        <span class="px-2 py-0.5 rounded bg-violet-500/15 border border-violet-400/50 text-violet-300 font-bold"
                              x-text="'LAIN: ' + focusAiStats.others"></span>
                    </template>
                    <template x-if="focusAiConfig.mode === 'thermal'">
                        <span class="px-2 py-0.5 rounded bg-orange-500/15 border border-orange-500/50 text-orange-300 font-bold"
                              x-text="'HOTSPOT: ' + focusAiStats.hotspots + ' TITIK · AREA ' + focusAiStats.hotspotAreaPct + '%'"></span>
                    </template>
                    <span x-show="focusAiStats.backend && focusAiConfig.mode === 'object'" x-cloak
                          class="px-1.5 py-0.5 rounded border border-amber-500/40 bg-amber-500/10 text-[9px] text-amber-300 font-bold uppercase"
                          x-text="(focusAiStats.modelLabel || 'AI') + ' · ' + (focusAiStats.backend || '')"></span>
                    <span x-show="focusAiStats.inferenceMs > 0" class="text-[10px] text-slate-400" x-text="focusAiStats.inferenceMs + 'ms'"></span>
                    <button x-show="isAdmin && focusAiStats.summaryText" type="button"
                            @click.prevent="stageFocusEvidence()"
                            class="px-2 py-0.5 rounded bg-cyan-500/20 hover:bg-cyan-500/35 border border-cyan-400/60 text-cyan-200 text-[10px] font-bold cursor-pointer"
                            x-text="'+ Lampirkan Foto (' + stagedSnapshots.length + '/4)'"></button>
                    <button x-show="isAdmin && focusAiStats.summaryText" type="button"
                            @click.prevent="openReportModal(focusDrone, true)"
                            class="px-2 py-0.5 rounded bg-emerald-500/25 hover:bg-emerald-500/40 border border-emerald-400/60 text-emerald-200 text-[10px] font-bold cursor-pointer">
                        Buat Laporan AI
                    </button>
                </div>
            </div>

            <div class="relative aspect-video bg-black flex-1 min-h-0">
                {{-- Crowd Alert Banner inside Focus Modal --}}
                <div x-show="focusAiEnabled && focusAiStats.crowdAlert" x-cloak
                     class="absolute top-3 right-3 z-20 flex items-center gap-2 px-3 py-1.5 rounded-lg bg-rose-600/95 border border-rose-300 text-white font-mono text-xs font-bold shadow-lg animate-pulse">
                    <span>⚠ KERAMAIAN TERDETEKSI (<span x-text="focusAiStats.people"></span> ORANG)</span>
                </div>

                {{-- Helper Hint when AI is active and waiting for Target Lock --}}
                <div x-show="focusAiEnabled && !focusAiStats.lockedTarget && !focusAiStats.loading" x-cloak
                     class="absolute bottom-14 left-3 z-10 pointer-events-none px-2.5 py-1 rounded-md bg-black/75 border border-white/15 text-[10px] font-mono text-slate-300 backdrop-blur">
                    ⊕ Klik langsung kotak objek pada video untuk <strong class="text-rose-300">Kunci Target</strong>
                </div>

                <div x-show="focusTelemetry.resolution || focusTelemetry.fps > 0" x-cloak
                     class="absolute top-3 left-3 z-10 flex flex-wrap items-center gap-1.5 font-mono text-[11px] pointer-events-none">
                    <span x-show="focusTelemetry.resolution"
                          class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-slate-200 backdrop-blur"
                          x-text="focusTelemetry.resolution"></span>
                    <span x-show="focusTelemetry.fps > 0"
                          class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-cyan-300 backdrop-blur"
                          x-text="focusTelemetry.fps + ' FPS'"></span>
                    <span x-show="focusTelemetry.rttMs !== null"
                          class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-emerald-300 backdrop-blur"
                          x-text="focusTelemetry.rttMs + ' ms'"></span>
                </div>
                <video x-show="focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')"
                       x-ref="focusVideoEl"
                       crossorigin="anonymous"
                       autoplay muted playsinline controls
                       class="w-full h-full object-cover bg-black"></video>
                <canvas x-show="focusAiEnabled && focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')" x-cloak
                        x-ref="focusAiCanvasEl"
                        class="absolute inset-0 w-full h-full pointer-events-none z-[5]"></canvas>
                {{-- Interactive Target-Lock Click Layer (leaves bottom 48px free for native video controls) --}}
                <div x-show="focusAiEnabled && focusDrone && (focusDrone.stream_mode === 'RTMP_INGEST' || focusDrone.stream_mode === 'HLS')" x-cloak
                     @click.stop="handleFocusCanvasClick($event)"
                     @contextmenu.prevent.stop="unlockFocusTarget()"
                     class="absolute inset-x-0 top-0 bottom-12 z-[6] cursor-crosshair"></div>

                {{-- Digital Auto-Zoom Target PiP Window --}}
                <div x-show="focusAiEnabled && focusAiStats.lockedTarget" x-cloak
                     class="absolute bottom-12 right-2 sm:bottom-14 sm:right-3 z-20 w-36 sm:w-60 rounded-xl border-2 overflow-hidden bg-black/90 shadow-2xl backdrop-blur"
                     :class="focusAiStats.lockedTarget?.status === 'SEARCHING' ? 'border-amber-400' : 'border-rose-500'">
                    <div class="px-2.5 py-1 flex items-center justify-between text-[10px] font-mono font-bold text-white"
                         :class="focusAiStats.lockedTarget?.status === 'SEARCHING' ? 'bg-amber-700/90' : 'bg-rose-700/90'">
                        <span class="truncate"
                              x-text="(focusAiStats.lockedTarget?.status === 'SEARCHING' ? 'MENCARI ' : 'LOCK ') + (focusAiStats.lockedTarget?.id || '') + ' · ' + (focusAiStats.lockedTarget?.label || '')"></span>
                        <button type="button" @click.prevent.stop="unlockFocusTarget()" class="ml-1 hover:text-amber-200 cursor-pointer">✕</button>
                    </div>
                    <div class="relative bg-black">
                        <canvas x-ref="focusZoomCanvasEl" width="240" height="150" class="w-full h-[145px] block object-cover"></canvas>
                        <div class="absolute bottom-1 left-1.5 right-1.5 flex items-center justify-between text-[9px] font-mono text-white/90 pointer-events-none">
                            <span class="px-1 rounded bg-black/70">AUTO-ZOOM TRACK</span>
                            <span class="px-1 rounded bg-black/70"
                                  x-text="(focusAiStats.lockedTarget?.score || 0) + '% · ' + (focusAiStats.lockedTarget?.durationSec || 0) + 's'"></span>
                        </div>
                    </div>
                </div>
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

                <div class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3 space-y-1.5">
                    <div class="flex items-center justify-between font-mono text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                        <span>2. LINK PELACAK GPS HP PILOT (Buka di HP Lapangan)</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click.prevent="copyText(pilotDetailDrone?.gps_companion_url, 'Link Pelacak GPS Pilot disalin!')"
                                    class="px-2 py-0.5 rounded bg-emerald-500 text-slate-950 font-bold cursor-pointer">Salin</button>
                            <a :href="pilotDetailDrone?.gps_companion_url" target="_blank" rel="noopener"
                               class="px-2 py-0.5 rounded border border-emerald-400/60 text-emerald-200 font-bold">Buka</a>
                        </div>
                    </div>
                    <div class="font-mono text-[11px] text-slate-800 dark:text-slate-200 break-all select-all" x-text="pilotDetailDrone?.gps_companion_url"></div>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400">Pilot cukup membuka link ini di HP lapangan &amp; klik Mulai — ikon drone di Peta Operasi akan bergerak real-time.</p>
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

                <div class="relative"
                     x-data="{
                         modelOpen: false,
                         presets: [
                             'DJI Mavic 2 Enterprise',
                             'DJI Mavic 2 Enterprise Dual',
                             'DJI Mavic 2 Enterprise Advanced',
                             'DJI Mavic 3 Enterprise',
                             'DJI Mavic 3 Thermal',
                             'DJI Matrice 30T',
                             'DJI Matrice 300 / 350 RTK',
                             'DJI Mini 4 Pro / Air 3',
                             'Autel EVO II Enterprise',
                             'Autel EVO Max 4T',
                             'Parrot Anafi USA / Ai',
                             'Skydio X10 / X2',
                             'FIMI X8 Pro / Tele',
                             'Custom ArduPilot / PX4',
                             'FPV / OBS HDMI Capture',
                             'Bodycam / HP Petugas Lapangan',
                         ],
                         filteredPresets() {
                             const q = (form.drone_model || '').trim().toLowerCase();
                             if (!q) return this.presets;
                             return this.presets.filter((p) => p.toLowerCase().includes(q));
                         }
                     }"
                     @click.outside="modelOpen = false">
                    <label class="block font-mono text-[11px] text-slate-500 dark:text-slate-400 mb-1">Tipe / Model Drone (Pilih atau Ketik Sendiri)</label>
                    <div class="relative">
                        <input type="text"
                               x-model="form.drone_model"
                               @focus="modelOpen = true"
                               @input="modelOpen = true"
                               placeholder="Pilih dari daftar atau ketik merek/model sendiri..."
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 pl-3 pr-9 py-2 text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none">
                        <button type="button"
                                @click.prevent="modelOpen = !modelOpen"
                                aria-label="Buka daftar pilihan tipe drone"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-amber-400 cursor-pointer">
                            <svg class="w-4 h-4 transition-transform" :class="modelOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                    </div>
                    <div x-show="modelOpen" x-cloak x-transition
                         class="absolute left-0 right-0 mt-1 max-h-52 overflow-y-auto rounded-xl border border-slate-300 dark:border-amber-500/40 bg-white dark:bg-[#0B111C] shadow-2xl z-30 py-1 text-xs">
                        <template x-for="item in filteredPresets()" :key="item">
                            <button type="button"
                                    @click.prevent="form.drone_model = item; modelOpen = false"
                                    class="w-full text-left px-3 py-2 hover:bg-amber-500/15 text-slate-800 dark:text-slate-200 flex items-center justify-between cursor-pointer">
                                <span x-text="item"></span>
                                <span x-show="form.drone_model === item" class="text-amber-400 font-bold">✓</span>
                            </button>
                        </template>
                        <div x-show="form.drone_model && !presets.includes(form.drone_model)"
                             class="px-3 py-2 border-t border-slate-200 dark:border-slate-800 text-[11px] font-mono text-emerald-600 dark:text-emerald-300">
                            Gunakan model kustom: "<span class="font-bold" x-text="form.drone_model"></span>"
                        </div>
                    </div>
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

    {{-- MODAL CATAT TEMUAN / INSIDEN UDARA --}}
    <div x-show="incidentModalOpen" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <form @submit.prevent="submitIncident()"
              class="w-full max-w-lg hud-card hud-bracket rounded-2xl border border-amber-500/40 p-5 space-y-4"
              @click.outside="incidentModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Catat Temuan / Insiden Udara</h3>
                    <p class="text-xs font-mono text-amber-500">Laporan tersimpan ke riwayat operasi &amp; dapat diekspor ke CSV.</p>
                </div>
                <button type="button" @click.prevent="incidentModalOpen = false" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-500 dark:text-slate-400 mb-1">Unit Drone</label>
                    <select x-model="incidentForm.drone_id" required
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white font-mono">
                        <template x-for="d in drones" :key="d.id">
                            <option :value="d.id" x-text="d.drone_code + ' · ' + d.name"></option>
                        </template>
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-mono text-[10px] uppercase text-slate-500 dark:text-slate-400 mb-1">Tingkat Urgensi</label>
                        <select x-model="incidentForm.severity"
                                class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white font-mono">
                            <option value="info">INFO (Pantauan Normal)</option>
                            <option value="warning">WARNING (Perlu Perhatian)</option>
                            <option value="critical">CRITICAL (Prioritas Tinggi)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-mono text-[10px] uppercase text-slate-500 dark:text-slate-400 mb-1">Lokasi / Sektor</label>
                        <input type="text" x-model="incidentForm.sector_mission" placeholder="Sektor / Titik pantauan"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-500 dark:text-slate-400 mb-1">Deskripsi Temuan *</label>
                    <textarea x-model="incidentForm.note" rows="3" required placeholder="Tuliskan kondisi lapangan, pergerakan massa, kendala lalu lintas, atau temuan visual..."
                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white"></textarea>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" @click.prevent="incidentModalOpen = false"
                        class="px-4 py-2 rounded-lg border border-slate-700 text-slate-300 font-mono text-xs cursor-pointer">Batal</button>
                <button type="submit" :disabled="savingIncident"
                        class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-mono text-xs font-bold cursor-pointer disabled:opacity-60"
                        x-text="savingIncident ? 'Menyimpan...' : 'Simpan Temuan'"></button>
            </div>
        </form>
    </div>

    {{-- MODAL LINK PANTAU SEMENTARA (EXPIRING GUEST SHARE LINK) --}}
    <div x-show="shareModalDrone" x-cloak
         class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-xl hud-card hud-bracket rounded-2xl border border-indigo-500/45 p-5 space-y-4 max-h-[90vh] overflow-y-auto"
             @click.outside="shareModalDrone = null">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white" x-text="'Link Pantau Sementara: ' + (shareModalDrone?.drone_code || '')"></h3>
                    <p class="text-xs font-mono text-indigo-400">Bagikan akses tonton live sementara tanpa perlu membuat akun login.</p>
                </div>
                <button type="button" @click.prevent="shareModalDrone = null" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <form @submit.prevent="createShareLink()" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                <input type="text" x-model="shareForm.label" placeholder="Label (mis. Pimpinan Ops)"
                       class="sm:col-span-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white">
                <select x-model.number="shareForm.expires_in_minutes"
                        class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white font-mono">
                    <option value="30">Aktif 30 Menit</option>
                    <option value="60">Aktif 1 Jam</option>
                    <option value="120">Aktif 2 Jam</option>
                    <option value="360">Aktif 6 Jam</option>
                    <option value="1440">Aktif 24 Jam</option>
                </select>
                <button type="submit" :disabled="creatingShare"
                        class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-mono font-bold cursor-pointer disabled:opacity-60"
                        x-text="creatingShare ? 'Membuat...' : '+ Buat Link'"></button>
            </form>

            <div class="space-y-2 max-h-72 overflow-y-auto">
                <div x-show="shareLinks.length === 0" class="text-center py-6 font-mono text-xs text-slate-400">
                    Belum ada link pantau sementara untuk unit ini.
                </div>
                <template x-for="link in shareLinks" :key="link.id">
                    <div class="rounded-xl border p-3 space-y-2 text-xs font-mono"
                         :class="link.active ? 'border-emerald-500/40 bg-emerald-500/[0.05]' : 'border-slate-700 bg-slate-900/40 opacity-65'">
                        <div class="flex items-center justify-between gap-2">
                            <div class="font-bold text-slate-900 dark:text-white truncate" x-text="link.label"></div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                  :class="link.active ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'"
                                  x-text="link.active ? 'AKTIF' : 'NONAKTIF'"></span>
                        </div>
                        <div class="text-[11px] text-cyan-600 dark:text-cyan-300 break-all select-all" x-text="link.url"></div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-500 dark:text-slate-400">
                            <span x-text="'Berlaku s/d: ' + formatDateTime(link.expires_at) + ' · Dilihat ' + link.views_count + 'x'"></span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" x-show="link.active"
                                        @click.prevent="copyText(link.url, 'Link pantau sementara disalin!')"
                                        class="px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-300 hover:bg-cyan-500/30 font-bold cursor-pointer">Salin</button>
                                <a x-show="link.active" :href="link.url" target="_blank" rel="noopener"
                                   class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 hover:bg-emerald-500/30 font-bold">Buka</a>
                                <button type="button" x-show="link.active"
                                        @click.prevent="revokeShareLink(link)"
                                        class="px-2 py-0.5 rounded bg-rose-500/20 text-rose-300 hover:bg-rose-500/30 font-bold cursor-pointer">Cabut</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- MODAL GENERATOR LAPORAN SITUASI UDARA (SITREP + BUKTI FOTO AI) --}}
    <div x-show="reportModalOpen" x-cloak
         class="fixed inset-0 z-50 bg-black/85 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
        <form @submit.prevent="submitReport()"
              class="w-full max-w-2xl hud-card hud-bracket rounded-2xl border border-emerald-500/45 p-5 space-y-4 max-h-[92vh] overflow-y-auto"
              @click.outside="reportModalOpen = false">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Buat Laporan Situasi Pemantauan Udara (SITREP)</h3>
                    <p class="text-xs font-mono text-emerald-400">Otomatis terisi data analisa AI — siap simpan ke arsip, Cetak/PDF A4, atau salin ke WhatsApp.</p>
                </div>
                <button type="button" @click.prevent="reportModalOpen = false" class="text-slate-400 hover:text-white font-mono text-xs cursor-pointer">✕</button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="sm:col-span-2">
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Judul Laporan *</label>
                    <input type="text" x-model="reportForm.title" required
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Unit Drone</label>
                    <select x-model="reportForm.drone_id" required
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white font-mono">
                        <template x-for="d in drones" :key="d.id">
                            <option :value="d.id" x-text="d.drone_code + ' · ' + d.name"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Klasifikasi Situasi *</label>
                    <select x-model="reportForm.situation_status"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white font-mono">
                        <option value="KONDUSIF">KONDUSIF (Normal / Sepi)</option>
                        <option value="RAMAI_TERKENDALI">RAMAI TERKENDALI</option>
                        <option value="SIAGA_PADAT">SIAGA KEPADATAN TINGGI</option>
                        <option value="DARURAT">DARURAT / PRIORITAS</option>
                    </select>
                </div>

                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Sektor / Lokasi Misi</label>
                    <input type="text" x-model="reportForm.sector_mission"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Pilot Lapangan</label>
                    <input type="text" x-model="reportForm.pilot_name"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white">
                </div>
            </div>

            {{-- AI Numbers Summary Bar --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-xs">
                <div class="rounded-lg border border-emerald-500/35 bg-emerald-500/10 p-2.5">
                    <div class="text-[10px] text-emerald-300">PUNCAK ORANG</div>
                    <input type="number" min="0" x-model.number="reportForm.people_peak"
                           class="w-full mt-0.5 bg-transparent font-bold text-base text-white focus:outline-none">
                </div>
                <div class="rounded-lg border border-cyan-500/35 bg-cyan-500/10 p-2.5">
                    <div class="text-[10px] text-cyan-300">KENDARAAN</div>
                    <input type="number" min="0" x-model.number="reportForm.vehicles_peak"
                           class="w-full mt-0.5 bg-transparent font-bold text-base text-white focus:outline-none">
                </div>
                <div class="rounded-lg border border-rose-500/35 bg-rose-500/10 p-2.5">
                    <div class="text-[10px] text-rose-300">ALERT RAMAI</div>
                    <input type="number" min="0" x-model.number="reportForm.crowd_alerts_count"
                           class="w-full mt-0.5 bg-transparent font-bold text-base text-white focus:outline-none">
                </div>
                <div class="rounded-lg border border-amber-500/35 bg-amber-500/10 p-2.5">
                    <div class="text-[10px] text-amber-300">HOTSPOT IR</div>
                    <input type="number" min="0" x-model.number="reportForm.hotspots_peak"
                           class="w-full mt-0.5 bg-transparent font-bold text-base text-white focus:outline-none">
                </div>
            </div>

            <div class="space-y-3 text-xs">
                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Uraian Situasi &amp; Analisa Sekitar *</label>
                    <textarea x-model="reportForm.summary_narrative" rows="4" required
                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white leading-relaxed"></textarea>
                </div>

                <div>
                    <label class="block font-mono text-[10px] uppercase text-slate-400 mb-1">Rekomendasi / Tindak Lanjut (Opsional)</label>
                    <textarea x-model="reportForm.recommendations" rows="2" placeholder="Misal: Siagakan personel di sisi utara, alihkan arus lalu lintas, lanjutkan pantauan udara..."
                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-slate-900 dark:text-white"></textarea>
                </div>

                {{-- Evidence Snapshots --}}
                <div class="space-y-2">
                    <div class="flex items-center justify-between font-mono text-[10px] text-slate-400">
                        <span>LAMPIRAN FOTO BUKTI AI (<span x-text="reportForm.snapshots.length"></span>/4)</span>
                        <button x-show="focusDrone" type="button" @click.prevent="captureEvidenceIntoReport()"
                                class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 font-bold cursor-pointer">
                            + Tangkap Foto Sekarang
                        </button>
                    </div>
                    <div x-show="reportForm.snapshots.length > 0" class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <template x-for="(img, idx) in reportForm.snapshots" :key="idx">
                            <div class="relative rounded-lg overflow-hidden border border-slate-700 bg-black aspect-video">
                                <img :src="img" class="w-full h-full object-cover" alt="Bukti">
                                <button type="button" @click.prevent="reportForm.snapshots.splice(idx, 1)"
                                        class="absolute top-1 right-1 px-1.5 py-0.5 rounded bg-rose-600/90 text-white font-mono text-[10px] cursor-pointer">✕</button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-800">
                <button type="button" @click.prevent="copyDraftReportWa()"
                        class="px-3.5 py-2 rounded-lg border border-emerald-500/50 bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 font-mono text-xs font-bold cursor-pointer">
                    Salin Format WA
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" @click.prevent="reportModalOpen = false"
                            class="px-4 py-2 rounded-lg border border-slate-700 text-slate-300 font-mono text-xs cursor-pointer">Batal</button>
                    <button type="submit" :disabled="savingReport"
                            class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-mono text-xs font-bold cursor-pointer disabled:opacity-60"
                            x-text="savingReport ? 'Menyimpan...' : 'Simpan & Buka PDF'"></button>
                </div>
            </div>
        </form>
    </div>

    {{-- MODAL GALERI & PREVIEW HASIL REKAMAN VIDEO LIVE DRONE --}}
    <div x-show="clipGalleryOpen" x-cloak
         class="fixed inset-0 z-[60] bg-black/85 backdrop-blur-md flex items-center justify-center p-2 sm:p-6">
        <div class="w-full max-w-4xl hud-card hud-bracket rounded-2xl border border-rose-500/40 overflow-hidden flex flex-col max-h-[92vh]"
             @click.outside="clipGalleryOpen = false">
            <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm sm:text-base font-bold text-white flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                        Hasil Rekaman Video Live Drone
                    </h3>
                    <p class="text-[11px] font-mono text-slate-400">Preview ulang atau download video hasil rekaman sesi ini langsung ke perangkat Anda.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" x-show="recordedClips.length > 0"
                            @click.prevent="clearAllRecordedClips()"
                            class="px-2.5 py-1.5 rounded-lg border border-rose-500/50 text-rose-300 hover:bg-rose-500/15 font-mono text-[11px] font-bold cursor-pointer">
                        Bersihkan Semua
                    </button>
                    <button type="button" @click.prevent="clipGalleryOpen = false"
                            class="px-3 py-1.5 rounded-lg border border-slate-700 hover:border-amber-400 text-slate-200 font-mono text-xs cursor-pointer">
                        Tutup (Esc)
                    </button>
                </div>
            </div>

            <div class="p-4 overflow-y-auto space-y-4">
                <template x-if="recordedClips.length === 0">
                    <div class="rounded-xl border border-dashed border-slate-700 p-8 text-center font-mono text-xs text-slate-400">
                        Belum ada video yang direkam pada sesi ini. Klik tombol <strong class="text-rose-300">● VIDEO</strong> pada kartu drone live atau <strong class="text-rose-300">Ambil Video</strong> pada mode Fokus untuk mulai merekam.
                    </div>
                </template>

                <template x-if="previewClip">
                    <div class="rounded-xl border border-slate-800 bg-black overflow-hidden">
                        <video :src="previewClip.url" controls playsinline class="w-full max-h-[42vh] bg-black"></video>
                        <div class="px-3 py-2 bg-slate-950 border-t border-slate-800 flex flex-wrap items-center justify-between gap-2 font-mono text-[11px]">
                            <div class="min-w-0">
                                <span class="text-amber-300 font-bold" x-text="previewClip.droneCode"></span>
                                <span class="text-slate-300 truncate ml-1" x-text="previewClip.filename"></span>
                                <span class="text-slate-500 ml-1" x-text="'(' + previewClip.durationLabel + ' · ' + previewClip.sizeLabel + ')'"></span>
                            </div>
                            <button type="button" @click.prevent="downloadRecordedClip(previewClip)"
                                    class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">
                                Download Video Ini
                            </button>
                        </div>
                    </div>
                </template>

                <div x-show="recordedClips.length > 0" class="space-y-2">
                    <template x-for="clip in recordedClips" :key="clip.id">
                        <div class="rounded-xl border px-3 py-2.5 flex flex-wrap items-center justify-between gap-2 font-mono text-xs transition-colors"
                             :class="previewClip && previewClip.id === clip.id ? 'border-cyan-500/60 bg-cyan-500/10' : 'border-slate-800 bg-slate-950/70'">
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/20 border border-amber-500/40 text-amber-300 text-[10px] font-bold" x-text="clip.droneCode"></span>
                                    <span class="text-white font-bold truncate" x-text="clip.filename"></span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-800 text-cyan-300 text-[10px]" x-text="clip.ext.toUpperCase()"></span>
                                    <span x-show="clip.includeOverlay" class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-300 text-[10px]">Watermark+AI</span>
                                </div>
                                <div class="text-[11px] text-slate-400"
                                     x-text="'Durasi: ' + clip.durationLabel + ' · Ukuran: ' + clip.sizeLabel + ' · ' + clip.createdAt"></div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button" @click.prevent="previewClip = clip"
                                        class="px-2.5 py-1 rounded-lg border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-200 font-bold text-[11px] cursor-pointer">
                                    Putar
                                </button>
                                <button type="button" @click.prevent="downloadRecordedClip(clip)"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[11px] cursor-pointer">
                                    Download
                                </button>
                                <button type="button" @click.prevent="removeRecordedClip(clip.id)"
                                        class="px-2 py-1 rounded-lg border border-rose-500/40 text-rose-400 hover:bg-rose-500/15 text-[11px] cursor-pointer">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function buildDroneSnapshotCanvas(videoEl, drone, aiCanvasEl = null, aiSummary = '') {
    if (!videoEl || videoEl.readyState < 2) {
        return null;
    }
    const vw = videoEl.videoWidth || 1280;
    const vh = videoEl.videoHeight || 720;
    const hasAiOverlay = Boolean(aiCanvasEl && aiCanvasEl.width > 0 && aiCanvasEl.height > 0);
    const w = hasAiOverlay ? Math.max(1280, aiCanvasEl.width) : vw;
    const h = hasAiOverlay ? Math.round(w * (aiCanvasEl.height / aiCanvasEl.width)) : vh;

    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');

    if (hasAiOverlay) {
        const scale = Math.max(w / vw, h / vh);
        const drawW = vw * scale;
        const drawH = vh * scale;
        const dx = (w - drawW) / 2;
        const dy = (h - drawH) / 2;
        ctx.fillStyle = '#000000';
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(videoEl, dx, dy, drawW, drawH);
        ctx.drawImage(aiCanvasEl, 0, 0, w, h);
    } else {
        ctx.drawImage(videoEl, 0, 0, w, h);
    }

    const barH = Math.max(50, Math.round(h * 0.09));
    ctx.fillStyle = 'rgba(5, 8, 15, 0.84)';
    ctx.fillRect(0, h - barH, w, barH);
    ctx.fillStyle = '#F59E0B';
    ctx.fillRect(0, h - barH, 6, barH);

    const titleSize = Math.max(13, Math.round(h * 0.023));
    const subSize = Math.max(11, titleSize - 2);
    ctx.font = `bold ${titleSize}px monospace`;
    ctx.fillStyle = '#FFFFFF';
    const title = `${drone.drone_code || 'DRN'} · ${drone.name || 'Live Drone'}${drone.sector_mission ? ' · ' + drone.sector_mission : ''}`;
    ctx.fillText(title, 18, h - Math.round(barH * 0.50));

    ctx.font = `${subSize}px monospace`;
    ctx.fillStyle = '#67E8F9';
    const nowStr = new Date().toLocaleString('id-ID', { hour12: false }) + ' WIB';
    const pilotStr = drone.pilot_name ? ` · Pilot: ${drone.pilot_name}` : '';
    const coordStr = (drone.latitude != null && drone.longitude != null)
        ? ` · ${Number(drone.latitude).toFixed(5)}, ${Number(drone.longitude).toFixed(5)}`
        : '';
    ctx.fillText(`${nowStr}${pilotStr}${coordStr} · MONITORBOS AERIAL OPS`, 18, h - Math.round(barH * 0.16));

    if (aiSummary) {
        ctx.font = `bold ${subSize}px monospace`;
        const aiText = aiSummary;
        const tw = ctx.measureText(aiText).width;
        const badgeW = tw + 18;
        const badgeH = Math.round(barH * 0.56);
        const bx = w - badgeW - 14;
        const by = h - Math.round((barH + badgeH) / 2);
        ctx.fillStyle = 'rgba(16, 185, 129, 0.22)';
        ctx.fillRect(bx, by, badgeW, badgeH);
        ctx.strokeStyle = '#10B981';
        ctx.lineWidth = 1.5;
        ctx.strokeRect(bx, by, badgeW, badgeH);
        ctx.fillStyle = '#6EE7B7';
        ctx.fillText(aiText, bx + 9, by + Math.round(badgeH * 0.68));
    }

    return canvas;
}

function captureDroneSnapshot(videoEl, drone, aiCanvasEl = null, aiSummary = '') {
    const canvas = buildDroneSnapshotCanvas(videoEl, drone, aiCanvasEl, aiSummary);
    if (!canvas) return false;
    const a = document.createElement('a');
    a.href = canvas.toDataURL('image/png');
    a.download = `SNAPSHOT_${aiSummary ? 'AI_' : ''}${drone.drone_code || 'DRONE'}_${Date.now()}.png`;
    a.click();
    return true;
}

function captureDroneSnapshotJpeg(videoEl, drone, aiCanvasEl = null, aiSummary = '') {
    const canvas = buildDroneSnapshotCanvas(videoEl, drone, aiCanvasEl, aiSummary);
    if (!canvas) return null;
    return canvas.toDataURL('image/jpeg', 0.82);
}

function formatVideoClock(totalSeconds) {
    const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const m = String(Math.floor(sec / 60)).padStart(2, '0');
    const s = String(sec % 60).padStart(2, '0');
    return `${m}:${s}`;
}

function formatVideoBytes(bytes) {
    const b = Math.max(0, Number(bytes) || 0);
    if (b >= 1024 * 1024) {
        return (b / (1024 * 1024)).toFixed(1) + ' MB';
    }
    if (b >= 1024) {
        return Math.round(b / 1024) + ' KB';
    }
    return b + ' B';
}

function detectBestDroneVideoFormat(preferred = 'auto') {
    const mp4Candidates = [
        'video/mp4;codecs=avc1.42E01E,mp4a.40.2',
        'video/mp4;codecs=avc1.640028,mp4a.40.2',
        'video/mp4;codecs=avc1',
        'video/mp4',
    ];
    const webmCandidates = [
        'video/webm;codecs=vp9,opus',
        'video/webm;codecs=vp9',
        'video/webm;codecs=vp8,opus',
        'video/webm;codecs=vp8',
        'video/webm',
    ];
    const ordered = preferred === 'webm'
        ? [...webmCandidates, ...mp4Candidates]
        : [...mp4Candidates, ...webmCandidates];

    if (typeof MediaRecorder !== 'undefined' && typeof MediaRecorder.isTypeSupported === 'function') {
        for (const mime of ordered) {
            if (MediaRecorder.isTypeSupported(mime)) {
                const isMp4 = mime.startsWith('video/mp4');
                return { mimeType: mime, ext: isMp4 ? 'mp4' : 'webm', label: isMp4 ? 'MP4 (H.264)' : 'WebM (VP9/VP8)', isMp4 };
            }
        }
    }
    return { mimeType: 'video/webm', ext: 'webm', label: 'WebM', isMp4: false };
}

function triggerBrowserVideoDownload(url, filename) {
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}

function createDroneLiveRecorder({
    videoEl,
    drone,
    aiCanvasEl = null,
    getAiSummary = null,
    includeOverlay = true,
    preferredFormat = 'auto',
    bitrateMbps = 3.5,
    maxSeconds = 0,
    onTick = null,
    onFinish = null,
    onError = null,
}) {
    if (typeof MediaRecorder === 'undefined') {
        if (onError) onError('Browser Anda belum mendukung fitur rekam video MediaRecorder.');
        return null;
    }
    if (!videoEl || videoEl.readyState < 2) {
        if (onError) onError('Video live stream belum aktif untuk direkam.');
        return null;
    }

    const format = detectBestDroneVideoFormat(preferredFormat);
    const hardLimitSec = maxSeconds > 0 ? maxSeconds : 600;
    const chunks = [];
    let bytesRecorded = 0;
    let drawTimer = null;
    let tickTimer = null;
    let stopped = false;
    let streamToRecord = null;
    let ownCaptureTracks = [];
    const startedAtMs = Date.now();

    const extractAudioTracks = () => {
        try {
            if (videoEl.srcObject && typeof videoEl.srcObject.getAudioTracks === 'function') {
                return videoEl.srcObject.getAudioTracks().filter((t) => t.readyState === 'live');
            }
            const capFn = videoEl.captureStream || videoEl.mozCaptureStream;
            if (typeof capFn === 'function') {
                const cap = capFn.call(videoEl);
                return cap.getAudioTracks().filter((t) => t.readyState === 'live');
            }
        } catch (_) {}
        return [];
    };

    const buildCanvasStream = (withOverlay) => {
        const vw = videoEl.videoWidth || 1280;
        const vh = videoEl.videoHeight || 720;
        const scale = vw > 1920 ? (1920 / vw) : 1;
        const w = Math.max(640, Math.round(vw * scale));
        const h = Math.max(360, Math.round(vh * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');

        const drawFrame = () => {
            if (stopped || !videoEl || videoEl.readyState < 2) return;
            try {
                ctx.drawImage(videoEl, 0, 0, w, h);
                if (withOverlay) {
                    if (aiCanvasEl && aiCanvasEl.width > 0 && aiCanvasEl.height > 0) {
                        ctx.drawImage(aiCanvasEl, 0, 0, w, h);
                    }
                    const barH = Math.max(34, Math.round(h * 0.055));
                    ctx.fillStyle = 'rgba(5, 8, 15, 0.78)';
                    ctx.fillRect(0, h - barH, w, barH);
                    ctx.fillStyle = '#F43F5E';
                    ctx.fillRect(0, h - barH, 5, barH);

                    const fontSize = Math.max(12, Math.round(h * 0.02));
                    ctx.font = `bold ${fontSize}px monospace`;
                    ctx.fillStyle = '#F8FAFC';
                    const ts = new Date().toLocaleString('id-ID', { hour12: false }) + ' WIB';
                    const aiSum = typeof getAiSummary === 'function' ? (getAiSummary() || '') : '';
                    const leftText = `${drone?.drone_code || 'DRONE'} · ${drone?.name || 'Live Drone'} · ${ts}${aiSum ? ' · ' + aiSum : ''}`;
                    ctx.fillText(leftText, 14, h - Math.round(barH * 0.32));

                    // Subtle top-right REC indicator
                    ctx.fillStyle = 'rgba(225, 29, 72, 0.88)';
                    ctx.fillRect(w - 118, 14, 104, 24);
                    ctx.fillStyle = '#FFFFFF';
                    ctx.font = 'bold 12px monospace';
                    ctx.fillText('● REC LIVE', w - 108, 30);
                }
            } catch (_) {}
        };

        drawFrame();
        drawTimer = setInterval(drawFrame, 33);
        const canvasStream = canvas.captureStream(30);
        ownCaptureTracks = canvasStream.getTracks();
        const combined = new MediaStream([...canvasStream.getVideoTracks()]);
        extractAudioTracks().forEach((track) => {
            try { combined.addTrack(track); } catch (_) {}
        });
        return combined;
    };

    if (!includeOverlay) {
        try {
            if (videoEl.srcObject && typeof videoEl.srcObject.getVideoTracks === 'function' && videoEl.srcObject.getVideoTracks().length > 0) {
                streamToRecord = videoEl.srcObject;
            } else {
                const capFn = videoEl.captureStream || videoEl.mozCaptureStream;
                if (typeof capFn === 'function') {
                    const direct = capFn.call(videoEl);
                    if (direct.getVideoTracks().length > 0) {
                        streamToRecord = direct;
                    }
                }
            }
        } catch (_) {
            streamToRecord = null;
        }
    }

    if (!streamToRecord) {
        streamToRecord = buildCanvasStream(includeOverlay);
    }

    let recorder = null;
    const bps = Math.round((Number(bitrateMbps) || 3.5) * 1_000_000);
    try {
        recorder = new MediaRecorder(streamToRecord, {
            mimeType: format.mimeType,
            videoBitsPerSecond: bps,
        });
    } catch (_) {
        try {
            recorder = new MediaRecorder(streamToRecord, { mimeType: format.mimeType });
        } catch (_) {
            try {
                recorder = new MediaRecorder(streamToRecord);
            } catch (err) {
                clearInterval(drawTimer);
                ownCaptureTracks.forEach((t) => { try { t.stop(); } catch (_) {} });
                if (onError) onError('Gagal memulai perekaman video: ' + (err?.message || 'stream tidak mendukung'));
                return null;
            }
        }
    }

    const cleanup = () => {
        clearInterval(drawTimer);
        clearInterval(tickTimer);
        drawTimer = null;
        tickTimer = null;
        ownCaptureTracks.forEach((t) => { try { t.stop(); } catch (_) {} });
        ownCaptureTracks = [];
    };

    recorder.ondataavailable = (e) => {
        if (e.data && e.data.size > 0) {
            chunks.push(e.data);
            bytesRecorded += e.data.size;
        }
    };

    recorder.onerror = () => {
        stopped = true;
        cleanup();
        if (onError) onError('Terjadi gangguan saat merekam live stream drone.');
    };

    recorder.onstop = () => {
        stopped = true;
        cleanup();
        const elapsedSec = Math.max(1, Math.round((Date.now() - startedAtMs) / 1000));
        const actualMime = recorder.mimeType || format.mimeType || 'video/webm';
        const actualExt = actualMime.includes('mp4') ? 'mp4' : format.ext;
        const blob = new Blob(chunks, { type: actualMime });
        if (blob.size === 0) {
            if (onError) onError('Rekaman terlalu singkat atau frame video kosong.');
            return;
        }
        const now = new Date();
        const stamp = [
            now.getFullYear(),
            String(now.getMonth() + 1).padStart(2, '0'),
            String(now.getDate()).padStart(2, '0'),
            '_',
            String(now.getHours()).padStart(2, '0'),
            String(now.getMinutes()).padStart(2, '0'),
            String(now.getSeconds()).padStart(2, '0'),
        ].join('');
        const safeCode = String(drone?.drone_code || 'DRONE').replace(/[^A-Za-z0-9_-]/g, '');
        const filename = `VIDEO_${safeCode}_${stamp}.${actualExt}`;
        const url = URL.createObjectURL(blob);
        triggerBrowserVideoDownload(url, filename);

        const clip = {
            id: `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
            filename,
            droneCode: drone?.drone_code || 'DRONE',
            droneName: drone?.name || 'Live Drone',
            durationSec: elapsedSec,
            durationLabel: formatVideoClock(elapsedSec),
            sizeBytes: blob.size,
            sizeLabel: formatVideoBytes(blob.size),
            ext: actualExt,
            mimeType: actualMime,
            includeOverlay,
            url,
            createdAt: now.toLocaleTimeString('id-ID', { hour12: false }) + ' WIB',
        };
        if (onFinish) onFinish(clip);
    };

    const emitTick = () => {
        const elapsedSec = Math.floor((Date.now() - startedAtMs) / 1000);
        const remaining = maxSeconds > 0 ? Math.max(0, maxSeconds - elapsedSec) : 0;
        if (onTick) {
            onTick({
                elapsedSec,
                elapsedLabel: formatVideoClock(elapsedSec),
                remainingSec: remaining,
                sizeBytes: bytesRecorded,
                sizeLabel: formatVideoBytes(bytesRecorded),
                formatLabel: format.label,
            });
        }
        if (elapsedSec >= hardLimitSec && !stopped) {
            stop();
        }
    };

    const stop = () => {
        if (stopped) return;
        stopped = true;
        clearInterval(tickTimer);
        tickTimer = null;
        try {
            if (recorder && recorder.state !== 'inactive') {
                recorder.stop();
            }
        } catch (_) {
            cleanup();
        }
    };

    recorder.start(1000);
    emitTick();
    tickTimer = setInterval(emitTick, 500);

    return { stop, format };
}

function escapeDroneHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

async function connectWhepStream(whepTargetUrl, videoEl, onDisconnect) {
    if (!whepTargetUrl || typeof RTCPeerConnection === 'undefined' || !videoEl) {
        return { ok: false, reason: 'unsupported' };
    }

    const whepUrl = /\/whep(?:$|\?)/i.test(whepTargetUrl)
        ? whepTargetUrl
        : whepTargetUrl.replace(/\/+$/, '') + '/whep';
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
        statsTimer: null,
        durationTimer: null,
        retryTimer: null,
        retryAttempt: 0,
        liveStartedMs: null,
        liveDuration: '00:00:00',
        telemetry: { resolution: '', fps: 0, rttMs: null },
        aiEnabled: false,
        aiMode: 'object',
        aiRunner: null,
        aiStats: { loading: false, ready: false, totalObjects: 0, people: 0, vehicles: 0, cars: 0, motorcycles: 0, heavyVehicles: 0, others: 0, hotspots: 0, hotspotAreaPct: 0, crowdAlert: false, lockedTarget: null, summaryText: '' },
        streamState: 'standby',
        preferWebRtc: true,
        cardVideoMenuOpen: false,
        cardRecording: false,
        cardRecElapsed: '00:00',
        cardRecCountdown: 0,
        cardRecSize: '0 KB',
        cardRecIncludeOverlay: true,
        cardRecorder: null,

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

        startTelemetry(video) {
            clearInterval(this.statsTimer);
            clearInterval(this.durationTimer);
            const parsedStart = this.drone.last_live_at ? Date.parse(this.drone.last_live_at) : NaN;
            this.liveStartedMs = Number.isFinite(parsedStart) ? parsedStart : Date.now();
            const updateDuration = () => {
                const sec = Math.max(0, Math.floor((Date.now() - this.liveStartedMs) / 1000));
                const h = String(Math.floor(sec / 3600)).padStart(2, '0');
                const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
                const s = String(sec % 60).padStart(2, '0');
                this.liveDuration = `${h}:${m}:${s}`;
            };
            updateDuration();
            this.durationTimer = setInterval(updateDuration, 1000);

            this.statsTimer = setInterval(async () => {
                if (video && video.videoWidth > 0 && video.videoHeight > 0) {
                    this.telemetry.resolution = `${video.videoWidth}x${video.videoHeight}`;
                }
                if (this.pc) {
                    try {
                        const stats = await this.pc.getStats();
                        stats.forEach((report) => {
                            if (report.type === 'inbound-rtp' && report.kind === 'video' && typeof report.framesPerSecond === 'number') {
                                this.telemetry.fps = Math.round(report.framesPerSecond);
                            }
                            if (report.type === 'candidate-pair' && report.state === 'succeeded' && typeof report.currentRoundTripTime === 'number') {
                                this.telemetry.rttMs = Math.round(report.currentRoundTripTime * 1000);
                            }
                        });
                    } catch (_) {}
                }
            }, 1500);
        },

        captureCardSnapshot() {
            const ok = captureDroneSnapshot(
                this.$refs.videoEl,
                this.drone,
                this.aiEnabled ? this.$refs.aiCanvasEl : null,
                this.aiEnabled ? this.aiStats.summaryText : ''
            );
            if (!ok) {
                this.$dispatch('drone-toast', { message: 'Video belum siap untuk diambil foto.', type: 'error' });
            }
        },

        startCardRecording(maxSeconds = 0) {
            if (this.cardRecording) return;
            this.cardVideoMenuOpen = false;
            const rec = createDroneLiveRecorder({
                videoEl: this.$refs.videoEl,
                drone: this.drone,
                aiCanvasEl: this.aiEnabled ? this.$refs.aiCanvasEl : null,
                getAiSummary: () => (this.aiEnabled ? this.aiStats.summaryText : ''),
                includeOverlay: this.cardRecIncludeOverlay,
                preferredFormat: 'auto',
                bitrateMbps: 3.5,
                maxSeconds,
                onTick: (info) => {
                    this.cardRecElapsed = info.elapsedLabel;
                    this.cardRecCountdown = info.remainingSec;
                    this.cardRecSize = info.sizeLabel;
                },
                onFinish: (clip) => {
                    this.cardRecording = false;
                    this.cardRecorder = null;
                    this.cardRecCountdown = 0;
                    this.$dispatch('drone-clip-recorded', clip);
                },
                onError: (msg) => {
                    this.cardRecording = false;
                    this.cardRecorder = null;
                    this.cardRecCountdown = 0;
                    this.$dispatch('drone-toast', { message: msg, type: 'error' });
                },
            });
            if (rec) {
                this.cardRecorder = rec;
                this.cardRecording = true;
                this.cardRecCountdown = maxSeconds;
                this.cardRecElapsed = '00:00';
                this.cardRecSize = '0 KB';
                this.$dispatch('drone-toast', {
                    message: maxSeconds > 0
                        ? `Merekam klip ${maxSeconds} detik dari ${this.drone.drone_code}...`
                        : `Merekam live stream ${this.drone.drone_code}... Klik ■ STOP untuk download.`,
                    type: 'success',
                });
            }
        },

        stopCardRecording() {
            if (this.cardRecorder) {
                this.cardRecorder.stop();
            }
        },

        async toggleAi() {
            if (this.aiEnabled) {
                this.stopAi();
                return;
            }
            if (!window.DroneAiVision || !this.$refs.videoEl || !this.$refs.aiCanvasEl) return;
            this.aiEnabled = true;
            this.aiRunner = new window.DroneAiVision.DroneAiRunner(
                this.$refs.videoEl,
                this.$refs.aiCanvasEl,
                (stats) => { this.aiStats = stats; }
            );
            this.aiRunner.setConfig({ mode: this.aiMode, engine: 'yolo', scanMode: 'standard', filter: 'all', minScore: 0.25, aerialFilter: true, crowdThreshold: 15, soundEnabled: true });
            await this.aiRunner.start();
        },

        async switchAiMode() {
            this.aiMode = this.aiMode === 'object' ? 'thermal' : 'object';
            if (this.aiRunner) {
                this.aiRunner.setConfig({ mode: this.aiMode });
                if (this.aiMode === 'object' && !this.aiStats.ready) {
                    await this.aiRunner.start();
                }
            }
        },

        stopAi() {
            this.aiEnabled = false;
            if (this.aiRunner) {
                this.aiRunner.stop();
                this.aiRunner = null;
            }
        },

        lockCardAtClick(event) {
            if (!this.aiRunner) return;
            this.aiRunner.lockAtClientPoint(event.clientX, event.clientY);
        },

        unlockCardTarget() {
            if (!this.aiRunner) return;
            this.aiRunner.unlockTarget();
        },

        toggleLowLatency() {
            this.preferWebRtc = !this.preferWebRtc;
            this.destroyPlayer();
            if (this.drone.status === 'Live' || this.streamState === 'live') {
                this.$nextTick(() => this.attachStream());
            }
        },

        destroyPlayer() {
            if (this.cardRecording && this.cardRecorder) {
                this.cardRecorder.stop();
            }
            this.cardVideoMenuOpen = false;
            this.stopAi();
            clearTimeout(this.retryTimer);
            this.retryTimer = null;
            clearInterval(this.statsTimer);
            clearInterval(this.durationTimer);
            this.statsTimer = null;
            this.durationTimer = null;
            this.telemetry = { resolution: '', fps: 0, rttMs: null };
            this.liveDuration = '00:00:00';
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

        scheduleAutoReconnect() {
            if (this.drone.status !== 'Live' || this.retryAttempt >= 5) {
                this.destroyPlayer();
                this.streamState = 'standby';
                return;
            }
            this.retryAttempt += 1;
            const delayMs = Math.min(6000, this.retryAttempt * 2000);
            this.destroyPlayer();
            this.streamState = 'connecting';
            this.retryTimer = setTimeout(() => {
                if (this.drone.status === 'Live') {
                    this.attachStream();
                } else {
                    this.streamState = 'standby';
                }
            }, delayMs);
        },

        reconnect() {
            this.retryAttempt = 0;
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

            const whepEndpoint = this.drone.webrtc_whep_url || this.drone.webrtc_playback_url;
            if (this.drone.stream_mode === 'RTMP_INGEST' && this.preferWebRtc && whepEndpoint) {
                const result = await connectWhepStream(
                    whepEndpoint,
                    video,
                    (hadVideo) => {
                        if (!hadVideo && this.drone.status === 'Live') {
                            this.preferWebRtc = false;
                            this.attachHls();
                        } else if (hadVideo && this.drone.status === 'Live') {
                            this.scheduleAutoReconnect();
                        } else {
                            this.destroyPlayer();
                            this.streamState = 'standby';
                        }
                    }
                );

                if (result.ok) {
                    this.pc = result.pc;
                    this.retryAttempt = 0;
                    this.streamState = 'live';
                    this.startTelemetry(video);
                    return;
                }

                if (result.reason === 'not_live') {
                    this.retryAttempt = 0;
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
                    this.startTelemetry(video);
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
                    this.startTelemetry(video);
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
        mobileMenuOpen: false,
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
        focusStatsTimer: null,
        focusTelemetry: { resolution: '', fps: 0, rttMs: null },
        focusMode: 'webrtc',
        focusAiEnabled: false,
        focusAiRunner: null,
        focusAiConfig: { mode: 'object', engine: 'yolo', scanMode: 'aerial_2x2', filter: 'all', minScore: 0.25, aerialFilter: true, crowdThreshold: 15, soundEnabled: true },
        focusAiStats: { loading: false, loadingText: '', ready: false, engine: 'yolo', backend: '', modelLabel: '', totalObjects: 0, totalObjectsPeak: 0, people: 0, peoplePeak: 0, peopleAvg: 0, vehicles: 0, vehiclesPeak: 0, cars: 0, motorcycles: 0, heavyVehicles: 0, others: 0, hotspots: 0, hotspotsPeak: 0, hotspotAreaPct: 0, crowdAlert: false, crowdAlertsCount: 0, lockedTarget: null, durationSeconds: 0, inferenceMs: 0, summaryText: '' },
        stagedSnapshots: [],
        droneReports: [],
        reportsLoading: false,
        reportModalOpen: false,
        savingReport: false,
        reportForm: {
            drone_id: '',
            title: '',
            situation_status: 'KONDUSIF',
            sector_mission: '',
            pilot_name: '',
            people_current: 0,
            people_peak: 0,
            people_avg: 0,
            vehicles_current: 0,
            vehicles_peak: 0,
            hotspots_peak: 0,
            crowd_alerts_count: 0,
            ai_mode: 'object',
            monitoring_duration_seconds: 0,
            summary_narrative: '',
            recommendations: '',
            snapshots: [],
        },
        tvWallMode: false,
        tvWallLiveOnly: true,
        syncingLive: false,
        videoMenuOpen: false,
        recordingClip: false,
        clipCountdown: 0,
        clipTargetSeconds: 0,
        clipElapsed: '00:00',
        clipSizeLabel: '0 KB',
        clipFormatLabel: 'MP4',
        focusRecorder: null,
        videoRecConfig: {
            format: 'auto',
            bitrateMbps: 3.5,
            includeOverlay: true,
        },
        recordedClips: [],
        clipGalleryOpen: false,
        previewClip: null,
        droneLogs: [],
        logsLoading: false,
        logTypeFilter: '',
        incidentModalOpen: false,
        savingIncident: false,
        incidentForm: { drone_id: '', severity: 'info', sector_mission: '', note: '' },
        shareModalDrone: null,
        shareLinks: [],
        creatingShare: false,
        shareForm: { label: '', expires_in_minutes: 120 },
        mapInstance: null,
        mapTileLayer: null,
        mapMarkersLayer: null,
        mapMarkerRefs: {},
        mapTrailCoords: {},
        mapTrailLines: {},
        mapHasFittedBounds: false,
        mapLayer: 'dark',
        form: {
            drone_code: '',
            name: '',
            drone_model: '',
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
                if (e.key === 'Escape') {
                    if (this.clipGalleryOpen) {
                        this.clipGalleryOpen = false;
                    } else if (this.focusDrone) {
                        this.closeFocus();
                    } else if (this.tvWallMode) {
                        this.exitTvWall();
                    }
                } else if ((e.key === 'u' || e.key === 'U') && this.focusDrone && this.focusAiEnabled && this.focusAiStats.lockedTarget) {
                    const tag = (e.target?.tagName || '').toUpperCase();
                    if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
                        this.unlockFocusTarget();
                    }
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
                        existing.latitude = updated.latitude;
                        existing.longitude = updated.longitude;
                        existing.altitude_m = updated.altitude_m;
                        existing.heading_deg = updated.heading_deg;
                        existing.speed_kmh = updated.speed_kmh;
                        existing.battery_pct = updated.battery_pct;
                        existing.gps_updated_at = updated.gps_updated_at;
                        if (updated.webrtc_whep_url) {
                            existing.webrtc_whep_url = updated.webrtc_whep_url;
                        }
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

                if (this.activeTab === 'map') {
                    this.$nextTick(() => this.renderMapMarkers(false));
                }
                if (json.changed && this.activeTab === 'logs') {
                    this.fetchLogs();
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
            } else if (tab === 'logs') {
                this.fetchLogs();
            } else if (tab === 'reports') {
                this.fetchReports();
            }
        },

        async fetchReports() {
            this.reportsLoading = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/drone-reports`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                this.droneReports = json.data || [];
            } catch (_) {
                this.showToast('Gagal memuat daftar laporan situasi.', 'error');
            } finally {
                this.reportsLoading = false;
            }
        },

        stageFocusEvidence() {
            if (!this.focusDrone || !this.$refs.focusVideoEl) return;
            if (this.stagedSnapshots.length >= 4) {
                this.showToast('Maksimal 4 foto bukti per laporan.', 'error');
                return;
            }
            const dataUrl = captureDroneSnapshotJpeg(
                this.$refs.focusVideoEl,
                this.focusDrone,
                this.focusAiEnabled ? this.$refs.focusAiCanvasEl : null,
                this.focusAiEnabled ? this.focusAiStats.summaryText : ''
            );
            if (dataUrl) {
                this.stagedSnapshots.push(dataUrl);
                this.showToast(`Foto bukti #${this.stagedSnapshots.length} dilampirkan ke sesi laporan.`);
            } else {
                this.showToast('Video belum siap untuk ditangkap.', 'error');
            }
        },

        captureEvidenceIntoReport() {
            if (!this.focusDrone || !this.$refs.focusVideoEl) return;
            if (this.reportForm.snapshots.length >= 4) {
                this.showToast('Maksimal 4 foto bukti per laporan.', 'error');
                return;
            }
            const dataUrl = captureDroneSnapshotJpeg(
                this.$refs.focusVideoEl,
                this.focusDrone,
                this.focusAiEnabled ? this.$refs.focusAiCanvasEl : null,
                this.focusAiEnabled ? this.focusAiStats.summaryText : ''
            );
            if (dataUrl) {
                this.reportForm.snapshots.push(dataUrl);
                this.showToast('Foto bukti terbaru ditambahkan ke laporan.');
            }
        },

        openReportModal(drone, fromFocus = false) {
            const target = drone || this.drones[0];
            if (!target) return;

            const stats = fromFocus ? this.focusAiStats : { people: 0, peoplePeak: 0, peopleAvg: 0, vehicles: 0, vehiclesPeak: 0, hotspotsPeak: 0, crowdAlertsCount: 0, durationSeconds: 0 };
            const peakPeople = Math.max(Number(stats.peoplePeak || 0), Number(stats.people || 0));
            const peakVehicles = Math.max(Number(stats.vehiclesPeak || 0), Number(stats.vehicles || 0));
            const avgPeople = Number(stats.peopleAvg || stats.people || 0);
            const alerts = Number(stats.crowdAlertsCount || 0);
            const hotspots = Number(stats.hotspotsPeak || 0);
            const durationSec = Number(stats.durationSeconds || 0);

            let suggestedStatus = 'KONDUSIF';
            if (peakPeople >= 30 || alerts >= 2) suggestedStatus = 'SIAGA_PADAT';
            else if (peakPeople >= 10 || alerts >= 1) suggestedStatus = 'RAMAI_TERKENDALI';

            const nowWib = new Date().toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) + ' WIB';
            const sectorLabel = target.sector_mission || 'area penugasan';
            const statusDesc = suggestedStatus === 'SIAGA_PADAT'
                ? 'kepadatan tinggi dan memerlukan pengawasan intensif'
                : (suggestedStatus === 'RAMAI_TERKENDALI' ? 'ramai namun masih dalam kondisi terkendali' : 'kondusif dan aman terkendali');

            const draftNarrative = `Berdasarkan hasil pemantauan udara menggunakan ${target.drone_code} (${target.drone_model || 'Drone'}) di sektor ${sectorLabel} pada ${nowWib}, terpantau aktivitas sekitar dengan puncak sebanyak ${peakPeople} orang (rata-rata ${avgPeople} orang) dan ${peakVehicles} kendaraan.${alerts > 0 ? ` Peringatan kepadatan keramaian terpicu sebanyak ${alerts} kali.` : ''}${hotspots > 0 ? ` Deteksi thermal mencatat hingga ${hotspots} titik panas menonjol.` : ''} Secara visual, situasi lapangan terpantau ${statusDesc}.`;

            const snapshots = fromFocus ? [...this.stagedSnapshots] : [];
            if (fromFocus && snapshots.length === 0 && this.$refs.focusVideoEl && this.$refs.focusVideoEl.readyState >= 2) {
                const autoSnap = captureDroneSnapshotJpeg(
                    this.$refs.focusVideoEl,
                    target,
                    this.focusAiEnabled ? this.$refs.focusAiCanvasEl : null,
                    this.focusAiEnabled ? this.focusAiStats.summaryText : ''
                );
                if (autoSnap) snapshots.push(autoSnap);
            }

            this.reportForm = {
                drone_id: target.id,
                title: `Pemantauan Udara — ${target.sector_mission || target.name}`,
                situation_status: suggestedStatus,
                sector_mission: target.sector_mission || '',
                pilot_name: target.pilot_name || '',
                people_current: Number(stats.people || 0),
                people_peak: peakPeople,
                people_avg: avgPeople,
                vehicles_current: Number(stats.vehicles || 0),
                vehicles_peak: peakVehicles,
                hotspots_peak: hotspots,
                crowd_alerts_count: alerts,
                ai_mode: this.focusAiConfig.mode || 'object',
                monitoring_duration_seconds: durationSec,
                summary_narrative: draftNarrative,
                recommendations: suggestedStatus === 'SIAGA_PADAT'
                    ? 'Lanjutkan pemantauan udara intensif dan koordinasikan pengamanan/pengaturan arus di sekitar titik kerumunan.'
                    : 'Pemantauan udara tetap dilanjutkan secara berkala hingga kegiatan selesai.',
                snapshots,
            };
            this.reportModalOpen = true;
        },

        buildWaSummary(data, droneCode = '') {
            const code = droneCode || (this.drones.find((d) => Number(d.id) === Number(data.drone_id))?.drone_code || 'DRN');
            const lines = [
                '*LAPORAN SITUASI PEMANTAUAN UDARA (SITREP)*',
                data.report_number ? `No: \`${data.report_number}\`` : `Waktu: ${new Date().toLocaleString('id-ID', { hour12: false })} WIB`,
                `Status: *${String(data.situation_status || 'KONDUSIF').replace(/_/g, ' ')}*`,
                '',
                `• Judul: ${data.title}`,
                `• Unit Drone: ${code}`,
                `• Pilot: ${data.pilot_name || '-'}`,
                `• Sektor: ${data.sector_mission || '-'}`,
                `• Analisa AI: Puncak *${data.people_peak || 0} orang* · *${data.vehicles_peak || 0} kendaraan*${data.crowd_alerts_count > 0 ? ` · Alert ramai ${data.crowd_alerts_count}x` : ''}`,
                '',
                '*Uraian Situasi:*',
                data.summary_narrative || '-',
            ];
            if (data.recommendations) {
                lines.push('', '*Rekomendasi:*', data.recommendations);
            }
            return lines.join('\n');
        },

        copyDraftReportWa() {
            this.copyText(this.buildWaSummary(this.reportForm), 'Format laporan WhatsApp disalin!');
        },

        copySavedReportWa(rep) {
            this.copyText(this.buildWaSummary(rep, rep.drone_code), `Laporan ${rep.report_number} disalin untuk WhatsApp!`);
        },

        async submitReport() {
            if (!this.reportForm.drone_id || !this.reportForm.title.trim() || !this.reportForm.summary_narrative.trim()) return;
            this.savingReport = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${this.reportForm.drone_id}/reports`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(this.reportForm),
                });
                const json = await res.json();
                if (res.ok && json.report) {
                    this.reportModalOpen = false;
                    this.stagedSnapshots = [];
                    this.showToast(json.message || 'Laporan situasi tersimpan.');
                    if (this.activeTab === 'reports') {
                        this.fetchReports();
                    }
                    if (json.report.print_url) {
                        window.open(json.report.print_url, '_blank', 'noopener');
                    }
                } else {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'Gagal menyimpan laporan.');
                    this.showToast(firstErr, 'error');
                }
            } catch (_) {
                this.showToast('Gangguan koneksi saat menyimpan laporan.', 'error');
            } finally {
                this.savingReport = false;
            }
        },

        async deleteReport(rep) {
            if (!confirm(`Hapus laporan situasi ${rep.report_number}?`)) return;
            try {
                const res = await fetch(`${this.baseUrl}/api/drone-reports/${rep.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                if (res.ok) {
                    this.showToast(`Laporan ${rep.report_number} dihapus.`);
                    await this.fetchReports();
                }
            } catch (_) {
                this.showToast('Gagal menghapus laporan.', 'error');
            }
        },

        displayedDrones() {
            if (this.tvWallMode && this.tvWallLiveOnly) {
                return this.drones.filter((d) => d.status === 'Live');
            }
            return this.drones;
        },

        enterTvWall() {
            this.activeTab = 'wall';
            this.tvWallMode = true;
            this.tvWallLiveOnly = this.drones.some((d) => d.status === 'Live');
            if (document.documentElement.requestFullscreen && !document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(() => {});
            }
        },

        exitTvWall() {
            this.tvWallMode = false;
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(() => {});
            }
        },

        async fetchLogs() {
            this.logsLoading = true;
            try {
                const params = new URLSearchParams();
                if (this.logTypeFilter) params.set('log_type', this.logTypeFilter);
                const res = await fetch(`${this.baseUrl}/api/drone-logs?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                this.droneLogs = json.data || [];
            } catch (_) {
                this.showToast('Gagal memuat riwayat operasi drone.', 'error');
            } finally {
                this.logsLoading = false;
            }
        },

        openIncidentModal(drone) {
            this.incidentForm = {
                drone_id: drone?.id || (this.drones[0]?.id ?? ''),
                severity: 'info',
                sector_mission: drone?.sector_mission || '',
                note: '',
            };
            this.incidentModalOpen = true;
        },

        async submitIncident() {
            if (!this.incidentForm.drone_id || !this.incidentForm.note.trim()) return;
            this.savingIncident = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${this.incidentForm.drone_id}/logs`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        severity: this.incidentForm.severity,
                        sector_mission: this.incidentForm.sector_mission,
                        note: this.incidentForm.note.trim(),
                    }),
                });
                const json = await res.json();
                if (res.ok) {
                    this.incidentModalOpen = false;
                    this.showToast(json.message || 'Temuan udara tersimpan.');
                    if (this.activeTab === 'logs') {
                        this.fetchLogs();
                    }
                } else {
                    this.showToast(json.message || 'Gagal mencatat temuan.', 'error');
                }
            } catch (_) {
                this.showToast('Gangguan koneksi saat mencatat temuan.', 'error');
            } finally {
                this.savingIncident = false;
            }
        },

        async openShareModal(drone) {
            this.shareModalDrone = drone;
            this.shareLinks = [];
            this.shareForm = { label: `Pantau ${drone.drone_code}`, expires_in_minutes: 120 };
            await this.fetchShareLinks(drone.id);
        },

        async fetchShareLinks(droneId) {
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${droneId}/share-links`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (res.ok) {
                    this.shareLinks = json.data || [];
                }
            } catch (_) {}
        },

        async createShareLink() {
            if (!this.shareModalDrone) return;
            this.creatingShare = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/${this.shareModalDrone.id}/share-links`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(this.shareForm),
                });
                const json = await res.json();
                if (res.ok && json.link) {
                    this.showToast(json.message || 'Link pantau sementara dibuat.');
                    this.copyText(json.link.url, 'Link pantau sementara otomatis disalin!');
                    await this.fetchShareLinks(this.shareModalDrone.id);
                } else {
                    this.showToast(json.message || 'Gagal membuat link sementara.', 'error');
                }
            } catch (_) {
                this.showToast('Gangguan koneksi saat membuat link.', 'error');
            } finally {
                this.creatingShare = false;
            }
        },

        async revokeShareLink(link) {
            if (!confirm('Cabut link pantau sementara ini sekarang?')) return;
            try {
                const res = await fetch(`${this.baseUrl}/api/drone-share-links/${link.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                if (res.ok && this.shareModalDrone) {
                    this.showToast('Link pantau sementara dicabut.');
                    await this.fetchShareLinks(this.shareModalDrone.id);
                }
            } catch (_) {
                this.showToast('Gagal mencabut link.', 'error');
            }
        },

        formatDateTime(iso) {
            if (!iso) return '-';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '-';
            return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }) + ' WIB';
        },

        formatDuration(seconds) {
            const total = Number(seconds || 0);
            if (total <= 0) return '-';
            const h = Math.floor(total / 3600);
            const m = Math.floor((total % 3600) / 60);
            const s = total % 60;
            if (h > 0) return `${h}j ${m}m ${s}d`;
            if (m > 0) return `${m}m ${s}d`;
            return `${s}d`;
        },

        openFocusById(id) {
            const target = this.drones.find((d) => Number(d.id) === Number(id));
            if (target) {
                this.openFocus(target);
            }
        },

        openCreateModal() {
            this.editingDroneId = null;
            this.formError = '';
            this.form = {
                drone_code: this.nextCode,
                name: '',
                drone_model: '',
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
                drone_model: drone.drone_model || '',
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

                    const focusWhepUrl = drone.webrtc_whep_url || drone.webrtc_playback_url;
                    if (drone.stream_mode === 'RTMP_INGEST' && focusWhepUrl) {
                        this.focusMode = 'webrtc';
                        const res = await connectWhepStream(focusWhepUrl, video, (hadVideo) => {
                            if (!hadVideo && this.focusDrone && this.focusDrone.id === drone.id) {
                                this.attachFocusHls(drone, video);
                            } else if (hadVideo && this.focusDrone && this.focusDrone.id === drone.id) {
                                setTimeout(() => {
                                    if (this.focusDrone && this.focusDrone.id === drone.id) {
                                        this.openFocus(this.focusDrone);
                                    }
                                }, 2500);
                            }
                        });
                        if (res.ok && this.focusDrone && this.focusDrone.id === drone.id) {
                            this.focusPc = res.pc;
                            this.startFocusStats(video);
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

        startFocusStats(video) {
            clearInterval(this.focusStatsTimer);
            this.focusTelemetry = { resolution: '', fps: 0, rttMs: null };
            this.focusStatsTimer = setInterval(async () => {
                if (video && video.videoWidth > 0 && video.videoHeight > 0) {
                    this.focusTelemetry.resolution = `${video.videoWidth}x${video.videoHeight}`;
                }
                if (this.focusPc) {
                    try {
                        const stats = await this.focusPc.getStats();
                        stats.forEach((r) => {
                            if (r.type === 'inbound-rtp' && r.kind === 'video' && typeof r.framesPerSecond === 'number') {
                                this.focusTelemetry.fps = Math.round(r.framesPerSecond);
                            }
                            if (r.type === 'candidate-pair' && r.state === 'succeeded' && typeof r.currentRoundTripTime === 'number') {
                                this.focusTelemetry.rttMs = Math.round(r.currentRoundTripTime * 1000);
                            }
                        });
                    } catch (_) {}
                }
            }, 1500);
        },

        captureFocusSnapshot() {
            if (!this.focusDrone) return;
            const ok = captureDroneSnapshot(
                this.$refs.focusVideoEl,
                this.focusDrone,
                this.focusAiEnabled ? this.$refs.focusAiCanvasEl : null,
                this.focusAiEnabled ? this.focusAiStats.summaryText : ''
            );
            this.showToast(ok ? 'Snapshot foto bukti + watermark berhasil diunduh.' : 'Video live belum siap untuk diambil foto.', ok ? 'success' : 'error');
        },

        async toggleFocusAi() {
            if (this.focusAiEnabled) {
                this.stopFocusAi();
                return;
            }
            if (!window.DroneAiVision || !this.$refs.focusVideoEl || !this.$refs.focusAiCanvasEl) {
                this.showToast('Modul AI belum siap, coba muat ulang halaman.', 'error');
                return;
            }
            this.focusAiEnabled = true;
            this.focusAiRunner = new window.DroneAiVision.DroneAiRunner(
                this.$refs.focusVideoEl,
                this.$refs.focusAiCanvasEl,
                (stats) => {
                    this.focusAiStats = stats;
                    if (stats.error) {
                        this.showToast(stats.error, 'error');
                        this.focusAiEnabled = false;
                    }
                }
            );
            this.focusAiRunner.setConfig(this.focusAiConfig);
            this.focusAiRunner.setZoomCanvas(this.$refs.focusZoomCanvasEl || null);
            await this.focusAiRunner.start();
        },

        handleFocusCanvasClick(event) {
            if (!this.focusAiRunner) return;
            const res = this.focusAiRunner.lockAtClientPoint(event.clientX, event.clientY);
            if (res.ok && res.target) {
                this.showToast(`Target terkunci: ${res.target.id} (${res.target.label})`);
            } else if (res.reason) {
                this.showToast(res.reason, 'error');
            }
        },

        lockFocusPrimaryTarget() {
            if (!this.focusAiRunner) return;
            const res = this.focusAiRunner.lockPrimaryTarget();
            if (res.ok && res.target) {
                this.showToast(`Target utama terkunci: ${res.target.id} (${res.target.label})`);
            } else if (res.reason) {
                this.showToast(res.reason, 'error');
            }
        },

        unlockFocusTarget() {
            if (!this.focusAiRunner) return;
            this.focusAiRunner.unlockTarget();
            this.showToast('Kunci target dilepas.');
        },

        async setFocusAiMode(mode) {
            this.focusAiConfig.mode = mode;
            if (this.focusAiRunner) {
                this.focusAiRunner.setConfig(this.focusAiConfig);
                if (mode === 'object' && !this.focusAiStats.ready) {
                    await this.focusAiRunner.start();
                }
            }
        },

        applyFocusAiConfig() {
            if (this.focusAiRunner) {
                this.focusAiRunner.setConfig(this.focusAiConfig);
            }
        },

        async handleCustomOnnxUpload(event) {
            const file = event?.target?.files?.[0];
            if (event?.target) event.target.value = '';
            if (!file) return;
            if (!file.name.toLowerCase().endsWith('.onnx')) {
                this.showToast('Pilih file model berformat .onnx (mis. YOLOv8 VisDrone best.onnx).', 'error');
                return;
            }
            try {
                if (this.focusAiRunner) {
                    const info = await this.focusAiRunner.loadCustomYoloFile(file);
                    this.focusAiConfig.engine = 'yolo';
                    this.showToast(`Model ONNX aktif: ${info.modelLabel} (${info.backend.toUpperCase()})`);
                } else if (window.DroneAiVision?.loadCustomYoloFile) {
                    const info = await window.DroneAiVision.loadCustomYoloFile(file);
                    this.focusAiConfig.engine = 'yolo';
                    this.showToast(`Model ONNX dimuat: ${info.modelLabel} (${info.backend.toUpperCase()})`);
                }
            } catch (err) {
                this.showToast(err?.message || 'Gagal memuat file model .onnx kustom.', 'error');
            }
        },

        stopFocusAi() {
            this.focusAiEnabled = false;
            if (this.focusAiRunner) {
                this.focusAiRunner.stop();
                this.focusAiRunner = null;
            }
        },

        openAiIncidentFromFocus() {
            if (!this.focusDrone) return;
            const summary = this.focusAiStats.summaryText || 'Deteksi AI aktif';
            const severity = this.focusAiStats.crowdAlert ? 'critical' : 'warning';
            this.incidentForm = {
                drone_id: this.focusDrone.id,
                severity,
                sector_mission: this.focusDrone.sector_mission || '',
                note: `Hasil Analisa AI (${this.focusDrone.drone_code}): ${summary}.`,
            };
            this.incidentModalOpen = true;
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
                hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                    video.play().catch(() => {});
                    this.startFocusStats(video);
                });
            } else {
                video.src = src;
                video.play().catch(() => {});
                this.startFocusStats(video);
            }
        },

        cleanupFocusPlayers() {
            this.stopFocusAi();
            clearInterval(this.focusStatsTimer);
            this.focusStatsTimer = null;
            this.focusTelemetry = { resolution: '', fps: 0, rttMs: null };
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
            if (this.recordingClip && this.focusRecorder) {
                this.focusRecorder.stop();
            }
            this.videoMenuOpen = false;
            this.cleanupFocusPlayers();
            this.stagedSnapshots = [];
            this.focusDrone = null;
        },

        activeVideoFormatInfo() {
            return detectBestDroneVideoFormat(this.videoRecConfig.format || 'auto');
        },

        openFocusVideoMenuById(id) {
            const found = this.drones.find((d) => Number(d.id) === Number(id));
            if (found) {
                this.openFocus(found);
                this.videoMenuOpen = true;
            }
        },

        startFocusRecording(maxSeconds = 0) {
            if (this.recordingClip) return;
            const video = this.$refs.focusVideoEl;
            const rec = createDroneLiveRecorder({
                videoEl: video,
                drone: this.focusDrone,
                aiCanvasEl: this.focusAiEnabled ? this.$refs.focusAiCanvasEl : null,
                getAiSummary: () => (this.focusAiEnabled ? this.focusAiStats.summaryText : ''),
                includeOverlay: Boolean(this.videoRecConfig.includeOverlay),
                preferredFormat: this.videoRecConfig.format || 'auto',
                bitrateMbps: Number(this.videoRecConfig.bitrateMbps) || 3.5,
                maxSeconds,
                onTick: (info) => {
                    this.clipElapsed = info.elapsedLabel;
                    this.clipCountdown = info.remainingSec;
                    this.clipSizeLabel = info.sizeLabel;
                    this.clipFormatLabel = info.formatLabel;
                },
                onFinish: (clip) => {
                    this.recordingClip = false;
                    this.focusRecorder = null;
                    this.clipTargetSeconds = 0;
                    this.clipCountdown = 0;
                    this.onClipRecorded(clip);
                },
                onError: (msg) => {
                    this.recordingClip = false;
                    this.focusRecorder = null;
                    this.clipTargetSeconds = 0;
                    this.clipCountdown = 0;
                    this.showToast(msg, 'error');
                },
            });

            if (rec) {
                this.focusRecorder = rec;
                this.recordingClip = true;
                this.videoMenuOpen = true;
                this.clipTargetSeconds = maxSeconds;
                this.clipCountdown = maxSeconds;
                this.clipElapsed = '00:00';
                this.clipSizeLabel = '0 KB';
                this.clipFormatLabel = rec.format.label;
                this.showToast(
                    maxSeconds > 0
                        ? `Merekam video ${maxSeconds} detik (${rec.format.label})...`
                        : `Merekam video live (${rec.format.label}). Tekan Stop & Download kapan saja.`
                );
            }
        },

        stopFocusRecording() {
            if (this.focusRecorder) {
                this.focusRecorder.stop();
            }
        },

        recordFocusClip(maxSeconds = 15) {
            this.startFocusRecording(maxSeconds);
        },

        onClipRecorded(clip) {
            if (!clip || !clip.url) return;
            this.recordedClips.unshift(clip);
            if (this.recordedClips.length > 8) {
                const removed = this.recordedClips.pop();
                if (removed?.url) {
                    try { URL.revokeObjectURL(removed.url); } catch (_) {}
                }
            }
            this.showToast(`Video ${clip.droneCode} (${clip.durationLabel} · ${clip.sizeLabel}) berhasil didownload!`);
        },

        downloadRecordedClip(clip) {
            if (!clip?.url) return;
            triggerBrowserVideoDownload(clip.url, clip.filename);
            this.showToast(`Mengunduh ulang ${clip.filename}...`);
        },

        openClipPreview(clip) {
            this.previewClip = clip;
            this.clipGalleryOpen = true;
        },

        removeRecordedClip(id) {
            const idx = this.recordedClips.findIndex((c) => c.id === id);
            if (idx === -1) return;
            const [removed] = this.recordedClips.splice(idx, 1);
            if (this.previewClip && this.previewClip.id === id) {
                this.previewClip = this.recordedClips[0] || null;
            }
            if (removed?.url) {
                try { URL.revokeObjectURL(removed.url); } catch (_) {}
            }
        },

        clearAllRecordedClips() {
            this.recordedClips.forEach((clip) => {
                if (clip?.url) {
                    try { URL.revokeObjectURL(clip.url); } catch (_) {}
                }
            });
            this.recordedClips = [];
            this.previewClip = null;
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

        renderMapMarkers(fitBounds = true) {
            if (!this.mapInstance || !this.mapMarkersLayer || !window.L) return;
            const bounds = [];
            const seenIds = new Set();

            this.drones.forEach((d) => {
                if (d.latitude == null || d.longitude == null) return;
                const latLng = [Number(d.latitude), Number(d.longitude)];
                seenIds.add(d.id);
                const isLive = d.status === 'Live';
                const heading = Number.isFinite(Number(d.heading_deg)) ? Number(d.heading_deg) : 0;

                const icon = window.L.divIcon({
                    className: 'drone-map-pin',
                    html: `<div style="width:34px;height:34px;border-radius:999px;background:${isLive ? '#10B981' : '#F59E0B'};border:2px solid #09090B;display:grid;place-items:center;box-shadow:0 0 18px ${isLive ? 'rgba(16,185,129,0.75)' : 'rgba(245,158,11,0.6)'};transition:transform .3s ease;transform:rotate(${heading}deg);">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#09090B" stroke-width="2.4"><path d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    </div>`,
                    iconSize: [34, 34],
                    iconAnchor: [17, 17],
                });

                const safeCode = escapeDroneHtml(d.drone_code);
                const safeStatus = escapeDroneHtml(d.status);
                const safeName = escapeDroneHtml(d.name);
                const safeModel = escapeDroneHtml(d.drone_model);
                const safeMission = escapeDroneHtml(d.sector_mission || '-');
                const altStr = d.altitude_m != null ? `${Math.round(Number(d.altitude_m))}m` : '-';
                const spdStr = d.speed_kmh != null ? `${Number(d.speed_kmh).toFixed(1)} km/j` : '-';
                const batStr = d.battery_pct != null ? `${d.battery_pct}%` : '-';
                const gpsTime = d.gps_updated_at ? this.formatDateTime(d.gps_updated_at) : 'Statis';
                const watchBtnLabel = isLive ? '▶ Tonton Live Realtime' : 'Buka Player Fokus';
                const watchBtnBg = isLive ? '#10B981' : '#F59E0B';
                const popupHtml = `
                    <div style="min-width:230px;font-family:monospace">
                        <div style="font-weight:700;color:${isLive ? '#34D399' : '#FDBA74'}">${safeCode} · ${safeStatus}</div>
                        <div style="font-weight:700;margin-top:2px">${safeName}</div>
                        <div style="font-size:11px;opacity:.8">${safeModel}</div>
                        <div style="font-size:11px;margin-top:4px">${safeMission}</div>
                        <div style="font-size:10px;margin-top:6px;padding:4px 6px;border-radius:6px;background:rgba(15,23,42,0.85);color:#67E8F9">
                            ALT: ${altStr} · SPD: ${spdStr} · BAT: ${batStr}<br/>
                            GPS: ${escapeDroneHtml(gpsTime)}
                        </div>
                        <button type="button"
                                onclick="window.dispatchEvent(new CustomEvent('drone-open-focus',{detail:{id:${Number(d.id)}}}))"
                                style="margin-top:8px;width:100%;padding:6px 10px;border-radius:8px;border:0;background:${watchBtnBg};color:#09090B;font-weight:700;font-size:11px;cursor:pointer;">
                            ${watchBtnLabel}
                        </button>
                    </div>
                `;

                if (this.mapMarkerRefs[d.id]) {
                    this.mapMarkerRefs[d.id].setLatLng(latLng);
                    this.mapMarkerRefs[d.id].setIcon(icon);
                    this.mapMarkerRefs[d.id].setPopupContent(popupHtml);
                } else {
                    const marker = window.L.marker(latLng, { icon }).addTo(this.mapMarkersLayer);
                    marker.bindPopup(popupHtml);
                    this.mapMarkerRefs[d.id] = marker;
                }

                // Append moving flight trail polyline when coordinates change
                const trail = this.mapTrailCoords[d.id] || [];
                const lastPoint = trail[trail.length - 1];
                if (!lastPoint || lastPoint[0] !== latLng[0] || lastPoint[1] !== latLng[1]) {
                    trail.push(latLng);
                    if (trail.length > 60) trail.shift();
                    this.mapTrailCoords[d.id] = trail;
                }
                if (trail.length >= 2) {
                    if (this.mapTrailLines[d.id]) {
                        this.mapTrailLines[d.id].setLatLngs(trail);
                    } else {
                        this.mapTrailLines[d.id] = window.L.polyline(trail, {
                            color: isLive ? '#10B981' : '#F59E0B',
                            weight: 2.5,
                            opacity: 0.75,
                            dashArray: '5, 6',
                        }).addTo(this.mapMarkersLayer);
                    }
                }

                bounds.push(latLng);
            });

            Object.keys(this.mapMarkerRefs).forEach((key) => {
                const numericId = Number(key);
                if (!seenIds.has(numericId)) {
                    this.mapMarkersLayer.removeLayer(this.mapMarkerRefs[key]);
                    delete this.mapMarkerRefs[key];
                    if (this.mapTrailLines[key]) {
                        this.mapMarkersLayer.removeLayer(this.mapTrailLines[key]);
                        delete this.mapTrailLines[key];
                    }
                }
            });

            if (bounds.length > 0 && (fitBounds || !this.mapHasFittedBounds)) {
                this.mapHasFittedBounds = true;
                this.mapInstance.fitBounds(bounds, { padding: [48, 48], maxZoom: 15 });
            }
        },
    };
}
</script>
@endsection
