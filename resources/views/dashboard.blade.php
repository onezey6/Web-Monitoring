@extends('layouts.app', ['initialTheme' => $preference->active_theme])

@section('title', 'CCTV Command Center // Tactical HUD')

@section('content')
<style>
    @keyframes kioskMarquee {
        0% { transform: translateX(0%); }
        100% { transform: translateX(-50%); }
    }
    .kiosk-ticker-track {
        display: inline-flex;
        white-space: nowrap;
        animation: kioskMarquee 34s linear infinite;
    }
    .kiosk-ticker-track:hover {
        animation-play-state: paused;
    }
</style>
<div x-data="commandCenter({
        baseUrl: '{{ url('/') }}',
        initialTheme: '{{ $preference->active_theme }}',
        initialGrid: '{{ $preference->default_grid }}',
        nextCode: '{{ $nextCode }}',
        go2rtcBaseUrl: '{{ $go2rtcBaseUrl }}',
        initialSync: @js($lastSync),
        initialPresets: @js($preference->custom_presets ?? []),
        initialSelectedCameras: @js($initialSelectedCameras ?? []),
        isAdmin: @js($isAdmin ?? true),
     })"
     x-init="init()"
     @keydown.window="handleGlobalKeydown($event)"
     @fullscreenchange.window="handleFullscreenChange()"
     class="flex flex-col"
     :class="commandMode ? 'h-screen overflow-hidden' : 'min-h-screen'">

    {{-- TV WALL 24H KIOSK MINIMAL FLOATING TOP BAR --}}
    <div x-show="commandMode && kioskMode" x-cloak
         class="shrink-0 mx-2 mt-2 rounded-xl hud-glass border border-emerald-400/40 px-4 py-1.5 flex items-center justify-between gap-3 z-40 shadow-[0_0_24px_rgba(16,185,129,0.18)]">
        <div class="flex items-center gap-2.5 font-mono text-xs">
            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-emerald-500/20 border border-emerald-400/50 text-emerald-300 font-bold tracking-wider">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                TV WALL 24H
            </span>
            <span class="text-cyan-300 font-bold" x-text="commandSelectionOnly ? ('PANTAUAN PILIHAN (' + selectedCameras.length + ')') : (filters.region !== 'ALL' ? filters.region : (filters.category !== 'Semua' ? filters.category : 'SEMUA SEKTOR'))"></span>
            <span class="hidden sm:inline text-slate-400" x-text="'· ' + (kpi.online || 0) + ' / ' + (kpi.total_unique || 0) + ' ONLINE'"></span>
        </div>
        <div class="flex items-center gap-3 font-mono">
            <span class="text-sm sm:text-base font-extrabold text-white tracking-wider" x-text="liveClock"></span>
            <label class="inline-flex items-center gap-1 rounded border border-slate-700 bg-slate-900/80 px-1.5 py-1 text-[10px] text-slate-400" title="Jumlah kamera yang ditampilkan di TV Wall">
                <span>TAMPIL</span>
                <select x-model.number="kioskCameraCount" @change="setKioskCameraCount($event.target.value)"
                        style="color-scheme: dark"
                        class="bg-transparent text-cyan-200 outline-none cursor-pointer">
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                    <option value="6">6</option>
                    <option value="8">8</option>
                    <option value="9">9</option>
                    <option value="12">12</option>
                    <option value="16">16</option>
                </select>
            </label>
            <button type="button" @click.prevent="openSelectorFromCommand()"
                    class="px-2 py-1 rounded border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-200 text-[10px] font-bold transition-colors">
                Pilih CCTV
            </button>
            <button type="button" @click.prevent="togglePatrol()"
                    class="px-2 py-1 rounded border text-[10px] font-bold transition-colors"
                    :class="patrolEnabled ? 'bg-amber-500/25 border-amber-400 text-amber-300' : 'border-slate-700 text-slate-300 hover:border-amber-400'"
                    x-text="patrolEnabled ? ('PATROL ' + patrolCountdown + 's') : 'AUTO-PATROL'"></button>
            <button type="button" @click.prevent="exitCommandMode()"
                    class="px-2.5 py-1 rounded bg-rose-500/20 hover:bg-rose-500/35 border border-rose-500/50 text-rose-200 text-[10px] font-semibold">
                Keluar (Esc)
            </button>
        </div>
    </div>

    {{-- EXECUTIVE GAUGES COMMAND BAR (ONLY VISIBLE IN COMMAND CENTER MODE) --}}
    <div x-show="commandMode && !kioskMode" x-cloak
         class="shrink-0 mx-2 mt-2 grid grid-cols-2 lg:grid-cols-4 gap-2 z-40">
        {{-- Gauge 1: Total Jaringan & Active Wall --}}
        <div class="rounded-xl hud-glass border border-cyan-400/35 px-3 py-2 shadow-[0_0_20px_rgba(34,197,94,0.14)]">
            <div class="flex items-center justify-between gap-2 text-[10px] font-mono">
                <span class="inline-flex items-center gap-1.5 font-bold text-cyan-300 tracking-wider">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-400"></span>
                    </span>
                    COMMAND CENTER
                </span>
                <span class="text-cyan-200 font-bold" x-text="cameras.length + ' / ' + (kpi.total_unique || 0) + ' CAM'"></span>
            </div>
            <div class="mt-1.5 h-1.5 rounded-full bg-slate-800/90 overflow-hidden">
                <div class="h-full rounded-full bg-gradient-to-r from-cyan-400 to-blue-500 transition-all duration-500"
                     :style="'width:' + Math.min(100, Math.max(18, Math.round((cameras.length / 16) * 100))) + '%'"></div>
            </div>
        </div>

        {{-- Gauge 2: Kesehatan Stream --}}
        <div class="rounded-xl hud-glass border border-emerald-400/35 px-3 py-2 shadow-[0_0_20px_rgba(16,185,129,0.12)]">
            <div class="flex items-center justify-between gap-2 text-[10px] font-mono">
                <span class="text-slate-300 uppercase tracking-wider">STREAM SEHAT</span>
                <span class="text-emerald-400 font-bold"
                      x-text="(kpi.total_unique ? Math.round((kpi.online / kpi.total_unique) * 100) : 100) + '% ONLINE'"></span>
            </div>
            <div class="mt-1.5 h-1.5 rounded-full bg-slate-800/90 overflow-hidden">
                <div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-cyan-400 transition-all duration-500"
                     :style="'width:' + (kpi.total_unique ? Math.round((kpi.online / kpi.total_unique) * 100) : 100) + '%'"></div>
            </div>
        </div>

        {{-- Gauge 3: Auto-Patrol & Auto-Refresh --}}
        <div class="rounded-xl hud-glass border border-amber-400/35 px-3 py-2 shadow-[0_0_20px_rgba(245,158,11,0.12)]">
            <div class="flex items-center justify-between gap-1.5 text-[10px] font-mono">
                <button type="button" @click.prevent="togglePatrol()"
                        class="inline-flex items-center gap-1 font-bold hover:underline"
                        :class="patrolEnabled ? 'text-amber-300' : 'text-slate-300'">
                    <span class="w-1.5 h-1.5 rounded-full" :class="patrolEnabled ? 'bg-amber-400 animate-pulse' : 'bg-slate-500'"></span>
                    <span x-text="patrolEnabled ? ('PATROL ' + patrolCountdown + 's') : 'PATROL OFF'"></span>
                </button>
                <button type="button" @click.prevent="cycleStreamRefresh()"
                        class="text-cyan-300 hover:text-cyan-200 font-semibold"
                        x-text="streamRefreshMinutes > 0 ? ('REFRESH ' + streamRefreshMinutes + 'm') : 'REFRESH OFF'"></button>
            </div>
            <div class="mt-1.5 h-1.5 rounded-full bg-slate-800/90 overflow-hidden">
                <div class="h-full rounded-full bg-gradient-to-r from-amber-400 to-orange-400 transition-all duration-500"
                     :style="'width:' + (patrolEnabled ? Math.max(8, Math.round((patrolCountdown / patrolInterval) * 100)) : 100) + '%'"></div>
            </div>
        </div>

        {{-- Gauge 4: Kontrol Wall + Navigasi Halaman + Keluar --}}
        <div class="rounded-xl hud-glass border border-indigo-400/35 px-3 py-1.5 flex items-center justify-between gap-1.5 shadow-[0_0_20px_rgba(99,102,241,0.14)]">
            <div class="min-w-0">
                <p class="font-mono text-[10px] truncate"
                   :class="commandSelectionOnly ? 'text-emerald-300 font-bold' : 'text-slate-400'"
                   x-text="commandSelectionOnly ? ('PILIHAN SAYA (' + selectedCameras.length + ' CAM)') : (filters.region !== 'ALL' ? filters.region : (filters.category !== 'Semua' ? filters.category : 'SEMUA SEKTOR'))"></p>
                <p class="font-mono text-[11px] font-bold text-white truncate" x-text="liveClock"></p>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <label class="inline-flex items-center gap-1 rounded-md border border-slate-700 bg-slate-900/80 px-1.5 py-1 font-mono text-[10px] text-slate-400" title="Jumlah kamera yang ditampilkan di Command Center">
                    <span>TAMPIL</span>
                    <select x-model.number="commandCameraCount" @change="setCommandCameraCount($event.target.value)"
                            style="color-scheme: dark"
                            class="bg-transparent text-cyan-200 outline-none cursor-pointer">
                        <option value="1">1</option>
                        <option value="2">2</option>
                        <option value="3">3</option>
                        <option value="4">4</option>
                        <option value="6">6</option>
                        <option value="8">8</option>
                        <option value="9">9</option>
                        <option value="12">12</option>
                        <option value="16">16</option>
                    </select>
                </label>
                <button type="button" @click.prevent="openSelectorFromCommand()" title="Pilih / Ubah CCTV Command Center"
                        class="px-2 py-1 rounded-md border border-emerald-400/50 bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-200 font-mono text-[10px] font-semibold transition-colors">
                    Pilih CCTV
                </button>
                <div x-show="meta.last_page > 1" class="inline-flex items-center rounded-md border border-slate-700 bg-slate-900/80 overflow-hidden font-mono text-[10px]">
                    <button type="button" @click.prevent="goToPage(meta.current_page - 1)" :disabled="meta.current_page <= 1"
                            class="px-1.5 py-1 text-slate-300 hover:bg-cyan-500/20 disabled:opacity-35">&lsaquo;</button>
                    <span class="px-1.5 py-1 text-cyan-300 border-x border-slate-700" x-text="meta.current_page + '/' + meta.last_page"></span>
                    <button type="button" @click.prevent="goToPage(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page"
                            class="px-1.5 py-1 text-slate-300 hover:bg-cyan-500/20 disabled:opacity-35">&rsaquo;</button>
                </div>
                <button type="button" @click.prevent="refreshAllStreams()" title="Segarkan Semua Video"
                        class="p-1.5 rounded-md border border-cyan-500/40 bg-cyan-500/10 hover:bg-cyan-500/25 text-cyan-200 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                </button>
                <button type="button" @click.prevent="exitCommandMode()"
                        class="px-2 py-1 rounded-md bg-rose-500/20 hover:bg-rose-500/35 border border-rose-500/50 text-rose-200 font-mono text-[10px] font-semibold transition-colors">
                    Keluar (Esc)
                </button>
            </div>
        </div>
    </div>

    {{-- TOP TACTICAL TELEMETRY HEADER --}}
    <header x-show="!commandMode" class="sticky top-0 z-40 hud-glass border-b border-slate-300/80 dark:border-cyan-500/25">
        <div class="w-full px-3 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-2 sm:gap-3">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <button type="button"
                        @click.prevent="toggleRail()"
                        title="Lipat / Buka Command Rail"
                        class="hidden lg:inline-flex p-2 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-cyan-400 hover:border-cyan-500 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h16" />
                    </svg>
                </button>
                <img src="{{ asset('images/monitorbos-emblem.svg') }}?v=7"
                     alt="Logo MONITORBOS"
                     class="w-9 h-9 sm:w-10 sm:h-10 shrink-0 drop-shadow-[0_0_10px_rgba(34,197,94,0.32)]">
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <h1 class="font-bold text-sm sm:text-base tracking-tight text-slate-900 dark:text-white truncate">CCTV Command Center</h1>
                        <span class="hidden sm:inline-flex items-center gap-1 font-mono text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-hudemerald border border-emerald-500/30 shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            LIVE
                        </span>
                        <span x-show="patrolEnabled" x-cloak
                              class="hidden sm:inline-flex items-center gap-1 font-mono text-[10px] px-2 py-0.5 rounded bg-amber-500/15 text-amber-500 border border-amber-500/30 shrink-0">
                            PATROL <span x-text="patrolCountdown + 's'"></span>
                        </span>
                    </div>
                    <p class="font-mono text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 truncate" x-text="liveClock"></p>
                </div>

                {{-- 2-Portal Switcher: Live CCTV & Live Drone (Terpisah) --}}
                <nav aria-label="Pilih Portal Monitoring"
                     class="hidden sm:inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100/90 dark:bg-slate-900/90 p-0.5 ml-2 shrink-0">
                    <a href="{{ route('cctv') }}"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-semibold bg-cyan-600 dark:bg-cyan-500 text-white dark:text-slate-950 shadow-sm">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-300 dark:bg-slate-950"></span>
                        <span>Live CCTV</span>
                    </a>
                    <a href="{{ route('drone.index') }}"
                       title="Buka Portal Khusus Live Drone (Terpisah dari CCTV)"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-semibold text-slate-700 dark:text-slate-200 hover:bg-amber-500/15 hover:text-amber-600 dark:hover:text-amber-300 transition-colors">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                        </svg>
                        <span>Live Drone</span>
                        <span x-data="{
                                live: {{ (int) ($droneLiveCount ?? 0) }},
                                total: {{ (int) ($droneTotalCount ?? 0) }},
                                sync() {
                                    if (document.hidden) return;
                                    fetch('{{ url('/api/drones/sync-live') }}', {
                                        method: 'POST',
                                        headers: {
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                                        }
                                    }).then(r => r.ok ? r.json() : null).then(j => {
                                        if (j && j.kpi) { this.live = j.kpi.live || 0; this.total = j.kpi.total || 0; }
                                    }).catch(() => {});
                                }
                            }"
                            x-init="sync(); setInterval(() => sync(), 8000)"
                            class="inline-flex items-center">
                            <span x-show="live > 0" x-cloak
                                  class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded bg-emerald-500/20 border border-emerald-500/40 text-emerald-600 dark:text-emerald-300 text-[10px] font-bold">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span>
                                <span x-text="live + ' LIVE'"></span>
                            </span>
                            <span x-show="live === 0 && total > 0"
                                  class="px-1.5 py-0.2 rounded bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px]"
                                  x-text="total"></span>
                        </span>
                    </a>
                </nav>
            </div>

            {{-- Desktop Quick Actions (Rapi & Terkelompok) --}}
            <div class="hidden md:flex items-center gap-2">
                <span x-show="!isAdmin" x-cloak
                      class="px-2.5 py-1 rounded-md bg-slate-800 border border-slate-700 text-slate-300 font-mono text-[10px] uppercase tracking-wider">
                    MODE VIEWER
                </span>

                <button x-show="isAdmin" type="button"
                        @click.prevent="openCreateModal()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 dark:bg-cyan-500 dark:hover:bg-cyan-400 text-white dark:text-slate-950 font-semibold text-xs transition-all cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah</span>
                </button>

                {{-- Grouped Management & Tools Dropdown --}}
                <div class="relative" x-data="{ toolsOpen: false }" @click.outside="toolsOpen = false">
                    <button type="button"
                            @click.prevent="toolsOpen = !toolsOpen"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-white/70 dark:bg-slate-900/80 hover:border-cyan-500 text-slate-700 dark:text-slate-200 font-mono text-xs font-semibold transition-all cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-cyan-500" :class="syncing ? 'animate-spin' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span x-text="syncing ? 'Sinkron...' : 'Kelola'"></span>
                        <svg class="w-3 h-3 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div x-show="toolsOpen" x-cloak x-transition
                         class="absolute right-0 mt-2 w-56 rounded-xl bg-white/95 dark:bg-[#07110c]/95 backdrop-blur-xl border border-slate-300 dark:border-cyan-500/40 shadow-2xl p-1.5 space-y-1 z-50 font-mono text-xs">
                        <button x-show="isAdmin" type="button"
                                @click.prevent="toolsOpen = false; syncSources()"
                                :disabled="syncing"
                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-cyan-700 dark:text-hudcyan hover:bg-cyan-500/15 transition-colors disabled:opacity-50 cursor-pointer">
                            <svg class="w-4 h-4 shrink-0" :class="syncing ? 'animate-spin' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span x-text="syncing ? 'Sinkronisasi...' : 'Sinkronkan Sumber'"></span>
                        </button>

                        <button x-show="isAdmin" type="button"
                                @click.prevent="toolsOpen = false; bulkModalOpen = true"
                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-slate-700 dark:text-slate-200 hover:bg-slate-200/60 dark:hover:bg-slate-800/80 transition-colors cursor-pointer">
                            <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                            </svg>
                            <span>Import Cepat</span>
                        </button>

                        <button x-show="isAdmin" type="button"
                                @click.prevent="toolsOpen = false; openUsersModal()"
                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-indigo-700 dark:text-indigo-300 hover:bg-indigo-500/15 transition-colors cursor-pointer">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span>Kelola Akun</span>
                        </button>

                        <button x-show="isAdmin" type="button"
                                @click.prevent="toolsOpen = false; window.dispatchEvent(new CustomEvent('open-audit-modal'))"
                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/15 transition-colors cursor-pointer">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span>Log Audit Login</span>
                        </button>

                        <button type="button"
                                @click.prevent="toolsOpen = false; window.dispatchEvent(new CustomEvent('toggle-hybrid-drone'))"
                                class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-amber-700 dark:text-amber-300 hover:bg-amber-500/15 transition-colors cursor-pointer">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                            </svg>
                            <span>Hybrid TV Wall (Drone)</span>
                        </button>

                        <div class="my-1 border-t border-slate-200 dark:border-slate-800"></div>

                        <a href="{{ route('api.incidents.export') }}"
                           @click="toolsOpen = false"
                           class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left text-amber-700 dark:text-amber-300 hover:bg-amber-500/15 transition-colors">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <span>Export Laporan CSV</span>
                        </a>
                    </div>
                </div>

                <div class="h-5 w-px bg-slate-300 dark:bg-slate-800 mx-0.5"></div>

                <button type="button"
                        @click.prevent="enterCommandMode()"
                        title="Masuk Mode Pantauan Command Center (?mode=command)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 text-white font-mono font-semibold text-xs transition-all shadow cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                    <span>Command Center</span>
                    <span x-show="selectedCameras.length > 0" x-cloak
                          class="px-1.5 py-0.5 rounded bg-slate-950/35 text-[10px] font-bold"
                          x-text="selectedCameras.length"></span>
                </button>

                <button type="button"
                        @click.prevent="enterKioskMode()"
                        title="Mode TV Wall / Kiosk 24 Jam + Running Text (?mode=kiosk)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 font-mono font-semibold text-xs transition-all cursor-pointer">
                    <span>TV Wall 24H</span>
                </button>

                <button type="button"
                        @click.prevent="toggleVideoWall()"
                        title="Fullscreen Video Wall"
                        class="p-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-200 hover:border-cyan-500 transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                    </svg>
                </button>

                <button type="button"
                        @click.prevent="toggleTheme()"
                        title="Ganti Tema Dark / Light"
                        class="p-2 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-cyan-400 hover:border-cyan-500 transition-all">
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
                            class="p-2 rounded-lg border border-rose-500/30 text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 transition-all">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </form>
            </div>

            {{-- Mobile Actions + Overflow Drawer --}}
            <div class="flex md:hidden items-center gap-1.5 shrink-0">
                <button x-show="isAdmin" type="button"
                        @click.prevent="openCreateModal()"
                        title="Tambah CCTV"
                        class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg bg-cyan-600 text-white text-xs font-semibold cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah</span>
                </button>
                <button type="button"
                        @click.prevent="switchMode('selector')"
                        class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg border border-emerald-500/50 bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 text-xs font-mono font-semibold cursor-pointer">
                    <span>Pilih</span>
                    <span x-show="selectedCameras.length > 0" x-text="'(' + selectedCameras.length + ')'"></span>
                </button>
                <button type="button"
                        @click.prevent="mobileDrawerOpen = !mobileDrawerOpen"
                        aria-label="Menu Lainnya"
                        class="p-2 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 cursor-pointer">
                    <svg x-show="!mobileDrawerOpen" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg x-show="mobileDrawerOpen" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobile Quick 2-Portal Switcher Bar --}}
        <div class="sm:hidden px-3 pb-2.5">
            <nav aria-label="Pilih Portal Mobile"
                 class="grid grid-cols-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100/90 dark:bg-slate-900/90 p-0.5 text-[11px] font-mono font-semibold">
                <a href="{{ route('cctv') }}"
                   class="flex items-center justify-center gap-1.5 py-1.5 rounded-md bg-cyan-600 dark:bg-cyan-500 text-white dark:text-slate-950 shadow-sm">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-300 dark:bg-slate-950"></span>
                    <span>Live CCTV</span>
                </a>
                <a href="{{ route('drone.index') }}"
                   class="flex items-center justify-center gap-1.5 py-1.5 rounded-md text-slate-700 dark:text-slate-200">
                    <svg class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                    <span>Live Drone</span>
                    @if(($droneLiveCount ?? 0) > 0)
                        <span class="px-1.5 rounded bg-emerald-500/20 border border-emerald-500/40 text-emerald-500 dark:text-emerald-300 text-[9px] font-bold">
                            {{ (int) $droneLiveCount }} LIVE
                        </span>
                    @endif
                </a>
            </nav>
        </div>

        {{-- Mobile Overflow Drawer --}}
        <div x-show="mobileDrawerOpen" x-cloak @click.outside="mobileDrawerOpen = false"
             class="md:hidden border-t border-slate-200 dark:border-slate-800 px-3 py-3 space-y-2 hud-glass max-h-[75vh] overflow-y-auto">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click.prevent="switchMode('director'); mobileDrawerOpen = false"
                        class="px-2.5 py-2 rounded-lg border border-amber-500/50 text-amber-600 dark:text-amber-400 text-xs font-mono font-semibold">Director Deck</button>
                <button type="button" @click.prevent="switchMode('grid'); mobileDrawerOpen = false"
                        class="px-2.5 py-2 rounded-lg border border-cyan-500/40 text-xs font-mono">Grid Wall</button>
                <button type="button" @click.prevent="switchMode('map'); mobileDrawerOpen = false"
                        class="px-2.5 py-2 rounded-lg border border-cyan-500/40 text-xs font-mono">Peta Radar</button>
                <button type="button" @click.prevent="switchMode('selector'); mobileDrawerOpen = false"
                        class="px-2.5 py-2 rounded-lg border border-emerald-500/50 text-emerald-600 dark:text-emerald-400 text-xs font-mono font-semibold">
                    Pilih CCTV <span x-show="selectedCameras.length > 0" x-text="'(' + selectedCameras.length + ')'"></span>
                </button>
            </div>
            <div class="grid grid-cols-1 gap-1.5">
                <button type="button" @click.prevent="enterCommandMode(); mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg bg-emerald-600/20 border border-emerald-500/50 text-emerald-600 dark:text-emerald-400 text-xs font-mono font-semibold">
                    Mode Command Center (Fullscreen)
                </button>
                <button type="button" @click.prevent="enterKioskMode(); mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg bg-cyan-600/20 border border-cyan-500/50 text-cyan-700 dark:text-cyan-300 text-xs font-mono font-semibold">
                    Mode TV Wall 24 Jam (Running Text)
                </button>
                <button type="button" @click.prevent="mobileDrawerOpen = false; window.dispatchEvent(new CustomEvent('toggle-hybrid-drone'))"
                        class="w-full text-left px-3 py-2 rounded-lg border border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300 text-xs font-mono font-semibold">
                    Hybrid TV Wall (Live Drone)
                </button>
                <button x-show="isAdmin" type="button" @click.prevent="openUsersModal(); mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg border border-indigo-500/40 text-indigo-600 dark:text-indigo-400 text-xs font-mono">
                    Kelola Akun (Admin &amp; Viewer)
                </button>
                <button x-show="isAdmin" type="button" @click.prevent="mobileDrawerOpen = false; window.dispatchEvent(new CustomEvent('open-audit-modal'))"
                        class="w-full text-left px-3 py-2 rounded-lg border border-emerald-500/40 text-emerald-600 dark:text-emerald-400 text-xs font-mono">
                    Log Audit Login
                </button>
                <button x-show="isAdmin" type="button" @click.prevent="syncSources(); mobileDrawerOpen = false" :disabled="syncing"
                        class="w-full text-left px-3 py-2 rounded-lg border border-cyan-500/40 text-cyan-700 dark:text-hudcyan text-xs font-mono">
                    Sinkronkan Sumber CCTV
                </button>
                <button type="button" @click.prevent="runHealthCheck(); mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg border border-emerald-500/40 text-emerald-600 dark:text-emerald-500 text-xs font-mono font-semibold">
                    Cari CCTV Nyala (Skrining &amp; Urutkan)
                </button>
                <button x-show="isAdmin" type="button" @click.prevent="runRepairOffline(false); mobileDrawerOpen = false" :disabled="repairingOffline"
                        class="w-full text-left px-3 py-2 rounded-lg border border-amber-500/50 bg-amber-500/10 text-amber-600 dark:text-amber-400 text-xs font-mono font-semibold disabled:opacity-50">
                    <span x-text="repairingOffline ? 'Memperbaiki CCTV Offline...' : ('Perbaiki CCTV Offline (' + (kpi.offline || 0) + ')')"></span>
                </button>
                <button x-show="isAdmin" type="button" @click.prevent="bulkModalOpen = true; mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs">
                    Import Cepat JSON / Bulk URL
                </button>
                <button type="button" @click.prevent="dedupModalOpen = true; mobileDrawerOpen = false"
                        class="w-full text-left px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono">
                    Log Deduplikasi &amp; Status Portal
                </button>
                <a href="{{ route('api.incidents.export') }}"
                   @click="mobileDrawerOpen = false"
                   class="block w-full text-left px-3 py-2 rounded-lg border border-amber-500/40 text-amber-700 dark:text-amber-300 text-xs font-mono">
                    Export Laporan CSV
                </a>
            </div>
            <div class="flex items-center justify-between pt-2 border-t border-slate-200/70 dark:border-slate-800/80">
                <button type="button" @click.prevent="toggleTheme()"
                        class="px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono">
                    Tema: <span x-text="theme === 'dark' ? 'DARK' : 'LIGHT'"></span>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="px-3 py-2 rounded-lg border border-rose-500/40 text-rose-500 text-xs font-mono">
                        Keluar / Logout
                    </button>
                </form>
            </div>
        </div>
    </header>

    <div class="flex-1 flex min-h-0">
        {{-- LEFT COMMAND RAIL (Desktop Collapsible NOC Sidebar) --}}
        <aside class="flex-col shrink-0 hud-glass border-r border-slate-300/80 dark:border-cyan-500/20 transition-all duration-200 py-4 px-2.5 space-y-2"
               :class="[commandMode ? 'hidden' : 'hidden lg:flex', railExpanded ? 'w-56' : 'w-16']">
            <a href="{{ route('drone.index') }}"
               title="Portal Khusus Live Drone (Terpisah dari CCTV)"
               class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono border border-amber-500/40 bg-amber-500/10 text-amber-600 dark:text-amber-300 hover:bg-amber-500/20 transition-all">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                </svg>
                <span x-show="railExpanded" class="truncate font-semibold">Live Drone</span>
            </a>

            <button type="button" @click.prevent="switchMode('director')"
                    title="Broadcast Director Deck"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'director'
                        ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/50 font-semibold'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Director Deck</span>
            </button>

            <button type="button" @click.prevent="switchMode('grid')"
                    title="Grid Monitoring Wall"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'grid' && filters.category !== 'Favorit' && filters.category !== 'Sekitar Monas'
                        ? 'bg-cyan-500/15 text-cyan-700 dark:text-hudcyan border border-cyan-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Grid Wall</span>
            </button>

            <button type="button" @click.prevent="switchMode('map')"
                    title="Peta Taktis Radar GPS"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'map'
                        ? 'bg-cyan-500/15 text-cyan-700 dark:text-hudcyan border border-cyan-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
                </svg>
                <span x-show="railExpanded" class="truncate">Peta Radar</span>
            </button>

            <button type="button" @click.prevent="switchMode('selector')"
                    title="Aksi Cepat Pilih CCTV untuk Command Center"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'selector'
                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/50 font-semibold'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                </svg>
                <span x-show="railExpanded" class="truncate">Pilih CCTV <span x-show="selectedCameras.length > 0" x-text="'(' + selectedCameras.length + ')'"></span></span>
            </button>

            <button type="button" @click.prevent="viewMode = 'grid'; setCategory('Favorit')"
                    title="Pantauan Favorit"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'grid' && filters.category === 'Favorit'
                        ? 'bg-amber-500/15 text-amber-500 border border-amber-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Favorit (<span x-text="kpi.pinned"></span>)</span>
            </button>

            <button type="button" @click.prevent="viewMode = 'grid'; setCategory('Sekitar Monas')"
                    title="Sektor Sekitar Monas"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'grid' && filters.category === 'Sekitar Monas'
                        ? 'bg-cyan-500/15 text-cyan-700 dark:text-hudcyan border border-cyan-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Sekitar Monas</span>
            </button>

            <button type="button" @click.prevent="viewMode = 'grid'; setCategory('Sekitar Bundaran HI')"
                    title="Sektor Cepat Sekitar Bundaran HI"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'grid' && filters.category === 'Sekitar Bundaran HI'
                        ? 'bg-cyan-500/15 text-cyan-700 dark:text-hudcyan border border-cyan-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Sekitar Bundaran HI</span>
            </button>

            <button type="button" @click.prevent="viewMode = 'grid'; setCategory('Sekitar DPR MPR')"
                    title="Sektor Cepat Sekitar DPR MPR"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="viewMode === 'grid' && filters.category === 'Sekitar DPR MPR'
                        ? 'bg-cyan-500/15 text-cyan-700 dark:text-hudcyan border border-cyan-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Sekitar DPR MPR</span>
            </button>

            <div class="border-t border-slate-200 dark:border-slate-800 my-2"></div>

            <div class="space-y-1.5">
                <button type="button" @click.prevent="togglePatrol()"
                        :disabled="patrolScreening"
                        title="Auto-Patrol Director Deck (Skrining Kamera Aktif)"
                        class="w-full flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all disabled:opacity-60"
                        :class="patrolEnabled
                            ? 'bg-amber-500/15 text-amber-500 border border-amber-500/40'
                            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                    <svg class="w-5 h-5 shrink-0" :class="patrolScreening ? 'animate-spin text-amber-400' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span x-show="railExpanded" class="truncate"
                          x-text="patrolScreening ? 'Menskrining...' : (patrolEnabled ? ('Patrol (' + patrolCountdown + 's)') : ('Auto-Patrol (' + patrolInterval + 's)'))"></span>
                </button>
                <div x-show="railExpanded" class="grid grid-cols-2 gap-1 px-1">
                    <button type="button" @click.prevent="setPatrolInterval(30)"
                            class="py-1 rounded font-mono text-[10px] border transition-colors"
                            :class="patrolInterval === 30 ? 'border-amber-400 bg-amber-500/20 text-amber-300 font-bold' : 'border-slate-700 text-slate-400 hover:border-amber-500/40'">
                        30 Detik
                    </button>
                    <button type="button" @click.prevent="setPatrolInterval(60)"
                            class="py-1 rounded font-mono text-[10px] border transition-colors"
                            :class="patrolInterval === 60 ? 'border-amber-400 bg-amber-500/20 text-amber-300 font-bold' : 'border-slate-700 text-slate-400 hover:border-amber-500/40'">
                        60 Detik
                    </button>
                </div>
            </div>

            {{-- Auto-Refresh Stream Anti-Freeze --}}
            <div class="space-y-1.5">
                <button type="button" @click.prevent="refreshAllStreams()"
                        title="Segarkan Semua Stream CCTV Sekarang"
                        class="w-full flex items-center gap-3 px-2.5 py-2 rounded-lg text-xs font-mono transition-all text-cyan-600 dark:text-cyan-300 hover:bg-cyan-500/10 border border-cyan-500/30">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span x-show="railExpanded" class="truncate">Segarkan Stream</span>
                </button>
                <div x-show="railExpanded" class="grid grid-cols-4 gap-1 px-1">
                    <template x-for="m in [0, 1, 3, 5]" :key="m">
                        <button type="button" @click.prevent="setStreamRefresh(m)"
                                class="py-1 rounded font-mono text-[10px] border transition-colors"
                                :class="streamRefreshMinutes === m ? 'border-cyan-400 bg-cyan-500/20 text-cyan-300 font-bold' : 'border-slate-700 text-slate-400 hover:border-cyan-500/40'"
                                x-text="m === 0 ? 'Off' : (m + 'm')"></button>
                    </template>
                </div>
            </div>

            <button type="button" @click.prevent="toggleEcoMode()"
                    title="Mode Hemat Bandwidth (Klik untuk Putar)"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono transition-all"
                    :class="ecoMode
                        ? 'bg-emerald-500/15 text-emerald-500 border border-emerald-500/40'
                        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60'">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                </svg>
                <span x-show="railExpanded" class="truncate">Hemat Data</span>
            </button>

            <button type="button" @click.prevent="runHealthCheck()" :disabled="healthChecking"
                    title="Cari & Verifikasi CCTV Nyala (Online tampil depan, Offline turun paling akhir)"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono text-emerald-600 dark:text-emerald-300 hover:bg-emerald-500/10 border border-emerald-500/30 disabled:opacity-50 transition-all">
                <svg class="w-5 h-5 shrink-0" :class="healthChecking ? 'animate-pulse text-emerald-400' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span x-show="railExpanded" class="truncate" x-text="healthChecking ? 'Mencari Nyala...' : 'Cari CCTV Nyala'"></span>
            </button>

            <button x-show="isAdmin" type="button" @click.prevent="runRepairOffline(false)" :disabled="repairingOffline"
                    title="Perbaiki Otomatis Kamera Offline & YouTube Embed (Auto-Refresh Harian 06:00 WIB)"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono text-amber-600 dark:text-amber-300 hover:bg-amber-500/10 border border-amber-500/30 disabled:opacity-50 transition-all">
                <svg class="w-5 h-5 shrink-0" :class="repairingOffline ? 'animate-spin text-amber-400' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span x-show="railExpanded" class="truncate" x-text="repairingOffline ? 'Memperbaiki...' : ('Fix Offline (' + (kpi.offline || 0) + ')')"></span>
            </button>

            <button type="button" @click.prevent="dedupModalOpen = true"
                    title="Log Deduplikasi & Status Portal"
                    class="flex items-center gap-3 px-2.5 py-2.5 rounded-lg text-xs font-mono text-slate-600 dark:text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/60 transition-all">
                <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
                <span x-show="railExpanded" class="truncate">Log Deduplikasi</span>
            </button>
        </aside>

        {{-- MAIN COMMAND WORKSPACE --}}
        <main class="flex-1 min-w-0 mx-auto transition-all"
              :class="commandMode ? 'w-full max-w-none flex-1 min-h-0 flex flex-col p-2 gap-2 overflow-hidden bg-[radial-gradient(ellipse_at_top,_rgba(34,197,94,0.09),_transparent_65%)]' : 'w-full max-w-[1800px] px-3 sm:px-5 py-4 space-y-4'">

            {{-- COMPACT 1-ROW TELEMETRY KPI STRIP --}}
            <section x-show="!commandMode && viewMode !== 'director'"
                     class="hud-glass border border-slate-300/80 dark:border-cyan-500/25 rounded-xl px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px] sm:text-xs font-mono">
                <div class="flex flex-wrap items-center gap-x-3 sm:gap-x-4 gap-y-1">
                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-500 dark:text-slate-400">KAMERA:</span>
                        <span class="font-bold text-slate-900 dark:text-white" x-text="kpi.total_unique"></span>
                        <span class="hidden sm:inline text-[10px] text-cyan-600 dark:text-hudcyan" x-text="'(' + kpi.with_gps + ' GPS)'"></span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span class="text-slate-500 dark:text-slate-400">ONLINE:</span>
                        <span class="font-bold text-emerald-600 dark:text-hudemerald" x-text="kpi.online"></span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                        <span class="text-slate-500 dark:text-slate-400">OFFLINE:</span>
                        <span class="font-bold text-rose-600 dark:text-hudcrimson" x-text="kpi.offline"></span>
                    </div>
                    <div class="hidden md:flex items-center gap-1.5">
                        <span class="text-slate-500 dark:text-slate-400">CADANGAN:</span>
                        <span class="font-bold text-cyan-600 dark:text-hudcyan" x-text="kpi.backup_streams"></span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="hidden xl:inline text-[10px] text-slate-400">Shortcut: <kbd class="px-1 rounded bg-slate-800 text-cyan-300">/</kbd> Cari · <kbd class="px-1 rounded bg-slate-800 text-cyan-300">1-4</kbd> Sektor · <kbd class="px-1 rounded bg-slate-800 text-cyan-300">F</kbd> Layar Penuh</span>
                    <button type="button"
                            @click.prevent="filterExpanded = !filterExpanded"
                            class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-700 hover:border-cyan-500 text-[11px] text-slate-600 dark:text-slate-300 transition-colors">
                        <span x-text="filterExpanded ? 'Tutup Filter ▴' : 'Filter & Pencarian ▾'"></span>
                    </button>
                </div>
            </section>

            {{-- FILTER BAR & QUICK SECTORS (Compact & Anti-Duplikasi) --}}
            <section x-show="!commandMode" class="relative z-30 hud-glass border border-slate-300/80 dark:border-cyan-500/25 rounded-xl p-2.5 sm:p-3 space-y-2">
                <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-2">
                    <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 min-w-0">
                        {{-- Core Category Tabs (tanpa duplikasi sektor cepat) --}}
                        <div class="w-full sm:w-auto flex items-center overflow-x-auto no-scrollbar whitespace-nowrap rounded-lg bg-slate-200/80 dark:bg-slate-900/90 p-0.5 gap-0.5">
                            <template x-for="tab in ['Semua', 'Publik', 'Kantor', 'Favorit', 'Pilihan']" :key="tab">
                                <button type="button"
                                        @click.prevent="setCategory(tab)"
                                        class="shrink-0 px-2.5 py-1.5 rounded-md text-[11px] sm:text-xs font-semibold transition-all cursor-pointer"
                                        :class="filters.category === tab
                                            ? (tab === 'Pilihan' ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-slate-950 shadow' : 'bg-cyan-600 text-white dark:bg-cyan-500 dark:text-slate-950 shadow')
                                            : (tab === 'Pilihan' ? 'text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/15' : 'text-slate-600 dark:text-slate-300 hover:text-cyan-500')">
                                    <span x-text="tab === 'Pilihan'
                                        ? ('Pilihan (' + selectedCameras.length + ')')
                                        : (['Semua', 'Favorit'].includes(tab) ? tab : 'CCTV ' + tab)"></span>
                                </button>
                            </template>
                        </div>

                        {{-- Mobile/Tablet View Mode Switcher (pada Desktop sudah ada di Sidebar Kiri) --}}
                        <div class="grid grid-cols-4 w-full sm:w-auto sm:inline-flex lg:hidden rounded-lg border border-cyan-500/40 overflow-hidden">
                            <button type="button" @click.prevent="switchMode('director')"
                                    class="px-2 sm:px-2.5 py-1.5 text-[11px] sm:text-xs font-mono text-center transition-colors"
                                    :class="viewMode === 'director' ? 'bg-cyan-500 text-slate-950 font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-cyan-500/10'">
                                DIRECTOR
                            </button>
                            <button type="button" @click.prevent="switchMode('grid')"
                                    class="px-2 sm:px-2.5 py-1.5 text-[11px] sm:text-xs font-mono text-center transition-colors border-l border-cyan-500/25"
                                    :class="viewMode === 'grid' ? 'bg-cyan-600 text-white dark:bg-cyan-500 dark:text-slate-950 font-bold' : 'text-slate-500 dark:text-slate-300'">
                                GRID
                            </button>
                            <button type="button" @click.prevent="switchMode('map')"
                                    class="px-2 sm:px-2.5 py-1.5 text-[11px] sm:text-xs font-mono text-center transition-colors border-l border-cyan-500/25"
                                    :class="viewMode === 'map' ? 'bg-cyan-600 text-white dark:bg-cyan-500 dark:text-slate-950 font-bold' : 'text-slate-500 dark:text-slate-300'">
                                PETA
                            </button>
                            <button type="button" @click.prevent="switchMode('selector')"
                                    class="inline-flex items-center justify-center gap-1 px-2 sm:px-2.5 py-1.5 text-[11px] sm:text-xs font-mono transition-colors border-l border-cyan-500/25"
                                    :class="viewMode === 'selector' ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-slate-950 font-bold' : 'text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/10'">
                                <span>PILIH</span>
                                <span x-show="selectedCameras.length > 0" x-cloak
                                      class="px-1 rounded text-[10px] font-bold"
                                      :class="viewMode === 'selector' ? 'bg-slate-950/25 text-white dark:text-slate-950' : 'bg-emerald-500/20 text-emerald-600 dark:text-emerald-300'"
                                      x-text="selectedCameras.length"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Search + Dropdowns + Grid Switcher --}}
                    <div x-show="filterExpanded" x-collapse class="flex flex-wrap items-center gap-1.5 flex-1 xl:justify-end">
                        <div class="relative w-full sm:flex-1 sm:min-w-[180px] sm:max-w-xs">
                            <input type="text"
                                   x-ref="searchInput"
                                   x-model="filters.q"
                                   @input.debounce.350ms="onFilterChanged()"
                                   placeholder="Cari nama, kode CAM, lokasi... (/)"
                                   class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 pl-8 pr-3 py-1.5 text-xs font-mono focus:border-cyan-500 focus:outline-none">
                            <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>

                        @php
                            $searchableSelects = [
                                [
                                    'key' => 'country',
                                    'defaultLabel' => 'Semua Negara',
                                    'getter' => '() => filters.country',
                                    'setter' => "(v) => { filters.country = v; filters.region = 'ALL'; onFilterChanged(); }",
                                    'placeholder' => 'Ketik negara...',
                                    'width' => 'w-48',
                                    'options' => [
                                        ['value' => 'Indonesia', 'label' => 'Indonesia', 'group' => 'Nasional'],
                                        ['value' => 'Amerika Serikat', 'label' => 'Amerika Serikat', 'group' => 'Amerika'],
                                        ['value' => 'Kanada', 'label' => 'Kanada', 'group' => 'Amerika'],
                                        ['value' => 'Spanyol', 'label' => 'Spanyol', 'group' => 'Eropa'],
                                        ['value' => 'Inggris', 'label' => 'Inggris', 'group' => 'Eropa'],
                                        ['value' => 'Finlandia', 'label' => 'Finlandia', 'group' => 'Eropa'],
                                        ['value' => 'Islandia', 'label' => 'Islandia', 'group' => 'Eropa'],
                                        ['value' => 'Norwegia', 'label' => 'Norwegia', 'group' => 'Eropa'],
                                        ['value' => 'Italia', 'label' => 'Italia', 'group' => 'Eropa'],
                                        ['value' => 'Hong Kong', 'label' => 'Hong Kong', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Jepang', 'label' => 'Jepang', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Korea Selatan', 'label' => 'Korea Selatan', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Taiwan', 'label' => 'Taiwan', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Malaysia', 'label' => 'Malaysia', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Singapura', 'label' => 'Singapura', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Arab Saudi', 'label' => 'Arab Saudi', 'group' => 'Asia & Timur Tengah'],
                                        ['value' => 'Australia', 'label' => 'Australia', 'group' => 'Oseania'],
                                        ['value' => 'Selandia Baru', 'label' => 'Selandia Baru', 'group' => 'Oseania'],
                                    ],
                                ],
                                [
                                    'key' => 'region',
                                    'defaultLabel' => 'Semua Daerah',
                                    'getter' => '() => filters.region',
                                    'setter' => '(v) => { filters.region = v; onFilterChanged(); }',
                                    'placeholder' => 'Ketik nama daerah/kota...',
                                    'width' => 'w-64',
                                    'options' => array_merge(
                                        $domesticRegions->map(fn ($r) => ['value' => $r->region, 'label' => "{$r->region} ({$r->total})", 'group' => 'Indonesia'])->all(),
                                        $internationalRegions->map(fn ($r) => ['value' => $r->region, 'label' => "{$r->region} ({$r->total})", 'group' => 'Luar Negeri'])->all()
                                    ),
                                ],
                            ];
                        @endphp

                        @foreach($searchableSelects as $sel)
                            <div class="relative flex-1 min-w-[calc(50%-0.25rem)] sm:flex-initial sm:min-w-0"
                                 x-data="searchableFilter(@js($sel['options']), @js($sel['defaultLabel']), {{ $sel['getter'] }}, {{ $sel['setter'] }})"
                                 @click.outside="close()"
                                 @keydown.escape.window="close()">
                                <button type="button"
                                        @click.prevent="toggle()"
                                        class="w-full sm:w-auto inline-flex items-center justify-between gap-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-2.5 py-1.5 text-xs font-mono text-slate-700 dark:text-slate-200 hover:border-cyan-500 focus:border-cyan-500 focus:outline-none sm:max-w-[190px]">
                                    <span class="truncate" x-text="currentLabel()"></span>
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 transition-transform" :class="open ? 'rotate-180 text-cyan-400' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div x-show="open" x-cloak
                                     x-transition
                                     class="absolute left-0 top-full mt-1.5 w-[min(86vw,16rem)] sm:{{ $sel['width'] }} rounded-xl border border-slate-300 dark:border-cyan-500/40 bg-white dark:bg-slate-950 shadow-2xl p-2 z-50 space-y-1.5">
                                    <input type="text"
                                           x-ref="comboInput"
                                           x-model="query"
                                           @keydown.enter.prevent="pickFirst()"
                                           placeholder="{{ $sel['placeholder'] }}"
                                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 px-2.5 py-1.5 text-xs font-mono text-slate-900 dark:text-white focus:border-cyan-500 focus:outline-none">
                                    <div class="max-h-56 overflow-y-auto overscroll-contain space-y-0.5 font-mono text-[11px]">
                                        <button type="button"
                                                @click.prevent="pick('ALL')"
                                                class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-cyan-500/15 text-cyan-600 dark:text-cyan-300 font-semibold">
                                            {{ $sel['defaultLabel'] }}
                                        </button>
                                        <template x-for="opt in filtered()" :key="opt.value">
                                            <button type="button"
                                                    @click.prevent="pick(opt.value)"
                                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-cyan-500/15 text-slate-700 dark:text-slate-200 flex items-center justify-between gap-2">
                                                <span class="truncate" x-text="opt.label"></span>
                                                <span class="text-[9px] text-slate-400 shrink-0" x-text="opt.group"></span>
                                            </button>
                                        </template>
                                        <div x-show="filtered().length === 0" class="px-2.5 py-2 text-[11px] text-slate-400 italic">
                                            Tidak ditemukan.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        <select x-model="filters.status" @change="onFilterChanged()"
                                class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-2.5 py-1.5 text-xs font-mono focus:border-cyan-500 focus:outline-none">
                            <option value="ALL">Semua Status</option>
                            <option value="Online">Hanya Online</option>
                            <option value="Offline">Hanya Offline</option>
                        </select>

                        <div x-show="viewMode === 'grid'" class="inline-flex max-w-full overflow-x-auto no-scrollbar rounded-lg border border-slate-300 dark:border-slate-700">
                            <template x-for="g in ['1x1', '2x2', '3x3', '4x4', '5x5', '1+5']" :key="g">
                                <button type="button"
                                        @click.prevent="setGrid(g)"
                                        :title="g === '1+5' ? 'Layout L-Shape: 1 Kamera Utama Besar + 5 Samping' : ('Grid ' + g)"
                                        class="shrink-0 px-2 py-1.5 text-[11px] font-mono transition-colors"
                                        :class="gridMode === g
                                            ? 'bg-cyan-600 text-white dark:bg-cyan-500 dark:text-slate-950 font-bold'
                                            : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200/60 dark:hover:bg-slate-800'"
                                        x-text="g"></button>
                            </template>
                        </div>

                        <select x-show="viewMode === 'grid'"
                                x-model="customPerPage"
                                @change="setPerPage($event.target.value)"
                                title="Jumlah Kamera per Halaman"
                                class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-2.5 py-1.5 text-xs font-mono focus:border-cyan-500 focus:outline-none">
                            <option value="8">8 Kamera / Hal</option>
                            <option value="12">12 Kamera / Hal</option>
                            <option value="16">16 Kamera / Hal</option>
                        </select>

                        <button type="button"
                                @click.prevent="forceRefresh()"
                                title="Refresh Data dari Server"
                                class="p-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-cyan-500">
                            <svg class="w-4 h-4" :class="loading ? 'animate-spin' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Quick-Jump Tactical Sector Pills --}}
                <div class="pt-1.5 border-t border-slate-200/70 dark:border-slate-800/80 flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-0.5">
                    <span class="font-mono text-[10px] uppercase tracking-wider text-slate-400 shrink-0 mr-1">SEKTOR:</span>
                    <template x-for="sec in ['ALL', 'Sekitar Monas', 'Sekitar DPR MPR', 'Sekitar Bundaran HI', 'Kota Bogor', 'Kota Bandung', 'Kota Surakarta', 'Kota Magelang', 'DKI Jakarta', 'Kota Depok', 'Kota Malang', 'Batam', 'Surabaya', 'Bali', 'Jepang', 'Korea Selatan', 'Spanyol', 'Kanada', 'Islandia', 'Amerika Serikat (Iowa)', 'Amerika Serikat (Florida)', 'Hong Kong', 'Inggris (London)', 'Arab Saudi', 'Selandia Baru']" :key="sec">
                        <button type="button"
                                @click.prevent="quickSector(sec)"
                                class="shrink-0 px-2.5 py-0.5 rounded-full font-mono text-[11px] border transition-all cursor-pointer"
                                :class="((sec === 'Sekitar Bundaran HI' || sec === 'Sekitar Monas' || sec === 'Sekitar DPR MPR') ? filters.category === sec : (filters.region === sec && filters.category === 'Semua'))
                                    ? 'bg-cyan-500/20 border-cyan-400 text-cyan-700 dark:text-hudcyan font-semibold'
                                    : 'border-slate-300/70 dark:border-slate-700/80 text-slate-600 dark:text-slate-400 hover:border-cyan-500/60 hover:text-cyan-400'"
                                x-text="sec === 'ALL' ? 'Semua Sektor' : sec"></button>
                    </template>
                </div>

                {{-- Saved Cross-Sector Board Presets --}}
                <div x-show="boardPresets().length > 0 || selectedCameras.length > 0" x-cloak
                     class="pt-2 border-t border-slate-200/60 dark:border-slate-800/70 flex flex-wrap items-center gap-1.5 font-mono text-[11px]">
                    <span class="text-[10px] uppercase tracking-wider text-emerald-500 font-bold mr-1">BOARD CAMPURAN:</span>
                    <template x-for="(bp, bpIdx) in boardPresets()" :key="'bp-' + bpIdx">
                        <div class="inline-flex items-center rounded-full border border-emerald-500/45 bg-emerald-500/10 overflow-hidden">
                            <button type="button" @click.prevent="applyBoardPreset(bp)"
                                    class="px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-500/20 font-semibold"
                                    x-text="bp.name + ' (' + (bp.ids?.length || 0) + ')'"></button>
                            <button type="button" @click.prevent="deleteBoardPreset(bp.name)"
                                    title="Hapus Board"
                                    class="px-1.5 py-0.5 text-rose-400 hover:bg-rose-500/20 border-l border-emerald-500/30">✕</button>
                        </div>
                    </template>
                    <div x-show="selectedCameras.length > 0" class="flex items-center gap-1.5 w-full sm:w-auto sm:ml-auto">
                        <input type="text" x-model="presetNameInput" maxlength="40" placeholder="Nama board (mis: Jalur VIP)"
                               class="flex-1 sm:flex-initial rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-2 py-1 sm:py-0.5 text-[11px] sm:w-40 focus:border-emerald-500 focus:outline-none">
                        <button type="button" @click.prevent="saveSelectedBoardPreset()" :disabled="presetSaving"
                                class="shrink-0 px-2.5 py-1 sm:py-0.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-semibold disabled:opacity-50">
                            + Simpan Board (<span x-text="selectedCameras.length"></span>)
                        </button>
                    </div>
                </div>
            </section>

            {{-- VIEW MODE 0: BROADCAST DIRECTOR DECK (OPSI 8) --}}
            <section x-show="!commandMode && viewMode === 'director'" x-cloak class="space-y-3">
                {{-- Top Stage: Giant Program Monitor (9 cols) + Director Deck (3 cols) --}}
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
                    {{-- Giant Program Monitor --}}
                    <div id="director-stage"
                         class="lg:col-span-9 rounded-2xl border border-amber-500/45 bg-slate-950 text-slate-100 shadow-2xl overflow-hidden flex flex-col">
                        {{-- Program Monitor Top Bar --}}
                        <div class="px-3 py-2 sm:px-4 sm:py-2.5 bg-[#0C0E14] border-b border-amber-500/25 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded bg-rose-600 text-white font-mono text-[11px] font-bold tracking-wider shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                                    ON AIR
                                </span>
                                <h2 class="text-sm sm:text-base font-bold text-white truncate"
                                    x-text="directorCam ? directorCam.name : 'Memuat Program Monitor...'"></h2>
                            </div>
                            <div class="flex items-center gap-2 font-mono text-[11px] shrink-0">
                                <span class="px-2 py-0.5 rounded bg-amber-500/15 border border-amber-500/35 text-amber-300"
                                      x-text="directorCam ? (directorCam.stream_type + ' · ' + directorCam.camera_code) : 'STANDBY'"></span>
                                <button type="button" @click.prevent="stepDirector(-1)" title="Kamera Sebelumnya"
                                        class="px-2 py-1 rounded border border-slate-700 hover:border-amber-400 text-slate-200 transition-colors cursor-pointer">&lsaquo; Prev</button>
                                <button type="button" @click.prevent="stepDirector(1)" title="Kamera Berikutnya"
                                        class="px-2 py-1 rounded border border-slate-700 hover:border-amber-400 text-slate-200 transition-colors cursor-pointer">Next &rsaquo;</button>
                            </div>
                        </div>

                        {{-- Program Monitor Live Viewport --}}
                        <div class="relative aspect-video w-full bg-[#050608] flex items-center justify-center overflow-hidden">
                            <template x-if="!directorCam && !loading">
                                <div class="text-center p-6 space-y-2">
                                    <p class="font-mono text-sm text-amber-400">TIDAK ADA KAMERA SESUAI FILTER</p>
                                    <p class="text-xs text-slate-400">Pilih sektor di panel Director Deck atau klik Reset Sektor.</p>
                                </div>
                            </template>

                            <template x-if="directorCam && directorCam.status === 'Offline'">
                                <div class="text-center p-6 space-y-2">
                                    <span class="inline-block px-3 py-1 rounded bg-rose-600/20 border border-rose-500/40 text-rose-400 font-mono text-xs font-bold">NO SIGNAL // OFFLINE</span>
                                    <p class="text-xs text-slate-400" x-text="directorCam.name"></p>
                                </div>
                            </template>

                            <template x-if="directorCam && directorCam.status !== 'Offline' && (directorCam.stream_type === 'HLS' || directorCam.stream_type === 'RTSP_BRIDGE' || directorCam.stream_type === 'MP4')">
                                <video id="director-video"
                                       class="w-full h-full object-contain bg-black"
                                       autoplay muted playsinline controls></video>
                            </template>

                            <template x-if="directorCam && directorCam.status !== 'Offline' && directorCam.stream_type === 'MJPEG'">
                                <img :src="directorMjpegUrl()"
                                     :alt="directorCam.name"
                                     class="w-full h-full object-contain bg-black">
                            </template>

                            <template x-if="directorCam && directorCam.status !== 'Offline' && (directorCam.stream_type === 'Embed' || directorCam.stream_type === 'WebRTC' || directorCam.stream_type === 'Custom')">
                                <iframe :src="directorPlaybackUrl()"
                                        class="w-full h-full border-0 bg-black"
                                        allow="autoplay; fullscreen; picture-in-picture"
                                        referrerpolicy="strict-origin-when-cross-origin"
                                        allowfullscreen></iframe>
                            </template>
                        </div>

                        {{-- Program Monitor Bottom Telemetry & Action Bar --}}
                        <div class="px-4 py-2.5 bg-[#0C0E14] border-t border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs font-mono">
                            <div class="text-slate-300 truncate min-w-0">
                                <span class="text-amber-400" x-text="directorCam ? (directorCam.region || 'Umum') : '-'"></span>
                                <span class="mx-1.5 text-slate-600">·</span>
                                <span x-text="directorCam ? (directorCam.location || directorCam.source_portal) : '-'"></span>
                            </div>
                            <div x-show="directorCam" class="flex flex-wrap items-center gap-1.5 shrink-0">
                                <button type="button" @click.prevent="snapshotDirector()"
                                        class="px-2.5 py-1 rounded-md bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 transition-colors cursor-pointer">
                                    Snapshot
                                </button>
                                <button type="button" @click.prevent="recordDirectorClip()"
                                        class="px-2.5 py-1 rounded-md border transition-colors cursor-pointer font-semibold"
                                        :class="clipRecording ? 'bg-rose-600 border-rose-400 text-white animate-pulse' : 'bg-rose-500/15 hover:bg-rose-500/25 border-rose-500/40 text-rose-300'">
                                    <span x-text="clipRecording ? ('● REC ' + clipSecondsLeft + 's') : '● Rekam 15s'"></span>
                                </button>
                                <button type="button" @click.prevent="toggleDirectorProxy()"
                                        class="px-2.5 py-1 rounded-md border transition-colors cursor-pointer"
                                        :class="directorProxyForced ? 'bg-amber-500/20 border-amber-400 text-amber-300 font-semibold' : 'bg-slate-800 border-slate-700 text-slate-200 hover:border-amber-400'">
                                    <span x-text="directorProxyForced ? 'Proxy: ON' : 'Paksa Proxy'"></span>
                                </button>
                                <button type="button" @click.prevent="toggleSelectCamera(directorCam)"
                                        class="px-2.5 py-1 rounded-md border transition-colors cursor-pointer font-semibold"
                                        :class="directorCam && isCameraSelected(directorCam.id) ? 'bg-emerald-500 text-slate-950 border-emerald-400' : 'bg-emerald-500/15 hover:bg-emerald-500/25 border-emerald-500/40 text-emerald-300'">
                                    <span x-text="directorCam && isCameraSelected(directorCam.id) ? '✓ Di Command' : '+ Pilih Command'"></span>
                                </button>
                                <button x-show="isAdmin" type="button" @click.prevent="togglePinCamera(directorCam)"
                                        class="px-2.5 py-1 rounded-md border transition-colors cursor-pointer"
                                        :class="directorCam && directorCam.is_pinned ? 'bg-amber-500 text-slate-950 border-amber-400 font-bold' : 'bg-slate-800 border-slate-700 text-slate-200 hover:border-amber-400'">
                                    <span x-text="directorCam && directorCam.is_pinned ? 'Favorit ★' : 'Pin Favorit'"></span>
                                </button>
                                <button type="button" @click.prevent="openFocus(directorCam)"
                                        class="px-2.5 py-1 rounded-md bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-500/40 text-cyan-300 transition-colors cursor-pointer">
                                    Log Insiden
                                </button>
                                <button type="button" @click.prevent="fullscreenDirector()"
                                        class="px-2.5 py-1 rounded-md bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold transition-colors cursor-pointer">
                                    Fullscreen
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Right Panel: Director Deck Controls & Live KPIs --}}
                    <div class="lg:col-span-3 rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-white/90 dark:bg-[#0C0E14] p-3.5 flex flex-col justify-between gap-3 shadow-xl">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                                <span class="font-mono text-xs font-bold tracking-wider text-amber-600 dark:text-amber-400">DIRECTOR DECK</span>
                                <span class="font-mono text-[10px] text-slate-500 dark:text-slate-400" x-text="liveClock"></span>
                            </div>

                            {{-- Compact 2x2 Real-Time KPI Grid --}}
                            <div class="grid grid-cols-2 gap-1.5 font-mono">
                                <div class="rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 px-2.5 py-2">
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400">TOTAL</div>
                                    <div class="text-base font-bold text-slate-900 dark:text-white" x-text="kpi.total_unique"></div>
                                </div>
                                <div class="rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 px-2.5 py-2">
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400">ONLINE</div>
                                    <div class="text-base font-bold text-emerald-600 dark:text-emerald-400" x-text="kpi.online"></div>
                                </div>
                                <div class="rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 px-2.5 py-2">
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400">OFFLINE</div>
                                    <div class="text-base font-bold text-rose-600 dark:text-rose-400" x-text="kpi.offline"></div>
                                </div>
                                <div class="rounded-xl bg-slate-100 dark:bg-slate-900/90 border border-slate-200 dark:border-slate-800 px-2.5 py-2">
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400">DUPLIKAT</div>
                                    <div class="text-base font-bold text-amber-600 dark:text-amber-400" x-text="kpi.dedup_filtered"></div>
                                </div>
                            </div>

                            {{-- Custom Watch Presets (Moved Above the Fold!) --}}
                            <div class="space-y-1.5 p-2.5 rounded-xl bg-amber-500/5 border border-amber-500/30">
                                <p class="font-mono text-[10px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">PRESET PANTAUAN KUSTOM</p>
                                <form @submit.prevent="saveCurrentPreset()" class="flex items-center gap-1.5">
                                    <input type="text"
                                           x-model="presetNameInput"
                                           maxlength="40"
                                           placeholder="Nama preset (mis: Jalur VIP)"
                                           class="flex-1 min-w-0 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-[11px] font-mono focus:border-amber-400 focus:outline-none">
                                    <button type="submit"
                                            :disabled="presetSaving"
                                            class="px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-mono text-[11px] font-bold disabled:opacity-50 shrink-0 cursor-pointer">
                                        + Simpan
                                    </button>
                                </form>
                                <div x-show="customPresets.length > 0" class="flex flex-wrap gap-1.5 pt-1">
                                    <template x-for="(pr, pIdx) in customPresets" :key="'preset-' + pIdx">
                                        <div class="inline-flex items-center rounded-md border border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300 text-[10px] font-mono overflow-hidden">
                                            <button type="button"
                                                    @click.prevent="applyPreset(pr)"
                                                    class="px-2 py-1 hover:bg-amber-500/25 cursor-pointer truncate max-w-[120px] font-semibold"
                                                    x-text="pr.name"></button>
                                            <button type="button"
                                                    @click.prevent="deletePreset(pIdx)"
                                                    title="Hapus preset"
                                                    class="px-1.5 py-1 border-l border-amber-500/30 hover:bg-rose-500/20 hover:text-rose-400 cursor-pointer">&times;</button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- Quick Sector Switching Buttons --}}
                            <div class="space-y-1.5">
                                <p class="font-mono text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400">SEKTOR PRIORITAS</p>
                                <div class="grid grid-cols-2 gap-1.5 font-mono text-[11px]">
                                    <button type="button" @click.prevent="quickSector('Sekitar Monas')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Sekitar Monas' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Sekitar Monas
                                    </button>
                                    <button type="button" @click.prevent="quickSector('Sekitar DPR MPR')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Sekitar DPR MPR' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Sekitar DPR MPR
                                    </button>
                                    <button type="button" @click.prevent="quickSector('Sekitar Bundaran HI')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Sekitar Bundaran HI' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Sekitar Bundaran HI
                                    </button>
                                    <button type="button" @click.prevent="quickSector('DKI Jakarta')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.region === 'DKI Jakarta' && filters.category === 'Semua' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        DKI Jakarta
                                    </button>
                                    <button type="button" @click.prevent="quickSector('Kota Bandung')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.region === 'Kota Bandung' && filters.category === 'Semua' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Kota Bandung
                                    </button>
                                    <button type="button" @click.prevent="setCategory('Pilihan')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Pilihan' ? 'bg-emerald-500 text-slate-950 border-emerald-400 font-bold' : 'bg-emerald-500/10 border-emerald-500/40 text-emerald-700 dark:text-emerald-300 hover:border-emerald-400'">
                                        CCTV Pilihan (<span x-text="selectedCameras.length"></span>)
                                    </button>
                                    <button type="button" @click.prevent="setCategory('Favorit')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Favorit' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Favorit (<span x-text="kpi.pinned"></span>)
                                    </button>
                                    <button type="button" @click.prevent="quickSector('ALL')"
                                            class="px-2.5 py-1.5 rounded-lg border text-left transition-all cursor-pointer truncate"
                                            :class="filters.category === 'Semua' && filters.region === 'ALL' ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-cyan-500/60'">
                                        Semua Kamera
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- Bottom Deck Actions --}}
                        <div class="space-y-2 pt-3 border-t border-slate-200 dark:border-slate-800 font-mono text-xs">
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button" @click.prevent="switchMode('grid')"
                                        class="px-2.5 py-2 rounded-lg bg-slate-100 dark:bg-slate-900 hover:border-cyan-500 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 transition-colors cursor-pointer">
                                    Grid Wall
                                </button>
                                <button type="button" @click.prevent="switchMode('map')"
                                        class="px-2.5 py-2 rounded-lg bg-slate-100 dark:bg-slate-900 hover:border-cyan-500 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 transition-colors cursor-pointer">
                                    Peta Radar
                                </button>
                            </div>
                            <a href="{{ route('api.incidents.export') }}"
                               class="block w-full text-center px-3 py-2 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/40 text-emerald-700 dark:text-emerald-300 font-semibold transition-colors">
                                Export Laporan Insiden (CSV)
                            </a>
                            <button type="button" @click.prevent="togglePatrol()"
                                    :disabled="patrolScreening"
                                    class="w-full px-3 py-2 rounded-lg border font-semibold transition-colors cursor-pointer disabled:opacity-60"
                                    :class="patrolEnabled ? 'bg-amber-500/20 border-amber-400 text-amber-600 dark:text-amber-300' : 'bg-slate-100 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300'">
                                <span x-text="patrolScreening ? 'MENSKRINING KAMERA AKTIF...' : (patrolEnabled ? ('AUTO-PATROL AKTIF (' + patrolCountdown + 's)') : 'AKTIFKAN AUTO-PATROL')"></span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Bottom Live Filmstrip Selector --}}
                <div class="rounded-2xl border border-slate-300/80 dark:border-slate-800 bg-white/90 dark:bg-[#0C0E14] p-3 space-y-2.5 shadow-xl">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 font-mono text-xs">
                            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                            <span class="font-bold text-slate-800 dark:text-white">FILMSTRIP KAMERA</span>
                            <span class="text-slate-500 dark:text-slate-400" x-text="'(' + cameras.length + ' tampil · Hal ' + meta.current_page + '/' + meta.last_page + ')'"></span>
                        </div>
                        <div x-show="meta.last_page > 1" class="inline-flex items-center gap-1 font-mono text-xs">
                            <button type="button" @click.prevent="goToPage(meta.current_page - 1)" :disabled="meta.current_page <= 1"
                                    class="px-2.5 py-1 rounded-md border border-slate-300 dark:border-slate-700 disabled:opacity-40 hover:border-amber-400 cursor-pointer">&lsaquo; Hal Sebelumnya</button>
                            <button type="button" @click.prevent="goToPage(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page"
                                    class="px-2.5 py-1 rounded-md border border-slate-300 dark:border-slate-700 disabled:opacity-40 hover:border-amber-400 cursor-pointer">Hal Berikutnya &rsaquo;</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-2.5">
                        <template x-for="cam in cameras" :key="'film-' + cam.id">
                            <div @click="selectDirectorCam(cam)"
                                 :style="cam.status === 'Offline' ? 'order: 99;' : 'order: 1;'"
                                 class="text-left rounded-xl p-2.5 border transition-all cursor-pointer flex flex-col justify-between gap-2 min-h-[88px]"
                                 :class="directorCam && directorCam.id === cam.id
                                     ? 'bg-amber-500/15 border-2 border-amber-400 shadow-[0_0_15px_rgba(245,158,11,0.2)]'
                                     : (isCameraSelected(cam.id)
                                         ? 'bg-emerald-500/10 border-emerald-500/60 hover:border-emerald-400'
                                         : 'bg-slate-100/90 dark:bg-slate-900/80 border-slate-200 dark:border-slate-800 hover:border-cyan-500/60')">
                                <div class="flex items-center justify-between gap-1 font-mono text-[10px]">
                                    <span class="font-bold"
                                          :class="directorCam && directorCam.id === cam.id ? 'text-amber-500 dark:text-amber-400' : (cam.status === 'Offline' ? 'text-rose-500' : 'text-emerald-600 dark:text-emerald-400')"
                                          x-text="directorCam && directorCam.id === cam.id ? '● ON AIR' : (cam.status === 'Offline' ? '● OFF' : '● LIVE')"></span>
                                    <button type="button"
                                            @click.stop.prevent="toggleSelectCamera(cam)"
                                            :title="isCameraSelected(cam.id) ? 'Lepas dari Command Center' : 'Pilih untuk Command Center'"
                                            class="px-1.5 py-0.5 rounded border text-[9px] font-bold transition-colors"
                                            :class="isCameraSelected(cam.id)
                                                ? 'bg-emerald-500 text-slate-950 border-emerald-400'
                                                : 'border-slate-300 dark:border-slate-700 text-slate-500 dark:text-slate-300 hover:border-emerald-400 hover:text-emerald-400'"
                                            x-text="isCameraSelected(cam.id) ? '✓ CMD' : '+ CMD'"></button>
                                </div>
                                <div>
                                    <p class="text-xs font-semibold text-slate-900 dark:text-white line-clamp-1" x-text="cam.name"></p>
                                    <p class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate" x-text="(cam.region || cam.source_portal) + ' · ' + cam.stream_type"></p>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </section>

            {{-- VIEW MODE 4: AKSI CEPAT PILIH CCTV COMMAND CENTER --}}
            <section x-show="!commandMode && viewMode === 'selector'" x-cloak class="space-y-4">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
                    {{-- Left 8 cols: Fast Lightweight CCTV Picker Catalog --}}
                    <div class="xl:col-span-8 hud-glass hud-bracket border border-emerald-500/35 rounded-2xl p-4 space-y-3.5 shadow-xl">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                    <h2 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Aksi Cepat Pilih Kamera CCTV</h2>
                                </div>
                                <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">
                                    Pilih kamera sebanyak yang Anda butuhkan (tanpa batas) dari sektor/fitur mana saja, lalu tampilkan sekaligus di Grid, Director, Peta, atau Command Center.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                <button type="button"
                                        @click.prevent="selectAllFiltered(true)"
                                        :disabled="bulkSelecting || filters.category === 'Pilihan'"
                                        title="Tambahkan semua kamera Online yang sesuai filter/sektor aktif (lintas semua halaman)"
                                        class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold disabled:opacity-40 transition-colors cursor-pointer">
                                    <span x-text="bulkSelecting ? 'Memilih...' : '+ Pilih Semua Online (Filter Ini)'"></span>
                                </button>
                                <button type="button"
                                        @click.prevent="selectAllFiltered(false)"
                                        :disabled="bulkSelecting || filters.category === 'Pilihan'"
                                        title="Tambahkan seluruh kamera yang sesuai filter/sektor aktif"
                                        class="px-2.5 py-1.5 rounded-lg border border-cyan-500/45 bg-cyan-500/10 hover:bg-cyan-500/20 text-cyan-700 dark:text-cyan-300 font-semibold disabled:opacity-40 transition-colors cursor-pointer">
                                    + Pilih Semua Sektor
                                </button>
                                <button type="button"
                                        @click.prevent="selectVisibleCameras()"
                                        :disabled="cameras.length === 0"
                                        class="px-2.5 py-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 font-semibold disabled:opacity-40 transition-colors cursor-pointer">
                                    + Halaman Ini
                                </button>
                                <span class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 text-[11px]"
                                      x-text="'Hal ' + meta.current_page + '/' + meta.last_page + ' · ' + meta.total + ' kamera'"></span>
                            </div>
                        </div>

                        <div x-show="loading && cameras.length === 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                            <template x-for="i in 6" :key="'sel-skel-' + i">
                                <div class="h-28 rounded-xl bg-slate-200/70 dark:bg-slate-900/70 animate-pulse border border-slate-300/60 dark:border-slate-800"></div>
                            </template>
                        </div>

                        <div x-show="!loading && cameras.length === 0" class="py-10 text-center space-y-1.5">
                            <p class="font-mono text-xs font-bold text-slate-700 dark:text-slate-200">TIDAK ADA KAMERA SESUAI FILTER</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Ubah pencarian atau pilih sektor cepat di atas untuk menemukan kamera.</p>
                        </div>

                        <div x-show="cameras.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                            <template x-for="cam in cameras" :key="'pick-' + cam.id">
                                <div class="rounded-xl border p-3 flex flex-col justify-between gap-2.5 transition-all duration-200"
                                     :class="isCameraSelected(cam.id)
                                         ? 'bg-emerald-500/10 border-emerald-400 shadow-[0_0_16px_rgba(16,185,129,0.18)]'
                                         : 'bg-white/85 dark:bg-slate-900/80 border-slate-200 dark:border-slate-800 hover:border-cyan-500/60'">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between gap-1.5 font-mono text-[10px]">
                                            <span class="inline-flex items-center gap-1 font-bold"
                                                  :class="cam.status === 'Online' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500'">
                                                <span class="w-1.5 h-1.5 rounded-full"
                                                      :class="cam.status === 'Online' ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                                <span x-text="cam.status"></span>
                                            </span>
                                            <div class="flex items-center gap-1">
                                                <span x-show="isCameraSelected(cam.id)"
                                                      class="px-1.5 py-0.5 rounded bg-emerald-500 text-slate-950 font-bold"
                                                      x-text="'#' + (selectedCameraIndex(cam.id) + 1)"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300"
                                                      x-text="cam.stream_type"></span>
                                            </div>
                                        </div>
                                        <h3 class="text-xs sm:text-sm font-semibold text-slate-900 dark:text-white leading-snug line-clamp-2" x-text="cam.name"></h3>
                                        <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate"
                                           x-text="(cam.region || 'Umum') + ' · ' + (cam.camera_code || '')"></p>
                                    </div>

                                    <div class="flex items-center gap-1.5 pt-2 border-t border-slate-200/80 dark:border-slate-800/80 font-mono text-[11px]">
                                        <button type="button"
                                                @click.prevent="toggleSelectCamera(cam)"
                                                class="flex-1 py-1.5 px-2.5 rounded-lg border font-bold transition-all cursor-pointer"
                                                :class="isCameraSelected(cam.id)
                                                    ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950 border-emerald-400'
                                                    : 'bg-slate-100 dark:bg-slate-950 hover:border-emerald-400 text-slate-700 dark:text-slate-200 border-slate-300 dark:border-slate-700'">
                                            <span x-text="isCameraSelected(cam.id) ? '✓ Terpilih' : '+ Pilih'"></span>
                                        </button>
                                        <button type="button"
                                                @click.prevent="openSelectorPreview(cam)"
                                                title="Pratinjau Live Kamera Ini"
                                                class="py-1.5 px-2.5 rounded-lg border border-cyan-500/40 bg-cyan-500/10 hover:bg-cyan-500/20 text-cyan-700 dark:text-cyan-300 font-semibold transition-colors cursor-pointer">
                                            Lihat
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Compact Selector Pagination --}}
                        <div x-show="meta.last_page > 1" class="pt-3 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 font-mono text-xs">
                            <span class="text-slate-500 dark:text-slate-400"
                                  x-text="'Halaman ' + meta.current_page + ' dari ' + meta.last_page"></span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click.prevent="goToPage(meta.current_page - 1)" :disabled="meta.current_page <= 1"
                                        class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-700 disabled:opacity-40 hover:border-emerald-400 cursor-pointer">
                                    &lsaquo; Prev
                                </button>
                                <button type="button" @click.prevent="goToPage(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page"
                                        class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-700 disabled:opacity-40 hover:border-emerald-400 cursor-pointer">
                                    Next &rsaquo;
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Right 4 cols: Selected Command Center Queue Dock --}}
                    <div class="xl:col-span-4 xl:sticky xl:top-20 hud-glass hud-bracket border border-cyan-500/40 rounded-2xl p-4 space-y-3.5 shadow-xl">
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div>
                                <p class="font-mono text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">
                                    CCTV PILIHAN (TANPA BATAS)
                                </p>
                                <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400"
                                   x-text="selectedCameras.length + ' kamera terpilih · ' + adaptiveGridHint()"></p>
                            </div>
                            <button type="button"
                                    x-show="selectedCameras.length > 0"
                                    @click.prevent="clearSelectedCameras()"
                                    class="px-2 py-1 rounded-lg border border-rose-500/40 text-rose-500 hover:bg-rose-500/15 font-mono text-[10px] font-semibold transition-colors cursor-pointer">
                                Kosongkan
                            </button>
                        </div>

                        <div x-show="selectedCameras.length > 6">
                            <input type="text"
                                   x-model="selectedQueueSearch"
                                   placeholder="Cari di daftar pilihan Anda..."
                                   class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono focus:border-emerald-400 focus:outline-none">
                        </div>

                        <div x-show="selectedCameras.length === 0"
                             class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-6 text-center space-y-1.5">
                            <svg class="w-8 h-8 mx-auto text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2" />
                            </svg>
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">Belum Ada CCTV Dipilih</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                Klik <strong>+ Pilih</strong> atau <strong>+ Pilih Semua Online (Filter Ini)</strong> di sebelah kiri untuk menyusun daftar CCTV pilihan Anda tanpa batas.
                            </p>
                        </div>

                        <div x-show="selectedCameras.length > 0" class="max-h-[42vh] overflow-y-auto space-y-2 pr-1">
                            <template x-for="scam in filteredSelectedCameras()" :key="'sel-item-' + scam.id">
                                <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white/80 dark:bg-slate-950/75 px-3 py-2 flex items-center justify-between gap-2">
                                    <div class="min-w-0 flex items-center gap-2">
                                        <span class="w-6 h-5 rounded-md bg-emerald-500/20 border border-emerald-500/40 text-emerald-600 dark:text-emerald-300 font-mono text-[10px] font-bold flex items-center justify-center shrink-0"
                                              x-text="selectedCameraIndex(scam.id) + 1"></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-900 dark:text-white truncate" x-text="scam.name"></p>
                                            <p class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate"
                                               x-text="(scam.region || 'Umum') + ' · ' + scam.camera_code"></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0 font-mono text-[10px]">
                                        <button type="button" @click.prevent="openSelectorPreview(scam)" title="Pratinjau Live"
                                                class="p-1 rounded border border-cyan-500/30 text-cyan-500 hover:bg-cyan-500/15 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        <button type="button" @click.prevent="moveSelectedCamera(selectedCameraIndex(scam.id), -1)" :disabled="selectedCameraIndex(scam.id) === 0" title="Geser Naik"
                                                class="px-1.5 py-1 rounded border border-slate-300 dark:border-slate-700 text-slate-500 dark:text-slate-300 disabled:opacity-30 hover:border-cyan-400 cursor-pointer">&uarr;</button>
                                        <button type="button" @click.prevent="moveSelectedCamera(selectedCameraIndex(scam.id), 1)" :disabled="selectedCameraIndex(scam.id) === selectedCameras.length - 1" title="Geser Turun"
                                                class="px-1.5 py-1 rounded border border-slate-300 dark:border-slate-700 text-slate-500 dark:text-slate-300 disabled:opacity-30 hover:border-cyan-400 cursor-pointer">&darr;</button>
                                        <button type="button" @click.prevent="removeSelectedCamera(scam.id)" title="Hapus dari pilihan"
                                                class="px-1.5 py-1 rounded border border-rose-500/40 text-rose-400 hover:bg-rose-500/15 cursor-pointer">&times;</button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="space-y-2 pt-3 border-t border-slate-200 dark:border-slate-800 font-mono">
                            <button type="button"
                                    @click.prevent="launchSelectedCommandCenter(false)"
                                    :disabled="selectedCameras.length === 0"
                                    class="w-full py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg disabled:opacity-40 transition-all cursor-pointer flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                <span x-text="'Tampilkan di Command Center (' + selectedCameras.length + ')'"></span>
                            </button>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button"
                                        @click.prevent="viewSelectedInMode('grid')"
                                        :disabled="selectedCameras.length === 0"
                                        class="py-2 px-2.5 rounded-xl border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-700 dark:text-cyan-300 font-semibold text-[11px] disabled:opacity-40 transition-all cursor-pointer">
                                    Tampil di Grid
                                </button>
                                <button type="button"
                                        @click.prevent="viewSelectedInMode('director')"
                                        :disabled="selectedCameras.length === 0"
                                        class="py-2 px-2.5 rounded-xl border border-amber-500/50 bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 font-semibold text-[11px] disabled:opacity-40 transition-all cursor-pointer">
                                    Tampil di Director
                                </button>
                            </div>
                            <button type="button"
                                    @click.prevent="launchSelectedCommandCenter(true)"
                                    :disabled="selectedCameras.length === 0"
                                    class="w-full py-2 px-3 rounded-xl bg-cyan-600/90 hover:bg-cyan-500 text-white font-semibold text-xs disabled:opacity-40 transition-all cursor-pointer">
                                Tampilkan di TV Wall 24H
                            </button>
                            <p class="text-[10px] text-center text-slate-500 dark:text-slate-400">
                                Pilihan tersimpan otomatis &amp; langsung tersedia di tab <strong>CCTV Pilihan</strong> (Grid, Director, Peta, Command Center).
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            {{-- VIEW MODE 1: INTERACTIVE TACTICAL RADAR MAP --}}
            <section x-show="viewMode === 'map'" x-cloak class="hud-glass hud-bracket border border-cyan-500/35 rounded-xl overflow-hidden shadow-2xl">
                <div class="px-4 py-2.5 border-b border-slate-200 dark:border-cyan-500/20 flex flex-wrap items-center justify-between gap-2 text-xs font-mono">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-cyan-600 dark:text-hudcyan font-semibold">RADAR GEOSPASIAL // KLIK PIN UNTUK BUKA LIVE FEED</span>
                        <span class="px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-600 dark:text-hudemerald border border-emerald-500/30 font-semibold"
                              x-text="mapTotalWithGps.toLocaleString('id-ID') + ' titik GPS tersinkron'"></span>
                        <span x-show="mapInViewport > 0 && mapInViewport < mapTotalWithGps"
                              class="text-slate-500 dark:text-slate-400"
                              x-text="'(' + mapInViewport.toLocaleString('id-ID') + ' di area tampilan)'"></span>
                        <span x-show="mapTotalWithoutGps > 0"
                              class="px-1.5 py-0.5 rounded bg-slate-500/15 text-slate-500 dark:text-slate-400 text-[11px]"
                              x-text="'+ ' + mapTotalWithoutGps.toLocaleString('id-ID') + ' tanpa GPS'"></span>
                        <span x-show="mapLoading" class="inline-flex items-center gap-1 text-cyan-500 text-[11px]">
                            <svg class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span>Memuat...</span>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="inline-flex flex-wrap items-center gap-1 pr-2 border-r border-slate-300 dark:border-slate-700">
                            <button type="button" @click.prevent="setMapPreset('indonesia')"
                                    class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 text-[11px] text-slate-600 dark:text-slate-300 hover:border-cyan-500/60 hover:text-cyan-400 transition-all cursor-pointer">
                                Indonesia
                            </button>
                            <button type="button" @click.prevent="setMapPreset('jakarta')"
                                    class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 text-[11px] text-slate-600 dark:text-slate-300 hover:border-cyan-500/60 hover:text-cyan-400 transition-all cursor-pointer">
                                Jakarta
                            </button>
                            <button type="button" @click.prevent="setMapPreset('global')"
                                    class="px-2 py-1 rounded-md border border-slate-300 dark:border-slate-700 text-[11px] text-slate-600 dark:text-slate-300 hover:border-cyan-500/60 hover:text-cyan-400 transition-all cursor-pointer">
                                Global
                            </button>
                            <button type="button" @click.prevent="loadRadarMap({ fitFilter: false })"
                                    class="px-2 py-1 rounded-md border border-emerald-500/40 bg-emerald-500/10 text-[11px] text-emerald-600 dark:text-hudemerald hover:bg-emerald-500/20 transition-all cursor-pointer">
                                Sinkron
                            </button>
                        </div>
                        <div class="inline-flex flex-wrap items-center gap-1">
                            <template x-for="st in [
                                { id: 'google', label: 'Google Maps' },
                                { id: 'hybrid', label: 'Satelit Hybrid' },
                                { id: 'dark', label: 'Dark Modern' },
                                { id: 'classic', label: 'Radar Lama' }
                            ]" :key="st.id">
                                <button type="button"
                                        @click.prevent="setMapStyle(st.id)"
                                        class="px-2.5 py-1 rounded-md border text-[11px] transition-all cursor-pointer"
                                        :class="mapStyle === st.id
                                            ? 'bg-cyan-500 text-slate-950 border-cyan-400 font-bold shadow'
                                            : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-cyan-500/60 hover:text-cyan-400'"
                                        x-text="st.label"></button>
                            </template>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-1.5 border-b border-slate-200/70 dark:border-cyan-500/10 bg-slate-950/30 flex flex-wrap items-center justify-between gap-2 text-[11px] font-mono text-slate-500 dark:text-slate-400">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-400 inline-block"></span> Online</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-400 inline-block"></span> Favorit</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-red-500 inline-block"></span> Offline</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-cyan-400 inline-block"></span> Klaster Area (klik untuk zoom)</span>
                    </div>
                    <span x-text="mapMode === 'clusters' ? 'Mode Klaster Regional • Zoom masuk untuk pin individu' : 'Mode Pin Individu (' + mapPointsCount.toLocaleString('id-ID') + ' pin)'"></span>
                </div>
                <div id="tactical-map"
                     :class="mapStyle === 'classic' ? 'map-style-classic' : ''"
                     class="w-full h-[65vh] min-h-[460px] z-10"></div>
            </section>

            {{-- VIEW MODE 3: COMMAND CENTER FOCUS WORKSTATION --}}
            <section x-show="viewMode === 'focus'" x-cloak class="space-y-4">
                <div class="hud-glass hud-bracket border border-cyan-500/40 rounded-xl p-3 sm:p-4 shadow-2xl">
                    {{-- Focus Top Control Bar --}}
                    <div class="pb-3 mb-3 border-b border-slate-200 dark:border-cyan-500/20 flex flex-wrap items-center justify-between gap-2.5">
                        <div class="flex items-center gap-2 min-w-0">
                            <button type="button" @click.prevent="closeFocus()"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-600 dark:text-slate-300 hover:border-cyan-500 hover:text-cyan-400 transition-colors shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                                <span>Kembali ke Grid</span>
                            </button>
                            <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-cyan-500/15 text-cyan-600 dark:text-hudcyan border border-cyan-500/40 shrink-0"
                                  x-text="focusCam?.camera_code || 'NO CAM'"></span>
                            <span x-show="focusCam"
                                  class="inline-flex items-center gap-1.5 font-mono text-[11px] font-semibold px-2 py-0.5 rounded-full shrink-0"
                                  :class="focusCam?.status === 'Online'
                                      ? 'bg-emerald-500/15 text-emerald-600 dark:text-hudemerald border border-emerald-500/30'
                                      : 'bg-rose-500/15 text-rose-600 dark:text-hudcrimson border border-rose-500/30'">
                                <span class="w-1.5 h-1.5 rounded-full" :class="focusCam?.status === 'Online' ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'"></span>
                                <span x-text="focusCam?.status"></span>
                            </span>
                            <h2 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate" x-text="focusCam?.name || 'Pilih Kamera untuk Fokus'"></h2>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" @click.prevent="stepFocus(-1)"
                                    title="Kamera Sebelumnya (Tombol Panah Kiri)"
                                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono hover:border-cyan-500 transition-colors">
                                &larr; Prev
                            </button>
                            <button type="button" @click.prevent="stepFocus(1)"
                                    title="Kamera Berikutnya (Tombol Panah Kanan)"
                                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono hover:border-cyan-500 transition-colors">
                                Next &rarr;
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
                        {{-- Main Tactical Stage (~68% width) --}}
                        <div class="xl:col-span-8 space-y-3">
                            <div class="relative aspect-video bg-slate-950 rounded-xl overflow-hidden border border-cyan-500/30">
                                <div x-show="focusCam && focusCam.status === 'Offline'"
                                     class="absolute inset-0 z-20 tv-static bg-slate-950/90 flex flex-col items-center justify-center p-4 text-center">
                                    <p class="font-mono text-sm text-hudcrimson font-bold tracking-wider">NO SIGNAL // STREAM OFFLINE</p>
                                    <p class="font-mono text-xs text-slate-400 mt-1">Kamera sedang dalam status Offline atau jalur stream tidak merespons.</p>
                                </div>

                                <template x-if="focusCam && (focusCam.stream_type === 'HLS' || focusCam.stream_type === 'RTSP_BRIDGE' || focusCam.stream_type === 'MP4')">
                                    <video id="focus-video" crossorigin="anonymous" class="w-full h-full object-contain" controls autoplay muted playsinline></video>
                                </template>
                                <template x-if="focusCam && (focusCam.stream_type === 'Embed' || focusCam.stream_type === 'WebRTC' || focusCam.stream_type === 'Custom')">
                                    <iframe :src="focusPlaybackUrl()"
                                            class="w-full h-full border-0"
                                            allow="autoplay; fullscreen; picture-in-picture"
                                            referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                </template>
                                <template x-if="focusCam && focusCam.stream_type === 'MJPEG'">
                                    <img id="focus-img"
                                         :src="focusMjpegUrl()"
                                         crossorigin="anonymous"
                                         alt="Focus Stream"
                                         class="w-full h-full object-contain">
                                </template>

                                <div x-show="focusCam" class="pointer-events-none absolute top-3 left-3 z-10 flex items-center gap-2">
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-slate-950/80 text-cyan-300 border border-cyan-500/40"
                                          x-text="focusCam?.stream_type"></span>
                                    <span x-show="focusProxyForced || focusCam?.use_proxy"
                                          class="font-mono text-[11px] px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/40">
                                        PROXY AKTIF
                                    </span>
                                    <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-slate-950/80 text-slate-300 border border-slate-700"
                                          x-text="'SRC: ' + (focusCam?.source_portal || '-')"></span>
                                </div>
                            </div>

                            {{-- Focus Operator Action Bar --}}
                            <div x-show="focusCam" class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-xl bg-slate-100/80 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-800">
                                <div class="text-xs font-mono text-slate-600 dark:text-slate-300 space-y-0.5">
                                    <div x-text="(focusCam?.region || '-') + ' — ' + (focusCam?.location || '-')"></div>
                                    <div class="text-[11px] text-cyan-600 dark:text-cyan-400"
                                         x-text="focusCam?.latitude ? ('GPS: ' + focusCam.latitude + ', ' + focusCam.longitude) : 'GPS: Belum tersedia'"></div>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" @click.prevent="toggleSelectCamera(focusCam)"
                                            class="px-2.5 py-1.5 rounded-lg border text-xs font-mono transition-colors"
                                            :class="focusCam && isCameraSelected(focusCam.id) ? 'border-emerald-400 bg-emerald-500/20 text-emerald-400 font-bold' : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-emerald-400'">
                                        <span x-text="focusCam && isCameraSelected(focusCam.id) ? '✓ Di Command' : '+ Command'"></span>
                                    </button>
                                    <button type="button" @click.prevent="captureFocusSnapshot()"
                                            class="px-2.5 py-1.5 rounded-lg border border-cyan-500/40 text-cyan-700 dark:text-hudcyan hover:bg-cyan-500/10 text-xs font-mono transition-colors">
                                        Snapshot PNG
                                    </button>
                                    <button x-show="isAdmin" type="button" @click.prevent="togglePinCamera(focusCam)"
                                            class="px-2.5 py-1.5 rounded-lg border text-xs font-mono transition-colors"
                                            :class="focusCam?.is_pinned ? 'border-amber-400 bg-amber-500/15 text-amber-400' : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-amber-400'">
                                        <span x-text="focusCam?.is_pinned ? 'Terpin ★' : 'Sematkan ☆'"></span>
                                    </button>
                                    <button type="button" @click.prevent="toggleFocusProxy()"
                                            class="px-2.5 py-1.5 rounded-lg border text-xs font-mono transition-colors"
                                            :class="(focusProxyForced || focusCam?.use_proxy) ? 'border-amber-500/60 bg-amber-500/15 text-amber-300' : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-cyan-500'">
                                        <span x-text="(focusProxyForced || focusCam?.use_proxy) ? 'Proxy: ON' : 'Paksa Proxy'"></span>
                                    </button>
                                    <button x-show="isAdmin" type="button" @click.prevent="toggleCameraStatus(focusCam)"
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-600 dark:text-slate-300 hover:border-cyan-500 transition-colors">
                                        <span x-text="focusCam?.status === 'Online' ? 'Set Offline' : 'Set Online'"></span>
                                    </button>
                                    <button type="button"
                                            x-show="focusCam?.latitude && focusCam?.longitude"
                                            @click.prevent="focusOnRadarMap(focusCam)"
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-mono text-slate-600 dark:text-slate-300 hover:border-cyan-500 transition-colors">
                                        Lihat di Peta
                                    </button>
                                    <button type="button" @click.prevent="toggleVideoWall()"
                                            class="px-2.5 py-1.5 rounded-lg bg-cyan-500/15 border border-cyan-500/40 text-cyan-700 dark:text-hudcyan text-xs font-mono hover:bg-cyan-500/25 transition-colors">
                                        Fullscreen
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- Right Operator Panel: Quick-Switch List + Inline Incident Log (~32% width) --}}
                        <div class="xl:col-span-4 space-y-3">
                            {{-- Quick-Switch Watchlist --}}
                            <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white/70 dark:bg-slate-900/70 p-3 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-mono text-[11px] font-bold uppercase tracking-wider text-cyan-600 dark:text-hudcyan">// Pindah Kamera Cepat</span>
                                    <span class="font-mono text-[10px] text-slate-400" x-text="focusSwitchList().length + ' kamera'"></span>
                                </div>
                                <input type="text"
                                       x-model="focusSearch"
                                       placeholder="Cari cepat di daftar fokus..."
                                       class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950/80 px-2.5 py-1.5 text-xs focus:border-cyan-500 focus:outline-none">
                                <div class="max-h-60 overflow-y-auto space-y-1.5 pr-1">
                                    <template x-for="item in focusSwitchList()" :key="item.id">
                                        <button type="button"
                                                @click.prevent="openFocus(item)"
                                                class="w-full text-left px-2.5 py-2 rounded-lg border transition-colors flex items-center justify-between gap-2"
                                                :class="focusCam && focusCam.id === item.id
                                                    ? 'border-cyan-400 bg-cyan-500/15'
                                                    : 'border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/50 hover:border-cyan-500/40'">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="w-1.5 h-1.5 rounded-full shrink-0"
                                                          :class="item.status === 'Online' ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                                    <span class="font-mono text-[10px] text-cyan-600 dark:text-cyan-400" x-text="item.camera_code"></span>
                                                    <span class="font-mono text-[9px] px-1 rounded bg-slate-200 dark:bg-slate-800 text-slate-500 dark:text-slate-400" x-text="item.stream_type"></span>
                                                </div>
                                                <p class="text-xs font-medium text-slate-900 dark:text-white truncate mt-0.5" x-text="item.name"></p>
                                            </div>
                                            <span class="font-mono text-[10px] text-slate-400 shrink-0" x-text="item.source_portal"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            {{-- Inline Incident Log --}}
                            <div x-show="focusCam" class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white/70 dark:bg-slate-900/70 p-3 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono text-[11px] font-bold uppercase tracking-wider text-amber-500">// Log Insiden Langsung</span>
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-[10px] text-slate-400" x-text="focusIncidentLogs.length + ' catatan'"></span>
                                        <a href="{{ route('api.incidents.export') }}"
                                           class="font-mono text-[10px] px-2 py-0.5 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-600 dark:text-emerald-300 hover:bg-emerald-500/25">
                                            Export CSV
                                        </a>
                                    </div>
                                </div>
                                <form x-show="isAdmin" @submit.prevent="submitFocusIncident()" class="space-y-2">
                                    <select x-model="focusIncidentForm.severity"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono">
                                        <option value="info">INFO — Pantauan Normal</option>
                                        <option value="warning">WARNING — Kepadatan / Gangguan</option>
                                        <option value="critical">CRITICAL — Insiden Darurat / Mati</option>
                                    </select>
                                    <textarea x-model="focusIncidentForm.note"
                                              rows="2"
                                              required
                                              placeholder="Catat kejadian langsung saat memantau kamera ini..."
                                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs focus:border-cyan-500 focus:outline-none"></textarea>
                                    <button type="submit"
                                            :disabled="focusIncidentSaving"
                                            class="w-full py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs disabled:opacity-50 transition-colors">
                                        <span x-text="focusIncidentSaving ? 'Menyimpan...' : 'Simpan Catatan Insiden'"></span>
                                    </button>
                                </form>
                                <div class="max-h-40 overflow-y-auto space-y-1.5 pr-1">
                                    <template x-if="focusIncidentLogs.length === 0">
                                        <p class="text-[11px] font-mono text-slate-400 text-center py-2">Belum ada log insiden.</p>
                                    </template>
                                    <template x-for="log in focusIncidentLogs" :key="log.id">
                                        <div class="p-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/50 text-[11px]">
                                            <div class="flex items-center justify-between font-mono text-[10px]">
                                                <span class="uppercase font-bold"
                                                      :class="log.severity === 'critical' ? 'text-rose-500' : (log.severity === 'warning' ? 'text-amber-500' : 'text-cyan-400')"
                                                      x-text="log.severity"></span>
                                                <span class="text-slate-400" x-text="log.captured_at"></span>
                                            </div>
                                            <p class="mt-0.5 text-slate-700 dark:text-slate-200" x-text="log.note"></p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- VIEW MODE 2: VIDEO MONITORING GRID --}}
            <section x-show="viewMode === 'grid'" :class="commandMode ? 'flex-1 min-h-0 flex flex-col' : ''">
                <div x-show="loading && cameras.length === 0" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <template x-for="i in 4" :key="i">
                        <div class="hud-glass border border-slate-300/60 dark:border-slate-800 rounded-xl h-72 animate-pulse"></div>
                    </template>
                </div>

                <div x-show="!loading && cameras.length === 0" x-cloak
                     class="hud-glass hud-bracket border border-slate-300/80 dark:border-cyan-500/25 rounded-xl p-10 text-center">
                    <svg class="w-12 h-12 mx-auto text-cyan-500/60 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                    </svg>
                    <h2 class="text-base font-semibold text-slate-800 dark:text-white">Tidak Ada Kamera Sesuai Filter</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                        Ubah filter di atas atau klik <strong>Reset Sektor</strong> untuk kembali melihat seluruh kamera.
                    </p>
                </div>

                <template x-if="viewMode === 'grid'">
                    <div x-show="cameras.length > 0"
                         class="grid"
                         :class="commandMode
                             ? commandGridClass()
                             : {
                                 'gap-4 grid-cols-1': gridMode === '1x1',
                                 'gap-4 grid-cols-1 md:grid-cols-2': gridMode === '2x2',
                                 'gap-4 grid-cols-1 md:grid-cols-2 xl:grid-cols-3': gridMode === '3x3',
                                 'gap-3 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-4': gridMode === '4x4',
                                 'gap-2.5 grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5': gridMode === '5x5',
                                 'gap-3 grid-cols-1 md:grid-cols-3': gridMode === '1+5'
                             }">
                        @include('components.camera-card')
                    </div>
                </template>

                {{-- TV WALL 24H RUNNING TEXT INCIDENT TICKER --}}
                <div x-show="commandMode && kioskMode" x-cloak
                     class="shrink-0 mt-2 rounded-xl bg-slate-950/95 border border-emerald-500/35 px-3 py-1.5 flex items-center gap-3 overflow-hidden font-mono text-xs">
                    <span class="shrink-0 px-2 py-0.5 rounded bg-rose-600 text-white font-extrabold text-[10px] tracking-widest uppercase">
                        INFO INSIDEN
                    </span>
                    <div class="flex-1 overflow-hidden relative">
                        <div class="kiosk-ticker-track gap-12 text-slate-200">
                            <span x-text="kioskTickerText()"></span>
                            <span x-text="kioskTickerText()"></span>
                        </div>
                    </div>
                </div>

                {{-- Command Center Bottom Quick Sector Switcher Bar (Opsi C) --}}
                <div x-show="commandMode && !kioskMode" x-cloak
                     class="shrink-0 mt-2 rounded-xl hud-glass border border-cyan-500/30 px-3 py-1.5 flex items-center gap-1.5 overflow-x-auto">
                    <span class="font-mono text-[10px] font-bold text-cyan-300 shrink-0 mr-1 tracking-wider">PINDAH SEKTOR:</span>
                    <button x-show="selectedCameras.length > 0"
                            type="button"
                            @click.prevent="activateSelectedInCommand()"
                            class="shrink-0 px-2.5 py-1 rounded-full font-mono text-[11px] transition-all border"
                            :class="commandSelectionOnly
                                ? 'bg-emerald-500 text-slate-950 font-bold border-emerald-400 shadow-[0_0_12px_rgba(16,185,129,0.45)]'
                                : 'bg-emerald-500/15 border-emerald-500/40 text-emerald-300 hover:border-emerald-400'">
                        <span x-text="'Pilihan Saya (' + selectedCameras.length + ')'"></span>
                    </button>
                    <template x-for="sec in ['ALL', 'Sekitar Monas', 'Sekitar DPR MPR', 'Sekitar Bundaran HI', 'Kota Bandung', 'DKI Jakarta', 'Kota Depok', 'Kota Malang', 'Batam', 'Surabaya', 'Bali']" :key="'cmd-' + sec">
                        <button type="button"
                                @click.prevent="quickSector(sec)"
                                class="shrink-0 px-2.5 py-1 rounded-full font-mono text-[11px] transition-all border"
                                :class="!commandSelectionOnly && ((sec === 'ALL' && filters.category === 'Semua' && filters.region === 'ALL')
                                    || ((sec === 'Sekitar Monas' || sec === 'Sekitar DPR MPR' || sec === 'Sekitar Bundaran HI') && filters.category === sec)
                                    || (filters.region === sec))
                                    ? 'bg-cyan-500 text-slate-950 font-bold border-cyan-400 shadow-[0_0_12px_rgba(34,197,94,0.45)]'
                                    : 'bg-slate-900/80 border-slate-700 text-slate-300 hover:border-cyan-400/60 hover:text-cyan-200'"
                                x-text="sec === 'ALL' ? 'Semua' : sec"></button>
                    </template>
                </div>

                {{-- Pagination --}}
                <div x-show="!commandMode && meta.last_page > 1" x-cloak class="mt-5 flex flex-col sm:flex-row items-center justify-between gap-3 hud-glass border border-slate-300/80 dark:border-cyan-500/25 rounded-xl px-4 py-3">
                    <span class="font-mono text-xs text-slate-500 dark:text-slate-400">
                        Halaman <span class="text-cyan-500 font-bold" x-text="meta.current_page"></span> dari <span x-text="meta.last_page"></span> (<span x-text="meta.total"></span> kamera)
                    </span>

                    <div class="flex flex-wrap items-center justify-center gap-1.5">
                        <button type="button"
                                :disabled="meta.current_page <= 1"
                                @click.prevent="goToPage(1)"
                                title="Halaman Pertama"
                                class="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 text-xs font-mono disabled:opacity-40 hover:border-cyan-500 transition-colors">
                            &laquo;
                        </button>
                        <button type="button"
                                :disabled="meta.current_page <= 1"
                                @click.prevent="goToPage(meta.current_page - 1)"
                                class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-700 text-xs font-mono disabled:opacity-40 hover:border-cyan-500 transition-colors">
                            Prev
                        </button>

                        <template x-for="(p, idx) in paginationNumbers()" :key="idx">
                            <span>
                                <span x-show="p === '...'" class="px-1.5 font-mono text-xs text-slate-500">...</span>
                                <button type="button"
                                        x-show="p !== '...'"
                                        @click.prevent="goToPage(p)"
                                        class="min-w-[30px] px-2 py-1 rounded border text-xs font-mono transition-all"
                                        :class="meta.current_page === p
                                            ? 'bg-cyan-600 border-cyan-500 text-white dark:bg-cyan-500 dark:text-slate-950 font-bold shadow'
                                            : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-cyan-500'"
                                        x-text="p"></button>
                            </span>
                        </template>

                        <button type="button"
                                :disabled="meta.current_page >= meta.last_page"
                                @click.prevent="goToPage(meta.current_page + 1)"
                                class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-700 text-xs font-mono disabled:opacity-40 hover:border-cyan-500 transition-colors">
                            Next
                        </button>
                        <button type="button"
                                :disabled="meta.current_page >= meta.last_page"
                                @click.prevent="goToPage(meta.last_page)"
                                title="Halaman Terakhir"
                                class="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 text-xs font-mono disabled:opacity-40 hover:border-cyan-500 transition-colors">
                            &raquo;
                        </button>

                        <form @submit.prevent="jumpToInputPage()" class="inline-flex items-center gap-1 ml-1 pl-2 border-l border-slate-300 dark:border-slate-700">
                            <input type="number"
                                   min="1"
                                   :max="meta.last_page"
                                   x-model.number="jumpPage"
                                   placeholder="Hal"
                                   class="w-14 rounded border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-2 py-1 text-xs font-mono text-center focus:border-cyan-500 focus:outline-none">
                            <button type="submit"
                                    class="px-2 py-1 rounded bg-cyan-600 hover:bg-cyan-500 dark:bg-cyan-500 dark:text-slate-950 text-white text-xs font-mono font-semibold">
                                Go
                            </button>
                        </form>
                    </div>
                </div>
            </section>
        </main>
    </div>

    {{-- MODAL: UNIVERSAL INPUT / EDIT KAMERA --}}
    <div x-show="formModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div @click.outside="formModalOpen = false"
             class="w-full max-w-xl hud-glass hud-bracket border border-cyan-500/40 rounded-xl p-5 sm:p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white" x-text="editingId ? 'Edit Kamera ' + form.camera_code : 'Tambah Kamera Universal'"></h2>
                    <p class="text-xs font-mono text-cyan-600 dark:text-hudcyan" x-text="'KODE: ' + (editingId ? form.camera_code : nextCode)"></p>
                </div>
                <button type="button" @click="formModalOpen = false" class="p-1.5 text-slate-400 hover:text-rose-500">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form @submit.prevent="submitCameraForm()" class="space-y-3.5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Nama Titik Kamera *</label>
                        <input type="text" x-model="form.name" required maxlength="150" placeholder="Simpang Bundaran HI"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Kategori *</label>
                        <select x-model="form.category" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                            <option value="Publik">CCTV Publik</option>
                            <option value="Kantor">CCTV Kantor</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Wilayah (Region)</label>
                        <input type="text" x-model="form.region" placeholder="DKI Jakarta / Kantor"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Sumber Portal</label>
                        <input type="text" x-model="form.source_portal" placeholder="Manual / jakcctv"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Tipe Stream</label>
                        <select x-model="form.stream_type" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs font-mono">
                            <option value="Auto">Auto-Detect</option>
                            <option value="HLS">HLS (.m3u8)</option>
                            <option value="Embed">Embed (Iframe)</option>
                            <option value="MJPEG">MJPEG / Snapshot</option>
                            <option value="WebRTC">WebRTC</option>
                            <option value="MP4">MP4 / WebM</option>
                            <option value="RTSP_BRIDGE">RTSP Bridge (go2rtc)</option>
                            <option value="Custom">Custom</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">
                        URL Stream / Kode &lt;iframe&gt; / RTSP *
                    </label>
                    <textarea x-model="form.stream_url" required rows="2"
                              placeholder="https://.../playlist.m3u8 atau <iframe src='...'> atau rtsp://admin:pass@192.168.1.10:554/..."
                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs font-mono"></textarea>
                </div>

                {{-- RTSP go2rtc Helper --}}
                <div x-show="form.stream_url.toLowerCase().startsWith('rtsp://')" x-cloak
                     class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-xs space-y-1.5">
                    <p class="font-mono font-semibold text-amber-600 dark:text-amber-300">RTSP_BRIDGE TERDETEKSI (go2rtc.yaml)</p>
                    <p class="text-slate-600 dark:text-slate-300">Tambahkan baris berikut di <code class="font-mono">go2rtc.yaml</code> agar kamera kantor diputar via <span x-text="go2rtcBaseUrl"></span>:</p>
                    <pre class="font-mono text-[11px] bg-slate-950 text-cyan-300 p-2 rounded overflow-x-auto" x-text="'streams:\n  ' + (editingId ? form.camera_code : nextCode).toLowerCase() + ':\n    - ' + form.stream_url"></pre>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-1">
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Lokasi Lengkap *</label>
                        <input type="text" x-model="form.location" required maxlength="200" placeholder="Jl. MH Thamrin"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Latitude (Opsional)</label>
                        <input type="number" step="any" x-model="form.latitude" placeholder="-6.1950"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 dark:text-slate-400 mb-1">Longitude (Opsional)</label>
                        <input type="number" step="any" x-model="form.longitude" placeholder="106.8230"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs font-mono">
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 text-xs cursor-pointer pt-1">
                    <input type="checkbox" x-model="form.use_proxy" class="rounded border-slate-300 dark:border-slate-700 text-cyan-500">
                    <span>Lewatkan Proxy Server Laravel (CORS / Mixed Content)</span>
                </label>

                <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-200 dark:border-slate-800">
                    <button type="button" @click="formModalOpen = false"
                            class="px-4 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs">
                        Batal
                    </button>
                    <button type="submit" :disabled="saving"
                            class="px-4 py-2 rounded-lg bg-cyan-600 hover:bg-cyan-500 dark:bg-cyan-500 dark:text-slate-950 text-white font-semibold text-xs disabled:opacity-50">
                        <span x-text="saving ? 'Menyimpan...' : (editingId ? 'Simpan Perubahan' : 'Simpan Kamera')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL: IMPORT CEPAT JSON / BULK URL --}}
    <div x-show="bulkModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div @click.outside="bulkModalOpen = false"
             class="w-full max-w-xl hud-glass hud-bracket border border-cyan-500/40 rounded-xl p-5 sm:p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Import Cepat JSON / Bulk URL</h2>
                <button type="button" @click="bulkModalOpen = false" class="p-1.5 text-slate-400 hover:text-rose-500">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form @submit.prevent="submitBulkImport()" class="space-y-3.5">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 mb-1">Kategori</label>
                        <select x-model="bulk.category" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                            <option value="Publik">CCTV Publik</option>
                            <option value="Kantor">CCTV Kantor</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 mb-1">Portal Asal</label>
                        <input type="text" x-model="bulk.source_portal" required placeholder="jakcctv / rtrw.site"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-mono uppercase text-slate-500 mb-1">Wilayah Default</label>
                        <input type="text" x-model="bulk.region" placeholder="DKI Jakarta"
                               class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-mono uppercase text-slate-500 mb-1">Payload JSON Array, M3U, atau Baris (Nama | URL | Wilayah)</label>
                    <textarea x-model="bulk.payload" required rows="7"
                              placeholder='[{"name":"Simpang Harmoni","stream_url":"https://.../playlist.m3u8","region":"DKI Jakarta"}]'
                              class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs font-mono"></textarea>
                </div>

                <label class="inline-flex items-center gap-2 text-xs cursor-pointer">
                    <input type="checkbox" x-model="bulk.use_proxy" class="rounded border-slate-300 dark:border-slate-700 text-cyan-500">
                    <span>Aktifkan Proxy Server Laravel untuk semua item</span>
                </label>

                <div class="pt-3 flex justify-end gap-2 border-t border-slate-200 dark:border-slate-800">
                    <button type="button" @click="bulkModalOpen = false" class="px-4 py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-xs">Batal</button>
                    <button type="submit" :disabled="bulkSaving"
                            class="px-4 py-2 rounded-lg bg-cyan-600 hover:bg-cyan-500 dark:bg-cyan-500 dark:text-slate-950 text-white font-semibold text-xs disabled:opacity-50">
                        <span x-text="bulkSaving ? 'Mengimpor...' : 'Jalankan Import & Deduplikasi'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL: LOG DEDUPLIKASI & STATUS PORTAL --}}
    <div x-show="dedupModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div @click.outside="dedupModalOpen = false"
             class="w-full max-w-2xl hud-glass hud-bracket border border-cyan-500/40 rounded-xl p-5 sm:p-6 shadow-2xl max-h-[90vh] overflow-y-auto space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Log Deduplikasi & Status Portal</h2>
                    <p class="font-mono text-xs text-slate-500" x-text="'Sync Terakhir: ' + (syncSummary.synced_at_human || 'Belum pernah')"></p>
                </div>
                <button type="button" @click="dedupModalOpen = false" class="p-1.5 text-slate-400 hover:text-rose-500">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="rounded-lg border border-cyan-500/30 bg-cyan-500/10 px-3.5 py-2.5 text-xs font-mono text-cyan-700 dark:text-hudcyan"
                 x-text="syncSummary.message"></div>

            <div class="space-y-2">
                <h3 class="text-xs font-mono uppercase text-slate-500">Status Adapter Portal</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <template x-for="p in (syncSummary.portals || [])" :key="p.portal">
                        <div class="rounded-lg border border-slate-300 dark:border-slate-800 p-2.5 text-xs">
                            <div class="flex items-center justify-between font-mono font-semibold">
                                <span x-text="p.portal"></span>
                                <span class="text-cyan-600 dark:text-hudcyan" x-text="'+' + p.created + ' baru / ' + p.merged + ' dup'"></span>
                            </div>
                            <p x-show="p.error" class="mt-1 text-[11px] text-amber-600 dark:text-amber-400" x-text="p.error"></p>
                        </div>
                    </template>
                </div>
            </div>

            <div class="space-y-2">
                <h3 class="text-xs font-mono uppercase text-slate-500">Riwayat Penggabungan Duplikat (Anti-Double)</h3>
                <div x-show="(syncSummary.dedup_logs || []).length === 0" class="text-xs text-slate-500 italic">
                    Belum ada kamera duplikat yang disaring pada sesi sync terakhir.
                </div>
                <div class="space-y-1.5 max-h-56 overflow-y-auto">
                    <template x-for="(log, idx) in (syncSummary.dedup_logs || [])" :key="idx">
                        <div class="rounded border border-slate-200 dark:border-slate-800 px-3 py-2 text-xs flex items-center justify-between gap-2">
                            <div>
                                <span class="font-mono font-semibold text-cyan-600 dark:text-hudcyan" x-text="log.camera_code"></span>
                                <span class="mx-1 text-slate-400">-</span>
                                <span x-text="log.camera_name"></span>
                                <p class="text-[11px] text-slate-500 font-mono" x-text="'Digabung dari ' + log.merged_portal + ' (' + log.reason + ')'"></p>
                            </div>
                            <span class="font-mono text-[10px] text-slate-400" x-text="log.timestamp"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL: LOG INSIDEN OPERATOR --}}
    <div x-show="incidentTarget !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div @click.outside="incidentTarget = null"
             class="w-full max-w-lg hud-glass hud-bracket border border-amber-500/40 rounded-xl p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Log Insiden Kamera</h2>
                    <p class="font-mono text-xs text-amber-400" x-text="(incidentTarget?.camera_code || '') + ' — ' + (incidentTarget?.name || '')"></p>
                </div>
                <button type="button" @click="incidentTarget = null" class="p-1.5 text-slate-400 hover:text-rose-500">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form x-show="isAdmin" @submit.prevent="submitIncident()" class="space-y-3">
                <div class="grid grid-cols-3 gap-2">
                    <template x-for="sev in ['info', 'warning', 'critical']" :key="sev">
                        <button type="button" @click="incidentForm.severity = sev"
                                class="py-1.5 rounded-lg border font-mono text-xs uppercase transition-all"
                                :class="incidentForm.severity === sev
                                    ? (sev === 'critical' ? 'bg-rose-500/20 border-rose-500 text-rose-400 font-bold' : (sev === 'warning' ? 'bg-amber-500/20 border-amber-500 text-amber-400 font-bold' : 'bg-cyan-500/20 border-cyan-500 text-cyan-400 font-bold'))
                                    : 'border-slate-300 dark:border-slate-700 text-slate-500'"
                                x-text="sev"></button>
                    </template>
                </div>
                <textarea x-model="incidentForm.note" required rows="3" placeholder="Catat kejadian (misal: kepadatan lalu lintas, lampu padam, genangan air...)"
                          class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white/80 dark:bg-slate-900/80 px-3 py-2 text-xs"></textarea>
                <div class="flex justify-end">
                    <button type="submit" :disabled="incidentSaving"
                            class="px-4 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs disabled:opacity-50">
                        <span x-text="incidentSaving ? 'Menyimpan...' : 'Simpan Catatan Insiden'"></span>
                    </button>
                </div>
            </form>

            <div class="space-y-2 border-t border-slate-200 dark:border-slate-800 pt-3">
                <h3 class="text-xs font-mono uppercase text-slate-500">Riwayat Catatan</h3>
                <div x-show="incidentLogs.length === 0" class="text-xs text-slate-500 italic">Belum ada catatan insiden.</div>
                <div class="space-y-2 max-h-48 overflow-y-auto">
                    <template x-for="inc in incidentLogs" :key="inc.id">
                        <div class="rounded-lg border border-slate-200 dark:border-slate-800 p-2.5 text-xs">
                            <div class="flex items-center justify-between font-mono text-[10px] mb-1">
                                <span class="uppercase font-bold"
                                      :class="inc.severity === 'critical' ? 'text-rose-400' : (inc.severity === 'warning' ? 'text-amber-400' : 'text-cyan-400')"
                                      x-text="inc.severity"></span>
                                <span class="text-slate-400" x-text="inc.operator + ' • ' + inc.captured_at"></span>
                            </div>
                            <p class="text-slate-700 dark:text-slate-200" x-text="inc.note"></p>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- KELOLA AKUN MODAL (ADMIN ONLY) --}}
    <div x-show="usersModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div @click.outside="usersModalOpen = false"
             class="w-full max-w-2xl hud-glass hud-bracket border border-indigo-500/40 rounded-xl p-5 shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Kelola Akun &amp; Hak Akses</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 font-mono">Admin (kontrol penuh) · Viewer (pantau, pilih CCTV &amp; Command Center)</p>
                </div>
                <button type="button" @click="usersModalOpen = false" class="p-1 text-slate-400 hover:text-rose-400 text-sm font-mono cursor-pointer">✕</button>
            </div>

            {{-- Inline Feedback Banner Inside Modal --}}
            <div x-show="userModalError" x-cloak
                 class="rounded-lg border border-rose-500/50 bg-rose-500/15 px-3.5 py-2.5 text-xs font-mono text-rose-600 dark:text-rose-300"
                 x-text="userModalError"></div>
            <div x-show="userModalSuccess" x-cloak
                 class="rounded-lg border border-emerald-500/50 bg-emerald-500/15 px-3.5 py-2.5 text-xs font-mono text-emerald-700 dark:text-emerald-300"
                 x-text="userModalSuccess"></div>

            {{-- Newly Created / Reset Credential Summary Card --}}
            <div x-show="lastCreatedCredential !== null" x-cloak
                 class="rounded-xl border border-cyan-500/45 bg-cyan-500/10 p-3 space-y-2 font-mono text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-cyan-700 dark:text-cyan-300">KREDENSIAL SIAP LOGIN</span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click.prevent="copyLastCredential()"
                                class="px-2.5 py-1 rounded bg-cyan-600 hover:bg-cyan-500 text-white text-[10px] font-bold cursor-pointer">
                            Salin Login
                        </button>
                        <button type="button" @click="lastCreatedCredential = null"
                                class="px-1.5 py-1 rounded border border-slate-500/40 text-slate-400 hover:text-white text-[10px] cursor-pointer">✕</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px]">
                    <div class="rounded bg-white/70 dark:bg-slate-950/70 px-2.5 py-1.5 border border-slate-200 dark:border-slate-800">
                        <div class="text-[10px] text-slate-500">USERNAME</div>
                        <div class="font-bold text-slate-900 dark:text-white select-all" x-text="lastCreatedCredential?.name"></div>
                    </div>
                    <div class="rounded bg-white/70 dark:bg-slate-950/70 px-2.5 py-1.5 border border-slate-200 dark:border-slate-800">
                        <div class="text-[10px] text-slate-500">PASSWORD</div>
                        <div class="font-bold text-emerald-600 dark:text-emerald-300 select-all" x-text="lastCreatedCredential?.password"></div>
                    </div>
                    <div class="rounded bg-white/70 dark:bg-slate-950/70 px-2.5 py-1.5 border border-slate-200 dark:border-slate-800">
                        <div class="text-[10px] text-slate-500">ROLE</div>
                        <div class="font-bold uppercase text-indigo-600 dark:text-indigo-300" x-text="lastCreatedCredential?.role"></div>
                    </div>
                </div>
            </div>

            {{-- Create New Account Form --}}
            <form @submit.prevent="createUserAccount()" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 bg-slate-100/70 dark:bg-slate-900/70 p-3 rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="sm:col-span-4">
                    <label class="block text-[10px] font-mono uppercase text-slate-500 mb-1">Username *</label>
                    <input type="text" x-model="userForm.name" required minlength="2" maxlength="80" placeholder="mis: pantau1"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono">
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-[10px] font-mono uppercase text-slate-500 mb-1">Password *</label>
                    <input type="text" x-model="userForm.password" required minlength="4" maxlength="100" placeholder="min 4 karakter"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono">
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-[10px] font-mono uppercase text-slate-500 mb-1">Role</label>
                    <select x-model="userForm.role"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono">
                        <option value="viewer">Viewer (Pantau)</option>
                        <option value="admin">Admin (Penuh)</option>
                    </select>
                </div>
                <div class="sm:col-span-8">
                    <label class="block text-[10px] font-mono uppercase text-slate-500 mb-1">Email (Opsional — otomatis dibuat jika kosong)</label>
                    <input type="email" x-model="userForm.email" maxlength="120" placeholder="viewer@instansi.go.id (opsional)"
                           class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-2.5 py-1.5 text-xs font-mono">
                </div>
                <div class="sm:col-span-4 flex items-end justify-end">
                    <button type="submit" :disabled="userSaving"
                            class="w-full px-3.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-mono font-semibold disabled:opacity-50 cursor-pointer">
                        <span x-text="userSaving ? 'Menyimpan...' : '+ Tambah Akun'"></span>
                    </button>
                </div>
            </form>

            {{-- Existing Users List + Inline Edit / Reset Password --}}
            <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                <template x-for="u in usersList" :key="u.id">
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 px-3 py-2.5 text-xs font-mono space-y-2 bg-white/60 dark:bg-slate-950/50">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-slate-900 dark:text-white truncate" x-text="u.name"></span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] uppercase font-bold"
                                          :class="u.role === 'admin' ? 'bg-cyan-500/20 text-cyan-600 dark:text-cyan-400 border border-cyan-500/40' : 'bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border border-emerald-500/40'"
                                          x-text="u.role"></span>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate" x-text="u.email"></div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button" @click.prevent="startEditUser(u)"
                                        class="px-2 py-1 rounded border border-cyan-500/40 text-cyan-600 dark:text-cyan-300 hover:bg-cyan-500/15 text-[10px] cursor-pointer">
                                    Reset / Edit
                                </button>
                                <button type="button" @click.prevent="deleteUserAccount(u)"
                                        class="px-2 py-1 rounded border border-rose-500/40 text-rose-500 dark:text-rose-400 hover:bg-rose-500/15 text-[10px] cursor-pointer">
                                    Hapus
                                </button>
                            </div>
                        </div>

                        <form x-show="editingUser && editingUser.id === u.id"
                              @submit.prevent="saveEditUser()"
                              class="pt-2 border-t border-slate-200 dark:border-slate-800 grid grid-cols-1 sm:grid-cols-12 gap-2">
                            <div class="sm:col-span-4">
                                <label class="block text-[9px] uppercase text-slate-500 mb-0.5">Username</label>
                                <input type="text" x-model="editingUser.name" required minlength="2" maxlength="80"
                                       class="w-full rounded border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-[9px] uppercase text-slate-500 mb-0.5">Password Baru (Opsional)</label>
                                <input type="text" x-model="editingUser.password" minlength="4" maxlength="100" placeholder="Kosongkan jika tetap"
                                       class="w-full rounded border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-[9px] uppercase text-slate-500 mb-0.5">Role</label>
                                <select x-model="editingUser.role"
                                        class="w-full rounded border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]">
                                    <option value="viewer">Viewer</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                            <div class="sm:col-span-12 flex items-center justify-end gap-1.5">
                                <button type="button" @click.prevent="cancelEditUser()"
                                        class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-700 text-[10px] cursor-pointer">Batal</button>
                                <button type="submit" :disabled="userUpdating"
                                        class="px-3 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-[10px] font-bold disabled:opacity-50 cursor-pointer">
                                    <span x-text="userUpdating ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
                                </button>
                            </div>
                        </form>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- MINI LIVE PREVIEW MODAL FOR QUICK-SELECT CCTV --}}
    <div x-show="selectorPreviewCam !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.outside="closeSelectorPreview()"
             class="w-full max-w-3xl hud-glass hud-bracket border border-cyan-500/45 rounded-2xl p-4 sm:p-5 shadow-2xl space-y-3">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-800 pb-2.5">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 font-mono text-[11px]">
                        <span class="px-2 py-0.5 rounded bg-cyan-500/15 border border-cyan-500/40 text-cyan-600 dark:text-cyan-300 font-bold"
                              x-text="selectorPreviewCam?.camera_code"></span>
                        <span class="text-slate-500 dark:text-slate-400" x-text="selectorPreviewCam?.stream_type"></span>
                    </div>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate mt-0.5"
                        x-text="selectorPreviewCam?.name"></h3>
                </div>
                <button type="button" @click.prevent="closeSelectorPreview()"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-400 cursor-pointer">✕</button>
            </div>

            <div class="relative aspect-video w-full rounded-xl overflow-hidden bg-slate-950 border border-slate-800">
                <template x-if="selectorPreviewCam && selectorPreviewCam.status === 'Offline'">
                    <div class="absolute inset-0 flex flex-col items-center justify-center p-4 text-center">
                        <span class="px-3 py-1 rounded bg-rose-500/20 border border-rose-500/40 text-rose-400 font-mono text-xs font-bold">NO SIGNAL // OFFLINE</span>
                    </div>
                </template>
                <template x-if="selectorPreviewCam && selectorPreviewCam.status !== 'Offline' && (selectorPreviewCam.stream_type === 'HLS' || selectorPreviewCam.stream_type === 'RTSP_BRIDGE' || selectorPreviewCam.stream_type === 'MP4')">
                    <video id="selector-preview-video" class="w-full h-full object-contain bg-black" autoplay muted playsinline controls></video>
                </template>
                <template x-if="selectorPreviewCam && selectorPreviewCam.status !== 'Offline' && selectorPreviewCam.stream_type === 'MJPEG'">
                    <img :src="selectorPreviewMjpegUrl()" :alt="selectorPreviewCam.name" class="w-full h-full object-contain bg-black">
                </template>
                <template x-if="selectorPreviewCam && selectorPreviewCam.status !== 'Offline' && (selectorPreviewCam.stream_type === 'Embed' || selectorPreviewCam.stream_type === 'WebRTC' || selectorPreviewCam.stream_type === 'Custom')">
                    <iframe :src="selectorPreviewPlaybackUrl()" class="w-full h-full border-0 bg-black" allow="autoplay; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </template>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 font-mono text-xs">
                <span class="text-slate-500 dark:text-slate-400 truncate"
                      x-text="(selectorPreviewCam?.region || 'Umum') + ' — ' + (selectorPreviewCam?.location || selectorPreviewCam?.source_portal || '')"></span>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click.prevent="toggleSelectorPreviewProxy()"
                            class="px-3 py-1.5 rounded-lg border text-xs transition-colors cursor-pointer"
                            :class="selectorPreviewProxyForced ? 'bg-amber-500/20 border-amber-400 text-amber-300 font-semibold' : 'border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:border-amber-400'">
                        <span x-text="selectorPreviewProxyForced ? 'Proxy: ON' : 'Paksa Proxy'"></span>
                    </button>
                    <button type="button" @click.prevent="toggleSelectCamera(selectorPreviewCam)"
                            class="px-3.5 py-1.5 rounded-lg border font-bold transition-colors cursor-pointer"
                            :class="selectorPreviewCam && isCameraSelected(selectorPreviewCam.id)
                                ? 'bg-emerald-500 text-slate-950 border-emerald-400'
                                : 'bg-emerald-600/20 border-emerald-500/50 text-emerald-500 dark:text-emerald-300 hover:bg-emerald-500 hover:text-slate-950'">
                        <span x-text="selectorPreviewCam && isCameraSelected(selectorPreviewCam.id) ? '✓ Sudah di Command Center' : '+ Pilih ke Command Center'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- FLOATING QUICK-LAUNCH DOCK WHEN CAMERAS ARE SELECTED OUTSIDE SELECTOR MODE --}}
    <div x-show="selectedCameras.length > 0 && !commandMode && viewMode !== 'selector'" x-cloak
         x-transition
         class="fixed bottom-4 left-4 z-40 hud-glass hud-bracket border border-emerald-500/50 rounded-xl px-3.5 py-2.5 shadow-2xl flex flex-wrap items-center gap-2 font-mono text-xs">
        <span class="inline-flex items-center gap-1.5 font-bold text-emerald-600 dark:text-emerald-300">
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            <span x-text="selectedCameras.length + ' CCTV Pilihan'"></span>
        </span>
        <button type="button" @click.prevent="switchMode('selector')"
                class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-cyan-400 transition-colors cursor-pointer">
            Atur
        </button>
        <button type="button" @click.prevent="viewSelectedInMode('grid')"
                class="px-2.5 py-1 rounded-lg border border-cyan-500/50 bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-600 dark:text-cyan-300 font-semibold transition-colors cursor-pointer">
            Tampil Grid
        </button>
        <button type="button" @click.prevent="launchSelectedCommandCenter(false)"
                class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow transition-colors cursor-pointer">
            Command Center
        </button>
    </div>

    {{-- CUSTOM CONFIRM DELETE MODAL --}}
    <div x-show="deleteTarget !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-sm">
        <div class="w-full max-w-sm hud-glass hud-bracket border border-rose-500/40 rounded-xl p-5 shadow-2xl space-y-4">
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Konfirmasi Hapus Kamera</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300">
                Yakin ingin menghapus kamera <span class="font-mono font-semibold text-rose-500" x-text="deleteTarget?.camera_code"></span> (<span x-text="deleteTarget?.name"></span>)?
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="deleteTarget = null" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs">Batal</button>
                <button type="button" @click.prevent="confirmDelete()" :disabled="deleting"
                        class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold disabled:opacity-50">
                    <span x-text="deleting ? 'Menghapus...' : 'Ya, Hapus'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- CUSTOM TOAST NOTIFICATION --}}
    <div x-show="toast.visible" x-cloak
         x-transition
         class="fixed bottom-4 right-4 z-50 max-w-sm hud-glass hud-bracket border rounded-xl px-4 py-3 shadow-2xl flex items-start gap-2.5"
         :class="toast.type === 'error' ? 'border-rose-500/50 text-rose-600 dark:text-rose-300' : 'border-cyan-500/50 text-slate-800 dark:text-cyan-200'">
        <span class="w-2 h-2 mt-1.5 rounded-full shrink-0" :class="toast.type === 'error' ? 'bg-rose-500' : 'bg-cyan-400'"></span>
        <p class="text-xs font-mono leading-relaxed" x-text="toast.message"></p>
    </div>
</div>

<script>
function commandCenter(config) {
    return {
        baseUrl: (config.baseUrl || '').replace(/\/$/, ''),
        theme: localStorage.getItem('cctv_theme') || config.initialTheme || 'dark',
        gridMode: localStorage.getItem('cctv_grid') || config.initialGrid || '4x4',
        customPerPage: ['8', '12', '16'].includes(localStorage.getItem('cctv_per_page_v2')) ? localStorage.getItem('cctv_per_page_v2') : '8',
        commandCameraCount: [1, 2, 3, 4, 6, 8, 9, 12, 16].includes(Number(localStorage.getItem('cctv_command_count'))) ? Number(localStorage.getItem('cctv_command_count')) : 8,
        kioskCameraCount: [1, 2, 3, 4, 6, 8, 9, 12, 16].includes(Number(localStorage.getItem('cctv_kiosk_count'))) ? Number(localStorage.getItem('cctv_kiosk_count')) : 8,
        railExpanded: localStorage.getItem('cctv_rail') !== 'false',
        filterExpanded: true,
        ecoMode: localStorage.getItem('cctv_eco') === 'true',
        isAdmin: Boolean(config.isAdmin),
        commandMode: false,
        kioskMode: false,
        enteredFullscreenForCommand: false,
        recentIncidents: [],
        kioskTickerTimer: null,
        clipRecorder: null,
        clipRecording: false,
        clipSecondsLeft: 15,
        clipTimer: null,
        usersModalOpen: false,
        usersList: [],
        userSaving: false,
        userUpdating: false,
        userModalError: '',
        userModalSuccess: '',
        lastCreatedCredential: null,
        editingUser: null,
        userForm: { name: '', email: '', password: '', role: 'viewer' },
        selectedCameras: Array.isArray(config.initialSelectedCameras) ? config.initialSelectedCameras : [],
        commandSelectionOnly: false,
        bulkSelecting: false,
        selectedQueueSearch: '',
        _persistSelectionPromise: null,
        selectorPreviewCam: null,
        selectorPreviewHls: null,
        selectorPreviewProxyForced: false,
        selectorPreviewMjpegTick: 0,
        selectorPreviewMjpegTimer: null,
        viewMode: 'director',
        directorCam: null,
        directorHls: null,
        directorProxyForced: false,
        directorAutoSkipCount: 0,
        directorMjpegTimer: null,
        directorMjpegTick: 0,
        customPresets: Array.isArray(config.initialPresets) ? config.initialPresets : [],
        presetNameInput: '',
        presetSaving: false,
        patrolEnabled: false,
        patrolScreening: false,
        patrolInterval: [30, 60].includes(Number(localStorage.getItem('cctv_patrol_sec'))) ? Number(localStorage.getItem('cctv_patrol_sec')) : 30,
        patrolCountdown: 30,
        patrolTimer: null,
        streamRefreshMinutes: [0, 1, 3, 5].includes(Number(localStorage.getItem('cctv_stream_refresh_min'))) ? Number(localStorage.getItem('cctv_stream_refresh_min')) : 3,
        streamRefreshTimer: null,
        nextCode: config.nextCode,
        go2rtcBaseUrl: config.go2rtcBaseUrl,
        liveClock: '',
        mobileDrawerOpen: false,
        loading: false,
        syncing: false,
        saving: false,
        bulkSaving: false,
        deleting: false,
        healthChecking: false,
        repairingOffline: false,
        dailyRefreshTriggered: false,
        incidentSaving: false,
        cameras: [],
        queryCache: {},
        filters: {
            category: 'Semua',
            source_portal: 'ALL',
            country: 'ALL',
            region: 'ALL',
            status: 'ALL',
            q: '',
        },
        meta: { current_page: 1, last_page: 1, total: 0 },
        jumpPage: '',
        kpi: { total_unique: 0, online: 0, offline: 0, pinned: 0, with_gps: 0, dedup_filtered: 0, backup_streams: 0 },
        syncSummary: config.initialSync || {},
        formModalOpen: false,
        bulkModalOpen: false,
        dedupModalOpen: false,
        editingId: null,
        deleteTarget: null,
        focusCam: null,
        focusHls: null,
        focusProxyForced: false,
        focusMjpegTick: Date.now(),
        focusMjpegTimer: null,
        focusSearch: '',
        focusIncidentLogs: [],
        focusIncidentForm: { severity: 'info', note: '' },
        focusIncidentSaving: false,
        incidentTarget: null,
        incidentLogs: [],
        incidentForm: { severity: 'info', note: '' },
        leafletMap: null,
        leafletLayer: null,
        leafletTile: null,
        mapClusterLayer: null,
        mapStyle: ['google', 'hybrid', 'dark', 'classic'].includes(localStorage.getItem('cctv_map_style')) ? localStorage.getItem('cctv_map_style') : 'google',
        mapPointsById: {},
        mapPointsCount: 0,
        mapTotalWithGps: 0,
        mapTotalWithoutGps: 0,
        mapInViewport: 0,
        mapMode: 'points',
        mapLoading: false,
        mapMoveTimer: null,
        mapAbortController: null,
        mapPendingFocusCam: null,
        toast: { visible: false, message: '', type: 'info' },
        form: {
            camera_code: '', name: '', category: 'Publik', region: '', source_portal: '',
            stream_type: 'Auto', stream_url: '', location: '', latitude: '', longitude: '', use_proxy: false,
        },
        bulk: { category: 'Publik', source_portal: 'jakcctv', region: 'DKI Jakarta', payload: '', use_proxy: false },

        init() {
            this.updateClock();
            setInterval(() => this.updateClock(), 1000);
            this.$watch('theme', val => {
                document.documentElement.classList.toggle('dark', val === 'dark');
                localStorage.setItem('cctv_theme', val);
                this.updateMapTileLayer();
            });
            document.documentElement.classList.toggle('dark', this.theme === 'dark');
            window.__cctvOpenSpotlight = (id) => {
                const cam = this.mapPointsById[id] || this.cameras.find(c => c.id === id);
                if (cam) this.openFocus(cam);
            };
            window.__cctvToggleSelect = (id) => {
                const cam = this.mapPointsById[id] || this.cameras.find(c => c.id === id);
                if (cam) this.toggleSelectCamera(cam);
            };
            window.__cctvEcoMode = () => this.ecoMode;
            window.__cctvNotify = (msg, type = 'info') => this.showToast(msg, type);
            const urlParams = new URLSearchParams(window.location.search);
            const urlMode = urlParams.get('mode');
            const urlSelected = urlParams.get('selected') === '1';
            if (urlMode === 'command') {
                this.commandMode = true;
                this.viewMode = 'grid';
                this.commandSelectionOnly = urlSelected && this.selectedCameras.length > 0;
            } else if (urlMode === 'kiosk') {
                this.commandMode = true;
                this.kioskMode = true;
                this.viewMode = 'grid';
                this.commandSelectionOnly = urlSelected && this.selectedCameras.length > 0;
                this.startKioskTicker();
            }
            window.addEventListener('online', () => {
                if (this.kioskMode || this.commandMode) {
                    this.fetchCameras(this.meta.current_page || 1);
                    this.refreshAllStreams(true);
                }
            });
            this.startStreamRefreshTimer();
            this.fetchCameras(1);
        },

        updateClock() {
            const now = new Date();
            this.liveClock = now.toLocaleString('id-ID', {
                day: '2-digit', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit', second: '2-digit'
            }) + ' WIB';
            this.checkDailySixAmRefresh(now);
        },

        checkDailySixAmRefresh(now) {
            if (this.dailyRefreshTriggered) return;
            try {
                const parts = new Intl.DateTimeFormat('en-CA', {
                    timeZone: 'Asia/Jakarta',
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false,
                }).formatToParts(now);
                const map = {};
                for (const p of parts) map[p.type] = p.value;
                if (map.hour !== '06' || map.minute !== '00') return;
                const todayKey = `${map.year}-${map.month}-${map.day}`;
                if (localStorage.getItem('cctv_daily_0600_date') === todayKey) return;

                localStorage.setItem('cctv_daily_0600_date', todayKey);
                this.dailyRefreshTriggered = true;
                this.showToast('Jadwal 06:00 WIB: Menyegarkan sistem & memulihkan kamera offline...');

                if (this.isAdmin) {
                    fetch(`${this.baseUrl}/api/cameras/repair-offline`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken(),
                        },
                        body: JSON.stringify({ limit: 80, sync: true }),
                    }).finally(() => {
                        window.location.reload();
                    });
                } else {
                    setTimeout(() => window.location.reload(), 2000);
                }
            } catch (_) {}
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        showToast(message, type = 'info') {
            this.toast = { visible: true, message, type };
            setTimeout(() => { this.toast.visible = false; }, 5000);
        },

        toggleRail() {
            this.railExpanded = !this.railExpanded;
            localStorage.setItem('cctv_rail', String(this.railExpanded));
            if (this.leafletMap) setTimeout(() => this.leafletMap.invalidateSize(), 250);
        },

        toggleEcoMode() {
            this.ecoMode = !this.ecoMode;
            localStorage.setItem('cctv_eco', String(this.ecoMode));
            window.dispatchEvent(new CustomEvent('cctv-eco-changed', { detail: this.ecoMode }));
            this.showToast(this.ecoMode ? 'Mode Hemat Bandwidth AKTIF (Klik untuk putar)' : 'Mode Hemat Bandwidth NONAKTIF');
        },

        toggleVideoWall() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen?.().catch(() => {});
            } else {
                document.exitFullscreen?.().catch(() => {});
            }
        },

        enterCommandMode(useSelected = null) {
            this.cleanupFocusPlayer();
            this.cleanupDirectorPlayer();
            this.closeSelectorPreview();
            this.viewMode = 'grid';
            this.kioskMode = false;
            this.commandMode = true;
            const shouldUseSelected = useSelected === true
                ? this.selectedCameras.length > 0
                : (useSelected === false ? false : this.selectedCameras.length > 0);
            this.commandSelectionOnly = shouldUseSelected;
            this.syncCommandUrl('command', shouldUseSelected);
            this.fetchCameras(1);
            if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                this.enteredFullscreenForCommand = true;
                document.documentElement.requestFullscreen().catch(() => {
                    this.enteredFullscreenForCommand = false;
                });
            }
        },

        enterKioskMode(useSelected = null) {
            this.cleanupFocusPlayer();
            this.cleanupDirectorPlayer();
            this.closeSelectorPreview();
            this.viewMode = 'grid';
            this.commandMode = true;
            this.kioskMode = true;
            const shouldUseSelected = useSelected === true
                ? this.selectedCameras.length > 0
                : (useSelected === false ? false : this.selectedCameras.length > 0);
            this.commandSelectionOnly = shouldUseSelected;
            this.syncCommandUrl('kiosk', shouldUseSelected);
            this.startKioskTicker();
            this.fetchCameras(1);
            if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                this.enteredFullscreenForCommand = true;
                document.documentElement.requestFullscreen().catch(() => {
                    this.enteredFullscreenForCommand = false;
                });
            }
        },

        launchSelectedCommandCenter(asKiosk = false) {
            if (this.selectedCameras.length === 0) {
                this.showToast('Pilih minimal 1 kamera CCTV terlebih dahulu.', 'error');
                return;
            }
            if (asKiosk) {
                this.enterKioskMode(true);
            } else {
                this.enterCommandMode(true);
            }
        },

        activateSelectedInCommand() {
            if (this.selectedCameras.length === 0) return;
            this.commandSelectionOnly = true;
            this.syncCommandUrl(this.kioskMode ? 'kiosk' : 'command', true);
            this.fetchCameras(1);
        },

        openSelectorFromCommand() {
            this.exitCommandMode();
            this.switchMode('selector');
        },

        viewSelectedInMode(mode = 'grid') {
            if (this.selectedCameras.length === 0) {
                this.showToast('Pilih minimal 1 kamera CCTV terlebih dahulu.', 'error');
                return;
            }
            this.commandSelectionOnly = false;
            this.filters.country = 'ALL';
            this.filters.region = 'ALL';
            this.filters.source_portal = 'ALL';
            this.filters.status = 'ALL';
            this.filters.q = '';
            this.filters.category = 'Pilihan';
            this.queryCache = {};
            this.switchMode(mode);
            this.onFilterChanged();
        },

        showSelectedInCurrentView() {
            if (this.selectedCameras.length === 0) {
                this.showToast('Belum ada CCTV yang dipilih. Pilih kamera dulu di tab PILIH CCTV.', 'error');
                this.switchMode('selector');
                return;
            }
            const targetMode = this.viewMode === 'selector' ? 'grid' : this.viewMode;
            this.viewSelectedInMode(targetMode);
        },

        filteredSelectedCameras() {
            const q = (this.selectedQueueSearch || '').trim().toLowerCase();
            if (!q) return this.selectedCameras;
            return this.selectedCameras.filter(c =>
                (c.name || '').toLowerCase().includes(q)
                || (c.region || '').toLowerCase().includes(q)
                || (c.camera_code || '').toLowerCase().includes(q)
            );
        },

        isCameraSelected(id) {
            return this.selectedCameras.some(c => Number(c.id) === Number(id));
        },

        selectedCameraIndex(id) {
            return this.selectedCameras.findIndex(c => Number(c.id) === Number(id));
        },

        toggleSelectCamera(cam) {
            if (!cam || !cam.id) return;
            const idx = this.selectedCameraIndex(cam.id);
            if (idx >= 0) {
                this.selectedCameras.splice(idx, 1);
                this.persistSelectedCameras();
                this.showToast(cam.name + ' dilepas dari CCTV Pilihan (total ' + this.selectedCameras.length + ').');
                return;
            }
            this.selectedCameras.push({ ...cam });
            this.persistSelectedCameras();
            this.showToast(cam.name + ' ditambahkan ke CCTV Pilihan (total ' + this.selectedCameras.length + ').');
        },

        removeSelectedCamera(id) {
            this.selectedCameras = this.selectedCameras.filter(c => Number(c.id) !== Number(id));
            this.persistSelectedCameras();
        },

        moveSelectedCamera(idx, delta) {
            const target = idx + delta;
            if (target < 0 || target >= this.selectedCameras.length) return;
            const list = [...this.selectedCameras];
            const [item] = list.splice(idx, 1);
            list.splice(target, 0, item);
            this.selectedCameras = list;
            this.persistSelectedCameras();
        },

        selectVisibleCameras() {
            let added = 0;
            for (const cam of this.cameras) {
                if (!this.isCameraSelected(cam.id)) {
                    this.selectedCameras.push({ ...cam });
                    added++;
                }
            }
            if (added > 0) {
                this.persistSelectedCameras();
                this.showToast(added + ' kamera dari halaman ini ditambahkan (total ' + this.selectedCameras.length + ' kamera).');
            } else {
                this.showToast('Semua kamera di halaman ini sudah ada di CCTV Pilihan.');
            }
        },

        async selectAllFiltered(onlyOnline = true) {
            if (this.bulkSelecting) return;
            this.bulkSelecting = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/select-filtered`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({
                        ...this.filters,
                        only_online: Boolean(onlyOnline),
                    }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'Gagal memilih semua kamera dari filter ini.');
                if (Array.isArray(json.selected_cameras)) {
                    this.selectedCameras = json.selected_cameras;
                }
                this.queryCache = {};
                this.showToast(json.message || ('Total ' + this.selectedCameras.length + ' kamera terpilih.'));
            } catch (e) {
                this.showToast(e.message || 'Gagal memilih kamera massal.', 'error');
            } finally {
                this.bulkSelecting = false;
            }
        },

        clearSelectedCameras() {
            this.selectedCameras = [];
            this.selectedQueueSearch = '';
            this.commandSelectionOnly = false;
            this.persistSelectedCameras();
            this.showToast('Daftar CCTV Pilihan dikosongkan.');
            if (this.filters.category === 'Pilihan') {
                this.fetchCameras(1);
            }
        },

        adaptiveGridHint() {
            const n = this.selectedCameras.length;
            if (n <= 1) return 'Grid 1×1';
            if (n === 2) return 'Grid 2×1';
            if (n === 3) return 'Grid 3×1';
            if (n === 4) return 'Grid 2×2';
            if (n <= 6) return 'Grid 3×2';
            if (n <= 9) return 'Grid 3×3';
            if (n <= 12) return 'Grid 4×3';
            if (n <= 16) return 'Grid 4×4';
            const pages = Math.ceil(n / 16);
            return 'Grid 4×4 (' + pages + ' Halaman Wall)';
        },

        async persistSelectedCameras() {
            this.queryCache = {};
            const ids = this.selectedCameras.map(c => Number(c.id)).filter(n => n > 0);
            const p = this.persistPreferences({ selected_camera_ids: ids });
            this._persistSelectionPromise = p;
            await p;
            if (this._persistSelectionPromise === p) {
                this._persistSelectionPromise = null;
            }
        },

        openSelectorPreview(cam) {
            if (!cam) return;
            this.cleanupSelectorPreviewPlayer();
            this.selectorPreviewCam = cam;
            this.selectorPreviewProxyForced = Boolean(cam.use_proxy);
            this.mountSelectorPreviewPlayer();
        },

        closeSelectorPreview() {
            this.cleanupSelectorPreviewPlayer();
            this.selectorPreviewCam = null;
        },

        selectorPreviewPlaybackUrl() {
            const cam = this.selectorPreviewCam;
            if (!cam) return '';
            const raw = cam.resolved_stream_url || cam.stream_url || '';
            return resolvePlaybackUrl(raw, cam.proxy_url, this.selectorPreviewProxyForced || Boolean(cam.use_proxy));
        },

        selectorPreviewMjpegUrl() {
            const base = this.selectorPreviewPlaybackUrl();
            if (!base) return '';
            const sep = base.includes('?') ? '&' : '?';
            return base + sep + '_prev=' + this.selectorPreviewMjpegTick;
        },

        toggleSelectorPreviewProxy() {
            if (!this.selectorPreviewCam) return;
            this.selectorPreviewProxyForced = !this.selectorPreviewProxyForced;
            this.mountSelectorPreviewPlayer();
        },

        mountSelectorPreviewPlayer() {
            const cam = this.selectorPreviewCam;
            if (!cam || cam.status === 'Offline') return;
            this.cleanupSelectorPreviewPlayer();
            if (cam.stream_type === 'MJPEG') {
                this.selectorPreviewMjpegTick = Date.now();
                this.selectorPreviewMjpegTimer = setInterval(() => {
                    if (this.selectorPreviewCam) this.selectorPreviewMjpegTick = Date.now();
                }, 2500);
                return;
            }
            this.$nextTick(() => {
                const video = document.getElementById('selector-preview-video');
                if (!video) return;
                const url = this.selectorPreviewPlaybackUrl();
                if (cam.stream_type === 'HLS' || cam.stream_type === 'RTSP_BRIDGE') {
                    this.selectorPreviewHls = createHlsPlayer(video, url, true, () => {
                        if (!this.selectorPreviewProxyForced && cam.proxy_url) {
                            this.selectorPreviewProxyForced = true;
                            this.mountSelectorPreviewPlayer();
                        }
                    });
                } else if (cam.stream_type === 'MP4') {
                    video.src = url;
                }
            });
        },

        cleanupSelectorPreviewPlayer() {
            if (this.selectorPreviewHls) {
                try { this.selectorPreviewHls.destroy(); } catch (_) {}
                this.selectorPreviewHls = null;
            }
            if (this.selectorPreviewMjpegTimer) {
                clearInterval(this.selectorPreviewMjpegTimer);
                this.selectorPreviewMjpegTimer = null;
            }
        },

        startKioskTicker() {
            this.fetchRecentIncidents();
            if (this.kioskTickerTimer) clearInterval(this.kioskTickerTimer);
            this.kioskTickerTimer = setInterval(() => {
                if (this.kioskMode) this.fetchRecentIncidents();
            }, 60000);
        },

        async fetchRecentIncidents() {
            try {
                const res = await fetch(`${this.baseUrl}/api/incidents/recent`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) return;
                const json = await res.json();
                this.recentIncidents = Array.isArray(json.incidents) ? json.incidents : [];
            } catch (_) {}
        },

        kioskTickerText() {
            if (!this.recentIncidents || this.recentIncidents.length === 0) {
                return `● SISTEM PANTAUAN CCTV AKTIF 24 JAM · ${this.kpi.online || 0} KAMERA ONLINE DARI ${this.kpi.total_unique || 0} TITIK · TIDAK ADA INSIDEN KRITIS TERCATAT · AUTO-RECOVERY AKTIF`;
            }
            return this.recentIncidents.map(inc => {
                const tag = (inc.severity || 'info').toUpperCase();
                return `[${inc.captured_at} · ${tag}] ${inc.camera_name} (${inc.region}): ${inc.note}`;
            }).join('   ///   ');
        },

        exitCommandMode() {
            const wasSelectionOnly = this.commandSelectionOnly;
            this.commandMode = false;
            this.kioskMode = false;
            this.commandSelectionOnly = false;
            if (this.kioskTickerTimer) {
                clearInterval(this.kioskTickerTimer);
                this.kioskTickerTimer = null;
            }
            this.syncCommandUrl(null, false);
            if (document.fullscreenElement && this.enteredFullscreenForCommand) {
                this.enteredFullscreenForCommand = false;
                document.exitFullscreen?.().catch(() => {});
            }
            if (wasSelectionOnly) {
                this.fetchCameras(1);
            }
        },

        handleFullscreenChange() {
            if (!document.fullscreenElement && this.enteredFullscreenForCommand) {
                this.enteredFullscreenForCommand = false;
                if (this.commandMode) {
                    const wasSelectionOnly = this.commandSelectionOnly;
                    this.commandMode = false;
                    this.kioskMode = false;
                    this.commandSelectionOnly = false;
                    this.syncCommandUrl(null, false);
                    if (wasSelectionOnly) {
                        this.fetchCameras(1);
                    }
                }
            }
        },

        syncCommandUrl(modeName, selectedOnly = false) {
            try {
                const url = new URL(window.location.href);
                if (modeName) url.searchParams.set('mode', modeName);
                else url.searchParams.delete('mode');
                if (modeName && selectedOnly) url.searchParams.set('selected', '1');
                else url.searchParams.delete('selected');
                window.history.replaceState({}, '', url.toString());
            } catch (_) {}
        },

        commandGridClass() {
            const n = this.cameras.length;
            if (n <= 1) return 'gap-2 grid-cols-1 grid-rows-1 flex-1 min-h-0';
            if (n === 2) return 'gap-2 grid-cols-1 md:grid-cols-2 md:grid-rows-1 flex-1 min-h-0';
            if (n === 3) return 'gap-2 grid-cols-1 md:grid-cols-3 md:grid-rows-1 flex-1 min-h-0';
            if (n === 4) return 'gap-2 grid-cols-1 sm:grid-cols-2 sm:grid-rows-2 flex-1 min-h-0';
            if (n <= 6) return 'gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 lg:grid-rows-2 flex-1 min-h-0';
            if (n <= 8) return 'gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 lg:grid-rows-2 flex-1 min-h-0';
            if (n <= 9) return 'gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 lg:grid-rows-3 flex-1 min-h-0';
            if (n <= 12) return 'gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 lg:grid-rows-3 flex-1 min-h-0';
            return 'gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 lg:grid-rows-4 flex-1 min-h-0';
        },

        setPatrolInterval(seconds) {
            this.patrolInterval = seconds === 60 ? 60 : 30;
            localStorage.setItem('cctv_patrol_sec', String(this.patrolInterval));
            if (this.patrolEnabled) {
                this.patrolCountdown = this.patrolInterval;
                this.showToast('Interval Auto-Patrol diubah ke ' + this.patrolInterval + ' detik');
            }
        },

        setStreamRefresh(minutes) {
            this.streamRefreshMinutes = [0, 1, 3, 5].includes(Number(minutes)) ? Number(minutes) : 3;
            localStorage.setItem('cctv_stream_refresh_min', String(this.streamRefreshMinutes));
            this.startStreamRefreshTimer();
            this.showToast(this.streamRefreshMinutes > 0
                ? ('Auto-Refresh Stream aktif tiap ' + this.streamRefreshMinutes + ' menit')
                : 'Auto-Refresh Stream dimatikan');
        },

        cycleStreamRefresh() {
            const order = [3, 5, 1, 0];
            const idx = order.indexOf(this.streamRefreshMinutes);
            this.setStreamRefresh(order[(idx + 1) % order.length]);
        },

        startStreamRefreshTimer() {
            if (this.streamRefreshTimer) {
                clearInterval(this.streamRefreshTimer);
                this.streamRefreshTimer = null;
            }
            if (this.streamRefreshMinutes > 0) {
                this.streamRefreshTimer = setInterval(() => {
                    this.refreshAllStreams(true);
                }, this.streamRefreshMinutes * 60 * 1000);
            }
        },

        refreshAllStreams(silent = false) {
            window.dispatchEvent(new CustomEvent('cctv-refresh-streams'));
            if (!silent) this.showToast('Menyegarkan seluruh stream CCTV...');
        },

        async togglePatrol() {
            if (this.patrolScreening) return;
            if (this.patrolEnabled) {
                this.patrolEnabled = false;
                if (this.patrolTimer) { clearInterval(this.patrolTimer); this.patrolTimer = null; }
                this.showToast('Auto-Patrol dihentikan');
                return;
            }

            this.patrolScreening = true;
            this.showToast('Menskrining kamera aktif sebelum Auto-Patrol...');
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/health-check`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({ ...this.filters, status: 'ALL' }),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Skrining kamera gagal');

                this.filters.status = 'Online';
                this.queryCache = {};
                await this.fetchCameras(1);

                const activeCams = this.cameras.filter(c => c.status !== 'Offline');
                if (activeCams.length === 0) {
                    this.showToast('Tidak ada kamera aktif yang lolos skrining di sektor ini.', 'error');
                    return;
                }

                if (this.viewMode !== 'director') {
                    this.switchMode('director');
                }
                this.selectDirectorCam(activeCams[0]);

                this.patrolEnabled = true;
                this.patrolCountdown = this.patrolInterval;
                this.showToast(`Skrining selesai (${activeCams.length} aktif). Auto-Patrol Director Deck tiap ${this.patrolInterval} detik.`);

                if (this.patrolTimer) { clearInterval(this.patrolTimer); this.patrolTimer = null; }
                this.patrolTimer = setInterval(async () => {
                    this.patrolCountdown--;
                    if (this.patrolCountdown <= 0) {
                        this.patrolCountdown = this.patrolInterval;
                        if (this.viewMode === 'director') {
                            await this.advanceDirectorPatrol();
                        } else {
                            const nextPage = this.meta.current_page < this.meta.last_page ? this.meta.current_page + 1 : 1;
                            await this.fetchCameras(nextPage);
                        }
                    }
                }, 1000);
            } catch (e) {
                this.showToast(e.message || 'Gagal menskrining kamera', 'error');
            } finally {
                this.patrolScreening = false;
            }
        },

        switchMode(mode) {
            if (mode !== 'focus') {
                this.cleanupFocusPlayer();
            }
            if (mode !== 'director') {
                this.cleanupDirectorPlayer();
            }
            if (mode !== 'selector') {
                this.closeSelectorPreview();
            }
            this.viewMode = mode;
            if (mode === 'map') {
                this.$nextTick(() => this.loadRadarMap());
            } else if (mode === 'director') {
                this.$nextTick(() => {
                    if (this.cameras.length > 0) {
                        const target = this.directorCam
                            ? (this.cameras.find(c => c.id === this.directorCam.id) || this.cameras[0])
                            : this.cameras[0];
                        this.selectDirectorCam(target);
                    }
                });
            }
        },

        onFilterChanged() {
            if (this.viewMode === 'map') {
                this.loadRadarMap({ fitFilter: true });
            }
            this.fetchCameras(1);
        },

        perPageForGrid() {
            if (this.commandMode) {
                return String(this.kioskMode ? this.kioskCameraCount : this.commandCameraCount);
            }
            if (this.gridMode === '1+5') {
                return '6';
            }
            if (['8', '12', '16'].includes(String(this.customPerPage))) {
                return String(this.customPerPage);
            }
            const defaults = { '1x1': '8', '2x2': '8', '3x3': '12', '4x4': '16', '5x5': '16', '1+5': '6' };
            return defaults[this.gridMode] || '16';
        },

        swapToMain(camIdx) {
            if (!Array.isArray(this.cameras) || camIdx <= 0 || camIdx >= this.cameras.length) return;
            const copy = [...this.cameras];
            const [picked] = copy.splice(camIdx, 1);
            copy.unshift(picked);
            this.cameras = copy;
        },

        boardPresets() {
            return (this.customPresets || []).filter(p => p && Array.isArray(p.ids) && p.ids.length > 0);
        },

        async saveSelectedBoardPreset() {
            const name = (this.presetNameInput || '').trim();
            if (!name) {
                this.showToast('Isi nama Board Campuran terlebih dahulu.', 'error');
                return;
            }
            if (this.selectedCameras.length === 0) {
                this.showToast('Pilih minimal 1 kamera untuk disimpan ke Board.', 'error');
                return;
            }
            this.presetSaving = true;
            try {
                const ids = this.selectedCameras.map(c => Number(c.id)).filter(id => id > 0);
                const next = [
                    ...(this.customPresets || []).filter(p => p && p.name !== name),
                    { name, category: 'Pilihan', region: 'ALL', q: '', ids },
                ].slice(0, 20);
                this.customPresets = next;
                this.presetNameInput = '';
                await this.persistPreferences({ custom_presets: next });
                this.showToast(`Board "${name}" (${ids.length} kamera) tersimpan.`);
            } finally {
                this.presetSaving = false;
            }
        },

        async applyBoardPreset(bp) {
            if (!bp || !Array.isArray(bp.ids) || bp.ids.length === 0) return;
            try {
                await this.persistPreferences({ selected_camera_ids: bp.ids });
                const res = await fetch(`${this.baseUrl}/api/cameras?ids=${bp.ids.join(',')}&per_page=48`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (res.ok && Array.isArray(json.data)) {
                    this.selectedCameras = json.data;
                    this.viewMode = 'grid';
                    this.filters.category = 'Pilihan';
                    this.cameras = json.data;
                    this.meta = { current_page: 1, last_page: 1, total: json.data.length };
                    this.showToast(`Board "${bp.name}" aktif (${json.data.length} kamera lintas sektor).`);
                }
            } catch (_) {}
        },

        async deleteBoardPreset(name) {
            const next = (this.customPresets || []).filter(p => p && p.name !== name);
            this.customPresets = next;
            await this.persistPreferences({ custom_presets: next });
            this.showToast(`Board "${name}" dihapus.`);
        },

        setPerPage(val) {
            this.customPerPage = val;
            localStorage.setItem('cctv_per_page_v2', val);
            this.fetchCameras(1);
        },

        setCommandCameraCount(val) {
            const n = Number(val);
            if (![1, 2, 3, 4, 6, 8, 9, 12, 16].includes(n)) return;
            this.commandCameraCount = n;
            localStorage.setItem('cctv_command_count', String(n));
            this.fetchCameras(1);
            this.showToast('Command Center menampilkan ' + n + ' kamera');
        },

        setKioskCameraCount(val) {
            const n = Number(val);
            if (![1, 2, 3, 4, 6, 8, 9, 12, 16].includes(n)) return;
            this.kioskCameraCount = n;
            localStorage.setItem('cctv_kiosk_count', String(n));
            this.fetchCameras(1);
            this.showToast('TV Wall menampilkan ' + n + ' kamera');
        },

        goToPage(page) {
            const target = Math.max(1, Math.min(Number(page) || 1, this.meta.last_page || 1));
            this.fetchCameras(target);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        jumpToInputPage() {
            if (!this.jumpPage) return;
            this.goToPage(this.jumpPage);
            this.jumpPage = '';
        },

        paginationNumbers() {
            const current = this.meta.current_page || 1;
            const last = this.meta.last_page || 1;
            if (last <= 7) {
                return Array.from({ length: last }, (_, i) => i + 1);
            }
            const pages = [1];
            if (current > 3) pages.push('...');
            const start = Math.max(2, current - 1);
            const end = Math.min(last - 1, current + 1);
            for (let i = start; i <= end; i++) pages.push(i);
            if (current < last - 2) pages.push('...');
            pages.push(last);
            return pages;
        },

        cacheKey(page) {
            const useSelected = this.commandMode && this.commandSelectionOnly && this.selectedCameras.length > 0;
            if (useSelected) {
                return JSON.stringify({ selectedMode: true, count: this.selectedCameras.length, perPage: 16, page });
            }
            return JSON.stringify({ ...this.filters, selectedCount: this.filters.category === 'Pilihan' ? this.selectedCameras.length : 0, grid: this.gridMode, perPage: this.perPageForGrid(), page });
        },

        setCategory(tab) {
            this.commandSelectionOnly = false;
            if (tab === 'Pilihan' && this.viewMode === 'selector' && this.selectedCameras.length > 0) {
                this.viewSelectedInMode('grid');
                return;
            }
            this.filters.category = tab;
            this.onFilterChanged();
        },

        quickSector(sec) {
            this.commandSelectionOnly = false;
            if (this.commandMode) {
                this.syncCommandUrl(this.kioskMode ? 'kiosk' : 'command', false);
            }
            this.filters.country = 'ALL';
            if (sec === 'Sekitar Bundaran HI' || sec === 'Sekitar Monas' || sec === 'Sekitar DPR MPR') {
                this.filters.category = sec;
                this.filters.region = 'ALL';
            } else {
                this.filters.category = 'Semua';
                this.filters.region = sec;
            }
            this.onFilterChanged();
        },

        forceRefresh() {
            this.queryCache = {};
            this.fetchCameras(this.meta.current_page || 1);
            if (this.viewMode === 'map') this.loadRadarMap();
        },

        async persistCustomPresets(nextPresets) {
            this.presetSaving = true;
            try {
                const res = await fetch(`${this.baseUrl}/preferences`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({ custom_presets: nextPresets }),
                });
                if (!res.ok) throw new Error('Gagal menyimpan preset pantauan.');
                const json = await res.json();
                if (Array.isArray(json.preference?.custom_presets)) {
                    this.customPresets = json.preference.custom_presets;
                }
            } catch (e) {
                this.showToast(e.message || 'Gagal menyimpan preset pantauan.', 'error');
            } finally {
                this.presetSaving = false;
            }
        },

        async saveCurrentPreset() {
            const name = (this.presetNameInput || '').trim();
            if (!name) {
                this.showToast('Masukkan nama preset terlebih dahulu.', 'error');
                return;
            }
            if (this.customPresets.length >= 20) {
                this.showToast('Maksimal 20 preset pantauan.', 'error');
                return;
            }
            const entry = {
                name,
                category: this.filters.category || 'Semua',
                region: this.filters.region || 'ALL',
                q: this.filters.q || '',
            };
            const updated = [...this.customPresets.filter(p => p.name.toLowerCase() !== name.toLowerCase()), entry];
            this.customPresets = updated;
            this.presetNameInput = '';
            await this.persistCustomPresets(updated);
            this.showToast('Preset "' + name + '" tersimpan.');
        },

        applyPreset(preset) {
            if (!preset) return;
            this.filters.country = 'ALL';
            this.filters.category = preset.category || 'Semua';
            this.filters.region = preset.region || 'ALL';
            this.filters.q = preset.q || '';
            this.onFilterChanged();
            this.showToast('Preset "' + preset.name + '" diterapkan.');
        },

        async deletePreset(idx) {
            const target = this.customPresets[idx];
            const updated = this.customPresets.filter((_, i) => i !== idx);
            this.customPresets = updated;
            await this.persistCustomPresets(updated);
            if (target?.name) {
                this.showToast('Preset "' + target.name + '" dihapus.');
            }
        },

        async fetchCameras(page = 1) {
            const key = this.cacheKey(page);
            if (this.queryCache[key]) {
                const cached = this.queryCache[key];
                this.cameras = cached.data;
                this.meta = cached.meta;
                this.kpi = cached.kpi;
                this.syncDirectorSelection();
                return;
            }

            this.loading = true;
            try {
                const useSelected = this.commandMode && this.commandSelectionOnly && this.selectedCameras.length > 0;
                if ((useSelected || this.filters.category === 'Pilihan') && this._persistSelectionPromise) {
                    await this._persistSelectionPromise;
                }
                const params = useSelected
                    ? new URLSearchParams({
                        category: 'Pilihan',
                        page: String(page),
                        per_page: this.perPageForGrid(),
                    })
                    : new URLSearchParams({
                        category: this.filters.category,
                        source_portal: this.filters.source_portal,
                        country: this.filters.country,
                        region: this.filters.region,
                        status: this.filters.status,
                        q: this.filters.q,
                        page: String(page),
                        per_page: this.perPageForGrid(),
                    });
                const res = await fetch(`${this.baseUrl}/api/cameras?` + params.toString(), {
                    headers: { 'Accept': 'application/json' },
                });
                if (!res.ok) throw new Error('Gagal memuat daftar kamera');
                const json = await res.json();
                this.queryCache[key] = json;
                this.cameras = json.data;
                this.meta = json.meta;
                this.kpi = json.kpi;
                if (json.meta?.next_code) this.nextCode = json.meta.next_code;
                this.syncDirectorSelection();
            } catch (e) {
                this.showToast(e.message || 'Gagal memuat data kamera', 'error');
            } finally {
                this.loading = false;
            }
        },

        syncDirectorSelection() {
            if (this.viewMode !== 'director') return;
            if (this.cameras.length > 0) {
                const stillHere = this.directorCam ? this.cameras.find(c => c.id === this.directorCam.id) : null;
                this.selectDirectorCam(stillHere || this.cameras[0]);
            } else {
                this.cleanupDirectorPlayer();
                this.directorCam = null;
            }
        },

        directorPlaybackUrl() {
            const cam = this.directorCam;
            if (!cam) return '';
            if (this.directorProxyForced && cam.proxy_url) {
                return cam.proxy_url;
            }
            return cam.resolved_stream_url || cam.stream_url || '';
        },

        directorMjpegUrl() {
            const base = this.directorPlaybackUrl();
            if (!base) return '';
            const sep = base.includes('?') ? '&' : '?';
            return base + sep + '_dir=' + this.directorMjpegTick;
        },

        selectDirectorCam(cam, fromAutoSkip = false) {
            if (!cam) return;
            if (!fromAutoSkip) {
                this.directorAutoSkipCount = 0;
            }
            this.cleanupDirectorPlayer();
            this.directorCam = cam;
            this.directorProxyForced = Boolean(cam.use_proxy);
            this.mountDirectorPlayer();
        },

        skipBrokenDirectorCam() {
            const activeCams = this.cameras.filter(c => c.status !== 'Offline');
            if (activeCams.length <= 1 || this.directorAutoSkipCount >= 5) return;
            const currentIdx = this.directorCam ? activeCams.findIndex(c => c.id === this.directorCam.id) : -1;
            const nextCam = activeCams[(currentIdx + 1) % activeCams.length];
            if (!nextCam || (this.directorCam && nextCam.id === this.directorCam.id)) return;

            this.directorAutoSkipCount++;
            this.showToast('Stream gangguan — otomatis berpindah ke ' + nextCam.name + '...');
            this.selectDirectorCam(nextCam, true);
        },

        mountDirectorPlayer() {
            const cam = this.directorCam;
            if (!cam || cam.status === 'Offline') return;

            this.cleanupDirectorPlayer();
            if (cam.stream_type === 'MJPEG') {
                this.directorMjpegTick = Date.now();
                this.directorMjpegTimer = setInterval(() => {
                    if (this.viewMode === 'director') this.directorMjpegTick = Date.now();
                }, 2500);
                return;
            }

            this.$nextTick(() => {
                const video = document.getElementById('director-video');
                if (!video) return;
                const url = this.directorPlaybackUrl();
                video.onplaying = () => {
                    this.directorAutoSkipCount = 0;
                };
                if (cam.stream_type === 'HLS' || cam.stream_type === 'RTSP_BRIDGE') {
                    this.directorHls = createHlsPlayer(video, url, true, () => {
                        if (!this.directorProxyForced && cam.proxy_url) {
                            this.directorProxyForced = true;
                            this.mountDirectorPlayer();
                        } else {
                            this.skipBrokenDirectorCam();
                        }
                    });
                } else if (cam.stream_type === 'MP4') {
                    video.onerror = () => {
                        if (!this.directorProxyForced && cam.proxy_url) {
                            this.directorProxyForced = true;
                            this.mountDirectorPlayer();
                        } else {
                            this.skipBrokenDirectorCam();
                        }
                    };
                    video.src = url;
                }
            });
        },

        cleanupDirectorPlayer() {
            if (this.directorHls) {
                try { this.directorHls.destroy(); } catch (e) {}
                this.directorHls = null;
            }
            if (this.directorMjpegTimer) {
                clearInterval(this.directorMjpegTimer);
                this.directorMjpegTimer = null;
            }
        },

        toggleDirectorProxy() {
            if (!this.directorCam) return;
            this.directorProxyForced = !this.directorProxyForced;
            this.mountDirectorPlayer();
            this.showToast(this.directorProxyForced ? 'Proxy Server diaktifkan pada Program Monitor.' : 'Proxy Server dimatikan pada Program Monitor.');
        },

        stepDirector(delta) {
            if (this.cameras.length === 0) return;
            const idx = this.directorCam ? this.cameras.findIndex(c => c.id === this.directorCam.id) : -1;
            const nextIdx = idx < 0 ? 0 : (idx + delta + this.cameras.length) % this.cameras.length;
            this.selectDirectorCam(this.cameras[nextIdx]);
        },

        async advanceDirectorPatrol() {
            let activeCams = this.cameras.filter(c => c.status !== 'Offline');
            const currentIdx = this.directorCam ? activeCams.findIndex(c => c.id === this.directorCam.id) : -1;

            if (currentIdx >= 0 && currentIdx + 1 < activeCams.length) {
                this.selectDirectorCam(activeCams[currentIdx + 1]);
                return;
            }

            if (this.meta.last_page > 1) {
                const nextPage = this.meta.current_page < this.meta.last_page ? this.meta.current_page + 1 : 1;
                await this.fetchCameras(nextPage);
                activeCams = this.cameras.filter(c => c.status !== 'Offline');
            }

            if (activeCams.length > 0) {
                this.selectDirectorCam(activeCams[0]);
            }
        },

        snapshotDirector() {
            const video = document.getElementById('director-video');
            if (!video || !video.videoWidth) {
                this.showToast('Snapshot hanya tersedia saat stream video HLS/MP4 sedang aktif.', 'error');
                return;
            }
            try {
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                const link = document.createElement('a');
                const code = (this.directorCam && this.directorCam.camera_code) ? this.directorCam.camera_code : 'cctv';
                link.download = code + '-' + Date.now() + '.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
                this.showToast('Snapshot PNG berhasil diunduh.');
            } catch (e) {
                this.showToast('Gagal mengambil snapshot (dibatasi CORS stream). Aktifkan Paksa Proxy terlebih dahulu.', 'error');
            }
        },

        recordDirectorClip() {
            if (this.clipRecording) {
                this.stopDirectorClip();
                return;
            }
            const video = document.getElementById('director-video');
            if (!video || !video.videoWidth) {
                this.showToast('Rekam klip hanya tersedia saat stream video HLS/MP4 sedang aktif.', 'error');
                return;
            }
            const streamFn = video.captureStream || video.mozCaptureStream;
            if (typeof streamFn !== 'function' || typeof MediaRecorder === 'undefined') {
                this.showToast('Browser ini belum mendukung perekaman klip langsung.', 'error');
                return;
            }
            try {
                const stream = streamFn.call(video);
                const mimeTypes = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
                const mimeType = mimeTypes.find(t => MediaRecorder.isTypeSupported(t)) || '';
                const chunks = [];
                const recorder = mimeType ? new MediaRecorder(stream, { mimeType }) : new MediaRecorder(stream);

                recorder.ondataavailable = (e) => {
                    if (e.data && e.data.size > 0) chunks.push(e.data);
                };
                recorder.onstop = () => {
                    this.clipRecording = false;
                    if (this.clipTimer) { clearInterval(this.clipTimer); this.clipTimer = null; }
                    if (chunks.length === 0) return;
                    const blob = new Blob(chunks, { type: mimeType || 'video/webm' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    const code = (this.directorCam && this.directorCam.camera_code) ? this.directorCam.camera_code : 'cctv';
                    a.href = url;
                    a.download = `${code}-clip-${Date.now()}.webm`;
                    a.click();
                    setTimeout(() => URL.revokeObjectURL(url), 5000);
                    this.showToast(`Klip video ${code} berhasil diunduh (.webm).`);
                };

                recorder.start(500);
                this.clipRecorder = recorder;
                this.clipRecording = true;
                this.clipSecondsLeft = 15;
                this.showToast('Merekam klip 15 detik... (Klik tombol lagi untuk berhenti lebih awal)');

                if (this.clipTimer) clearInterval(this.clipTimer);
                this.clipTimer = setInterval(() => {
                    this.clipSecondsLeft--;
                    if (this.clipSecondsLeft <= 0) {
                        this.stopDirectorClip();
                    }
                }, 1000);
            } catch (_) {
                this.showToast('Gagal merekam klip. Aktifkan Paksa Proxy pada kamera ini lalu coba lagi.', 'error');
            }
        },

        stopDirectorClip() {
            if (this.clipTimer) { clearInterval(this.clipTimer); this.clipTimer = null; }
            if (this.clipRecorder && this.clipRecorder.state !== 'inactive') {
                try { this.clipRecorder.stop(); } catch (_) {}
            }
            this.clipRecording = false;
        },

        async openUsersModal() {
            if (!this.isAdmin) return;
            this.usersModalOpen = true;
            this.userModalError = '';
            this.userModalSuccess = '';
            this.editingUser = null;
            try {
                const res = await fetch(`${this.baseUrl}/api/users`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (res.ok) {
                    this.usersList = json.users || [];
                } else {
                    this.userModalError = json.message || 'Gagal memuat daftar akun.';
                }
            } catch (_) {
                this.userModalError = 'Gagal terhubung ke server saat memuat akun.';
            }
        },

        async createUserAccount() {
            if (!this.isAdmin || this.userSaving) return;
            this.userSaving = true;
            this.userModalError = '';
            this.userModalSuccess = '';
            const submittedPassword = String(this.userForm.password || '');
            try {
                const payload = {
                    name: String(this.userForm.name || '').trim(),
                    password: submittedPassword,
                    role: String(this.userForm.role || 'viewer'),
                };
                const emailTrim = String(this.userForm.email || '').trim();
                if (emailTrim !== '') {
                    payload.email = emailTrim;
                }

                const res = await fetch(`${this.baseUrl}/api/users`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(payload),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat().find(Boolean) : null;
                    throw new Error(firstErr || json.message || 'Gagal menambah akun');
                }
                this.usersList.push(json.user);
                this.lastCreatedCredential = {
                    name: json.user.name,
                    email: json.user.email,
                    password: submittedPassword,
                    role: json.user.role,
                };
                this.userForm = { name: '', email: '', password: '', role: 'viewer' };
                this.userModalSuccess = json.message;
                this.showToast(json.message);
            } catch (e) {
                this.userModalError = e.message || 'Gagal menambah akun';
                this.showToast(this.userModalError, 'error');
            } finally {
                this.userSaving = false;
            }
        },

        startEditUser(u) {
            if (!u) return;
            this.userModalError = '';
            this.userModalSuccess = '';
            this.editingUser = {
                id: u.id,
                name: u.name,
                role: u.role || 'viewer',
                password: '',
            };
        },

        cancelEditUser() {
            this.editingUser = null;
        },

        async saveEditUser() {
            if (!this.isAdmin || !this.editingUser || this.userUpdating) return;
            this.userUpdating = true;
            this.userModalError = '';
            this.userModalSuccess = '';
            const newPassword = String(this.editingUser.password || '');
            try {
                const payload = {
                    name: String(this.editingUser.name || '').trim(),
                    role: String(this.editingUser.role || 'viewer'),
                };
                if (newPassword !== '') {
                    payload.password = newPassword;
                }

                const res = await fetch(`${this.baseUrl}/api/users/${this.editingUser.id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(payload),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat().find(Boolean) : null;
                    throw new Error(firstErr || json.message || 'Gagal memperbarui akun');
                }

                this.usersList = this.usersList.map(item => item.id === json.user.id ? json.user : item);
                if (newPassword !== '') {
                    this.lastCreatedCredential = {
                        name: json.user.name,
                        email: json.user.email,
                        password: newPassword,
                        role: json.user.role,
                    };
                }
                this.editingUser = null;
                this.userModalSuccess = json.message;
                this.showToast(json.message);
            } catch (e) {
                this.userModalError = e.message || 'Gagal memperbarui akun';
                this.showToast(this.userModalError, 'error');
            } finally {
                this.userUpdating = false;
            }
        },

        async copyLastCredential() {
            if (!this.lastCreatedCredential) return;
            const text = 'Username: ' + this.lastCreatedCredential.name
                + '\nPassword: ' + this.lastCreatedCredential.password
                + '\nRole: ' + this.lastCreatedCredential.role;
            try {
                await navigator.clipboard.writeText(text);
                this.showToast('Kredensial login berhasil disalin ke clipboard.');
            } catch (_) {
                this.showToast('Silakan salin username & password secara manual dari kotak kredensial.');
            }
        },

        async deleteUserAccount(u) {
            if (!this.isAdmin || !u) return;
            this.userModalError = '';
            this.userModalSuccess = '';
            try {
                const res = await fetch(`${this.baseUrl}/api/users/${u.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'Gagal menghapus akun');
                this.usersList = this.usersList.filter(item => item.id !== u.id);
                if (this.editingUser && this.editingUser.id === u.id) {
                    this.editingUser = null;
                }
                this.userModalSuccess = json.message;
                this.showToast(json.message);
            } catch (e) {
                this.userModalError = e.message || 'Gagal menghapus akun';
                this.showToast(this.userModalError, 'error');
            }
        },

        fullscreenDirector() {
            const el = document.getElementById('director-stage');
            if (!el) return;
            if (!document.fullscreenElement && el.requestFullscreen) {
                el.requestFullscreen().catch(() => {});
            } else if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(() => {});
            }
        },

        setMapStyle(style) {
            if (!['google', 'hybrid', 'dark', 'classic'].includes(style)) return;
            this.mapStyle = style;
            localStorage.setItem('cctv_map_style', style);
            this.updateMapTileLayer();
        },

        updateMapTileLayer() {
            if (!this.leafletMap || !window.L) return;
            if (this.leafletTile) this.leafletMap.removeLayer(this.leafletTile);

            const configs = {
                google: {
                    url: 'https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}',
                    opts: { subdomains: ['0', '1', '2', '3'], attribution: '&copy; Google Maps', maxZoom: 20 },
                },
                hybrid: {
                    url: 'https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
                    opts: { subdomains: ['0', '1', '2', '3'], attribution: '&copy; Google Satellite Hybrid', maxZoom: 20 },
                },
                dark: {
                    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
                    urlLabels: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}',
                    opts: { attribution: 'Tiles &copy; Esri &mdash; Esri, DeLorme, NAVTEQ', maxZoom: 20, maxNativeZoom: 16 },
                },
                classic: {
                    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                    opts: { attribution: '&copy; OpenStreetMap contributors', maxZoom: 19 },
                },
            };

            const selected = configs[this.mapStyle] || configs.google;
            const baseLayer = L.tileLayer(selected.url, selected.opts);
            if (selected.urlLabels) {
                const labelsLayer = L.tileLayer(selected.urlLabels, {
                    maxZoom: selected.opts.maxZoom,
                    maxNativeZoom: selected.opts.maxNativeZoom,
                });
                this.leafletTile = L.layerGroup([baseLayer, labelsLayer]);
            } else {
                this.leafletTile = baseLayer;
            }
            this.leafletTile.addTo(this.leafletMap);
        },

        setMapPreset(preset) {
            if (!this.leafletMap) return;
            if (preset === 'indonesia') {
                this.leafletMap.setView([-2.5, 118.0], 5);
            } else if (preset === 'jakarta') {
                this.leafletMap.setView([-6.2, 106.82], 11);
            } else if (preset === 'global') {
                this.leafletMap.setView([15, 20], 2);
            }
        },

        async loadRadarMap({ fromViewport = false, fitFilter = false } = {}) {
            if (!window.L) return;
            if (!this.leafletMap) {
                this.leafletMap = L.map('tactical-map', {
                    zoomControl: true,
                    worldCopyJump: true,
                    minZoom: 2,
                }).setView([-2.5, 118.0], 5);
                this.updateMapTileLayer();
                this.leafletLayer = L.markerClusterGroup({ chunkedLoading: true });
                this.mapClusterLayer = L.layerGroup();
                this.leafletMap.addLayer(this.leafletLayer);
                this.leafletMap.addLayer(this.mapClusterLayer);
                this.leafletMap.on('moveend', () => {
                    if (this.viewMode !== 'map') return;
                    clearTimeout(this.mapMoveTimer);
                    this.mapMoveTimer = setTimeout(() => {
                        this.loadRadarMap({ fromViewport: true });
                    }, 250);
                });
            }
            setTimeout(() => this.leafletMap.invalidateSize(), 150);

            if (this.mapAbortController) {
                this.mapAbortController.abort();
            }
            this.mapAbortController = new AbortController();
            this.mapLoading = true;

            try {
                const hasActiveFilter = (
                    (this.filters.category && this.filters.category !== 'ALL' && this.filters.category !== 'Semua') ||
                    (this.filters.source_portal && this.filters.source_portal !== 'ALL') ||
                    (this.filters.country && this.filters.country !== 'ALL') ||
                    (this.filters.region && this.filters.region !== 'ALL') ||
                    (this.filters.status && this.filters.status !== 'ALL') ||
                    (this.filters.q && this.filters.q.trim() !== '')
                );
                const shouldFitFilter = !fromViewport && (fitFilter || hasActiveFilter) && !this.mapPendingFocusCam;

                const params = new URLSearchParams({
                    category: this.filters.category,
                    source_portal: this.filters.source_portal,
                    country: this.filters.country,
                    region: this.filters.region,
                    status: this.filters.status,
                    q: this.filters.q,
                    cluster: '1',
                    zoom: String(this.leafletMap.getZoom()),
                });

                if (shouldFitFilter) {
                    params.set('include_bounds', '1');
                } else {
                    const b = this.leafletMap.getBounds();
                    const clampLat = (v) => Math.max(-90, Math.min(90, v));
                    const clampLng = (v) => Math.max(-180, Math.min(180, v));
                    params.set('south', clampLat(b.getSouth()).toFixed(6));
                    params.set('west', clampLng(b.getWest()).toFixed(6));
                    params.set('north', clampLat(b.getNorth()).toFixed(6));
                    params.set('east', clampLng(b.getEast()).toFixed(6));
                }

                const res = await fetch(`${this.baseUrl}/api/cameras/map-points?` + params.toString(), {
                    headers: { 'Accept': 'application/json' },
                    signal: this.mapAbortController.signal,
                });
                if (!res.ok) throw new Error('Gagal memuat titik GPS radar');
                const json = await res.json();
                const meta = json.meta || {};
                this.mapMode = json.mode || meta.mode || 'points';
                this.mapTotalWithGps = Number(meta.total_with_gps ?? (json.points || []).length);
                this.mapTotalWithoutGps = Number(meta.total_without_gps ?? 0);
                this.mapInViewport = Number(meta.in_viewport ?? (json.points || []).length);

                this.leafletLayer.clearLayers();
                this.mapClusterLayer.clearLayers();
                this.mapPointsById = {};

                if (shouldFitFilter && json.bounds && json.bounds.min_lat !== undefined) {
                    const b = json.bounds;
                    this.leafletMap.fitBounds(
                        [[b.min_lat, b.min_lng], [b.max_lat, b.max_lng]],
                        { padding: [35, 35], maxZoom: 14 }
                    );
                }

                if (this.mapMode === 'clusters') {
                    const clusters = json.clusters || [];
                    this.mapPointsCount = 0;

                    for (const c of clusters) {
                        const total = Number(c.count || 0);
                        const online = Number(c.online_count || 0);
                        const offline = Number(c.offline_count || 0);
                        const ratio = total > 0 ? online / total : 1;
                        const borderColor = ratio >= 0.8 ? '#4ADE80' : (ratio >= 0.4 ? '#F59E0B' : '#EF4444');
                        const glowColor = ratio >= 0.8 ? 'rgba(74,222,128,0.45)' : (ratio >= 0.4 ? 'rgba(245,158,11,0.45)' : 'rgba(239,68,68,0.45)');
                        const size = total >= 1000 ? 48 : (total >= 100 ? 42 : 36);
                        const label = total >= 1000 ? (total / 1000).toFixed(1).replace(/\.0$/, '') + 'k' : total.toLocaleString('id-ID');

                        const clusterIcon = L.divIcon({
                            className: 'cctv-cluster-marker',
                            iconSize: [size, size],
                            iconAnchor: [size / 2, size / 2],
                            html: '<div style="width:' + size + 'px;height:' + size + 'px;border-radius:9999px;background:rgba(5,10,20,0.9);border:2px solid ' + borderColor + ';box-shadow:0 0 14px ' + glowColor + ';display:flex;align-items:center;justify-content:center;color:#F8FAFC;font-family:monospace;font-size:11px;font-weight:700;">' + label + '</div>',
                        });

                        const marker = L.marker([c.lat, c.lng], { icon: clusterIcon });
                        const regionLabel = String(c.sample_region || 'Area Kamera').replace(/[<>&"']/g, '');
                        marker.bindTooltip(
                            '<div style="font-family:monospace;font-size:11px;">' +
                            '<strong>' + regionLabel + '</strong><br>' +
                            total.toLocaleString('id-ID') + ' kamera (' + online.toLocaleString('id-ID') + ' online, ' + offline.toLocaleString('id-ID') + ' offline)' +
                            '</div>',
                            { direction: 'top', offset: [0, -size / 2] }
                        );
                        marker.on('click', () => {
                            if (Math.abs(c.max_lat - c.min_lat) < 0.0005 && Math.abs(c.max_lng - c.min_lng) < 0.0005) {
                                this.leafletMap.setView([c.lat, c.lng], Math.min(this.leafletMap.getZoom() + 3, 14));
                            } else {
                                this.leafletMap.fitBounds([[c.min_lat, c.min_lng], [c.max_lat, c.max_lng]], { padding: [40, 40], maxZoom: 13 });
                            }
                        });
                        this.mapClusterLayer.addLayer(marker);
                    }
                    return;
                }

                const pts = json.points || [];
                this.mapPointsCount = pts.length;

                const makeCctvIcon = (borderColor, glowColor) => L.divIcon({
                    className: 'cctv-map-marker',
                    iconSize: [28, 28],
                    iconAnchor: [14, 14],
                    popupAnchor: [0, -14],
                    html: '<div style="width:28px;height:28px;border-radius:9999px;background:rgba(5,10,20,0.92);border:2px solid ' + borderColor + ';box-shadow:0 0 10px ' + glowColor + ',0 2px 6px rgba(0,0,0,0.65);display:flex;align-items:center;justify-content:center;">' +
                          '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="' + borderColor + '" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">' +
                          '<path d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>' +
                          '</svg></div>',
                });
                const icons = {
                    online: makeCctvIcon('#4ADE80', 'rgba(74,222,128,0.55)'),
                    pinned: makeCctvIcon('#F59E0B', 'rgba(245,158,11,0.6)'),
                    offline: makeCctvIcon('#EF4444', 'rgba(239,68,68,0.55)'),
                };

                let pendingMarker = null;
                for (const p of pts) {
                    this.mapPointsById[p.id] = p;
                    const icon = p.status === 'Offline' ? icons.offline : (p.is_pinned ? icons.pinned : icons.online);
                    const marker = L.marker([p.latitude, p.longitude], { icon });
                    const safeName = String(p.name || '').replace(/[<>&"']/g, '');
                    const safeLoc = String(p.region || p.location || '').replace(/[<>&"']/g, '');
                    marker.bindTooltip(safeName, { direction: 'top', offset: [0, -14] });
                    marker.bindPopup(
                        '<div style="min-width:205px">' +
                        '<div style="font-family:monospace;font-size:11px;color:#4ADE80">' + p.camera_code + ' • ' + p.status + '</div>' +
                        '<div style="font-weight:700;font-size:13px;margin:3px 0">' + safeName + '</div>' +
                        '<div style="font-size:11px;opacity:0.8;margin-bottom:8px">' + safeLoc + '</div>' +
                        '<div style="display:flex;gap:6px">' +
                        '<button type="button" onclick="window.__cctvOpenSpotlight(' + p.id + ')" ' +
                        'style="flex:1;padding:6px 8px;border-radius:6px;background:#4ADE80;color:#05080F;font-weight:700;font-size:11px;border:none;cursor:pointer;">' +
                        'LIVE FEED</button>' +
                        '<button type="button" onclick="window.__cctvToggleSelect(' + p.id + ')" ' +
                        'style="flex:1;padding:6px 8px;border-radius:6px;background:#10B981;color:#05080F;font-weight:700;font-size:11px;border:none;cursor:pointer;">' +
                        '+ COMMAND</button></div></div>'
                    );
                    this.leafletLayer.addLayer(marker);
                    if (this.mapPendingFocusCam && Number(this.mapPendingFocusCam.id) === Number(p.id)) {
                        pendingMarker = marker;
                    }
                }

                if (pendingMarker) {
                    setTimeout(() => {
                        pendingMarker.openPopup();
                    }, 120);
                    this.mapPendingFocusCam = null;
                }
            } catch (e) {
                if (e.name !== 'AbortError') {
                    this.showToast(e.message, 'error');
                }
            } finally {
                this.mapLoading = false;
            }
        },

        cleanupFocusPlayer() {
            if (this.focusHls) { this.focusHls.destroy(); this.focusHls = null; }
            if (this.focusMjpegTimer) { clearInterval(this.focusMjpegTimer); this.focusMjpegTimer = null; }
        },

        focusPlaybackUrl() {
            if (!this.focusCam) return '';
            const raw = this.focusCam.resolved_stream_url || this.focusCam.stream_url;
            return resolvePlaybackUrl(raw, this.focusCam.proxy_url, this.focusProxyForced || Boolean(this.focusCam.use_proxy));
        },

        focusMjpegUrl() {
            const base = this.focusPlaybackUrl();
            if (!base) return '';
            const sep = base.includes('?') ? '&' : '?';
            return base + sep + '_focus=' + this.focusMjpegTick;
        },

        openFocus(cam) {
            if (!cam) {
                this.showToast('Belum ada kamera yang tersedia untuk Mode Fokus.', 'error');
                return;
            }
            this.cleanupFocusPlayer();
            this.focusCam = cam;
            this.focusProxyForced = Boolean(cam.use_proxy);
            this.focusIncidentLogs = [];
            this.focusIncidentForm = { severity: 'info', note: '' };
            this.viewMode = 'focus';
            window.scrollTo({ top: 0, behavior: 'smooth' });

            this.mountFocusPlayer();
            this.fetchCameraIncidents(cam.id).then(logs => {
                if (this.focusCam && this.focusCam.id === cam.id) {
                    this.focusIncidentLogs = logs;
                }
            });
        },

        mountFocusPlayer() {
            const cam = this.focusCam;
            if (!cam || cam.status === 'Offline') return;

            this.cleanupFocusPlayer();
            if (cam.stream_type === 'MJPEG') {
                this.focusMjpegTick = Date.now();
                this.focusMjpegTimer = setInterval(() => {
                    if (this.viewMode === 'focus') this.focusMjpegTick = Date.now();
                }, 2500);
                return;
            }

            this.$nextTick(() => {
                const video = document.getElementById('focus-video');
                if (!video) return;
                const raw = cam.resolved_stream_url || cam.stream_url;
                const url = this.focusPlaybackUrl();
                if (cam.stream_type === 'HLS' || cam.stream_type === 'RTSP_BRIDGE') {
                    this.focusHls = createHlsPlayer(video, url, true, () => {
                        if (!this.focusProxyForced && cam.proxy_url) {
                            this.focusProxyForced = true;
                            this.mountFocusPlayer();
                        }
                    });
                } else if (cam.stream_type === 'MP4') {
                    video.src = url;
                }
            });
        },

        toggleFocusProxy() {
            if (!this.focusCam) return;
            this.focusProxyForced = !this.focusProxyForced;
            this.mountFocusPlayer();
            this.showToast(this.focusProxyForced ? 'Proxy Server diaktifkan pada layar fokus.' : 'Proxy Server dimatikan pada layar fokus.');
        },

        closeFocus() {
            this.cleanupFocusPlayer();
            this.viewMode = 'grid';
        },

        focusSwitchList() {
            const seen = new Set();
            const merged = [];
            for (const c of this.cameras) {
                if (!seen.has(c.id)) { seen.add(c.id); merged.push(c); }
            }
            if (this.focusCam && !seen.has(this.focusCam.id)) {
                merged.unshift(this.focusCam);
            }
            const q = (this.focusSearch || '').trim().toLowerCase();
            if (!q) return merged;
            return merged.filter(c =>
                (c.name || '').toLowerCase().includes(q)
                || (c.camera_code || '').toLowerCase().includes(q)
                || (c.location || '').toLowerCase().includes(q)
                || (c.region || '').toLowerCase().includes(q)
            );
        },

        stepFocus(delta) {
            const list = this.focusSwitchList();
            if (list.length === 0) return;
            const currentIdx = this.focusCam ? list.findIndex(c => c.id === this.focusCam.id) : -1;
            const nextIdx = currentIdx < 0
                ? 0
                : (currentIdx + delta + list.length) % list.length;
            this.openFocus(list[nextIdx]);
        },

        focusOnRadarMap(cam) {
            if (!cam || !cam.latitude || !cam.longitude) return;
            this.mapPendingFocusCam = cam;
            this.switchMode('map');
            setTimeout(() => {
                if (this.leafletMap) {
                    this.leafletMap.setView([cam.latitude, cam.longitude], 17);
                    this.loadRadarMap({ fromViewport: true });
                }
            }, 350);
        },

        captureFocusSnapshot() {
            if (!this.focusCam) return;
            const media = document.getElementById('focus-video') || document.getElementById('focus-img');
            captureMediaSnapshot(media, this.focusCam);
        },

        handleGlobalKeydown(event) {
            const tag = (event.target?.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                if (event.key === 'Escape') event.target.blur();
                return;
            }
            if (event.key === '/') {
                event.preventDefault();
                this.filterExpanded = true;
                this.$nextTick(() => this.$refs.searchInput?.focus());
                return;
            }
            if (event.key === '1') {
                event.preventDefault();
                this.quickSector('Sekitar Monas');
                return;
            }
            if (event.key === '2') {
                event.preventDefault();
                this.quickSector('Sekitar DPR MPR');
                return;
            }
            if (event.key === '3') {
                event.preventDefault();
                this.quickSector('Sekitar Bundaran HI');
                return;
            }
            if (event.key === '4') {
                event.preventDefault();
                this.quickSector('Kota Bandung');
                return;
            }
            if ((event.key === 'f' || event.key === 'F') && !event.ctrlKey && !event.metaKey) {
                event.preventDefault();
                this.toggleVideoWall();
                return;
            }
            if (this.selectorPreviewCam && event.key === 'Escape') {
                event.preventDefault();
                this.closeSelectorPreview();
                return;
            }
            if (this.commandMode && event.key === 'Escape') {
                event.preventDefault();
                this.exitCommandMode();
                return;
            }
            if (this.viewMode !== 'focus') return;
            if (event.key === 'ArrowRight') {
                event.preventDefault();
                this.stepFocus(1);
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                this.stepFocus(-1);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.closeFocus();
            }
        },

        async toggleTheme() {
            const next = this.theme === 'dark' ? 'light' : 'dark';
            this.theme = next;
            await this.persistPreferences({ active_theme: next });
        },

        async setGrid(mode) {
            this.gridMode = mode;
            localStorage.setItem('cctv_grid', mode);
            await this.persistPreferences({ default_grid: mode });
            this.fetchCameras(1);
        },

        async persistPreferences(payload) {
            try {
                await fetch(`${this.baseUrl}/preferences`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify(payload),
                });
            } catch (_) {}
        },

        openCreateModal() {
            this.editingId = null;
            this.form = {
                camera_code: this.nextCode, name: '', category: 'Publik', region: '', source_portal: '',
                stream_type: 'Auto', stream_url: '', location: '', latitude: '', longitude: '', use_proxy: false,
            };
            this.formModalOpen = true;
        },

        openEditModal(cam) {
            this.editingId = cam.id;
            this.form = {
                camera_code: cam.camera_code, name: cam.name, category: cam.category, region: cam.region || '',
                source_portal: cam.source_portal || '', stream_type: cam.stream_type || 'Auto', stream_url: cam.stream_url,
                location: cam.location, latitude: cam.latitude ?? '', longitude: cam.longitude ?? '', use_proxy: Boolean(cam.use_proxy),
            };
            this.formModalOpen = true;
        },

        async submitCameraForm() {
            this.saving = true;
            try {
                const url = this.editingId ? `${this.baseUrl}/api/cameras/${this.editingId}` : `${this.baseUrl}/api/cameras`;
                const method = this.editingId ? 'PUT' : 'POST';
                const payload = {
                    name: String(this.form.name).trim(),
                    category: String(this.form.category),
                    region: String(this.form.region).trim() || null,
                    source_portal: String(this.form.source_portal).trim() || null,
                    stream_type: String(this.form.stream_type),
                    stream_url: String(this.form.stream_url).trim(),
                    location: String(this.form.location).trim(),
                    latitude: this.form.latitude !== '' ? Number(this.form.latitude) : null,
                    longitude: this.form.longitude !== '' ? Number(this.form.longitude) : null,
                    use_proxy: Boolean(this.form.use_proxy),
                };

                const res = await fetch(url, {
                    method,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify(payload),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Gagal menyimpan kamera');

                this.formModalOpen = false;
                this.queryCache = {};
                this.showToast(json.message || 'Kamera tersimpan');
                await this.fetchCameras(1);
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.saving = false;
            }
        },

        async togglePinCamera(cam) {
            const prev = cam.is_pinned;
            cam.is_pinned = !prev;
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/${cam.id}/pin`, {
                    method: 'PATCH',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Gagal mengubah favorit');
                this.queryCache = {};
                this.kpi.pinned += cam.is_pinned ? 1 : -1;
                this.showToast(json.message);
            } catch (e) {
                cam.is_pinned = prev;
                this.showToast(e.message, 'error');
            }
        },

        async toggleCameraStatus(cam) {
            const nextStatus = cam.status === 'Online' ? 'Offline' : 'Online';
            const prevStatus = cam.status;
            cam.status = nextStatus;

            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/${cam.id}/status`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify({ status: nextStatus }),
                });
                if (!res.ok) throw new Error('Gagal mengubah status kamera');
                this.queryCache = {};
                this.kpi.online += nextStatus === 'Online' ? 1 : -1;
                this.kpi.offline += nextStatus === 'Offline' ? 1 : -1;
            } catch (e) {
                cam.status = prevStatus;
                this.showToast(e.message, 'error');
            }
        },

        async fetchCameraIncidents(cameraId) {
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/${cameraId}/incidents`, {
                    headers: { 'Accept': 'application/json' },
                });
                if (res.ok) {
                    const json = await res.json();
                    return json.incidents || [];
                }
            } catch (_) {}
            return [];
        },

        async postCameraIncident(cam, formPayload) {
            const res = await fetch(`${this.baseUrl}/api/cameras/${cam.id}/incidents`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                body: JSON.stringify(formPayload),
            });
            const json = await res.json();
            if (!res.ok) throw new Error(json.message || 'Gagal menyimpan catatan insiden');
            cam.incidents_count = json.incidents_count;
            this.queryCache = {};
            this.showToast(json.message);
            return json.incident;
        },

        async openIncidentModal(cam) {
            this.incidentTarget = cam;
            this.incidentLogs = [];
            this.incidentForm = { severity: 'info', note: '' };
            this.incidentLogs = await this.fetchCameraIncidents(cam.id);
        },

        async submitIncident() {
            if (!this.incidentTarget) return;
            this.incidentSaving = true;
            try {
                const created = await this.postCameraIncident(this.incidentTarget, this.incidentForm);
                this.incidentLogs.unshift(created);
                this.incidentForm.note = '';
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.incidentSaving = false;
            }
        },

        async submitFocusIncident() {
            if (!this.focusCam) return;
            this.focusIncidentSaving = true;
            try {
                const created = await this.postCameraIncident(this.focusCam, this.focusIncidentForm);
                this.focusIncidentLogs.unshift(created);
                this.focusIncidentForm.note = '';
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.focusIncidentSaving = false;
            }
        },

        async runHealthCheck() {
            this.healthChecking = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/health-check`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify(this.filters),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Cek kesehatan gagal');
                this.queryCache = {};
                this.showToast(json.message);
                await this.fetchCameras(this.meta.current_page || 1);
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.healthChecking = false;
            }
        },

        async runRepairOffline(syncFirst = false) {
            if (!this.isAdmin || this.repairingOffline) return;
            this.repairingOffline = true;
            this.showToast(syncFirst
                ? 'Menarik ulang sumber web & memperbaiki kamera offline...'
                : 'Memperbaiki kamera offline & URL YouTube...');
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/repair-offline`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify({ limit: 60, sync: Boolean(syncFirst) }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'Gagal menjalankan perbaikan kamera offline');
                this.queryCache = {};
                this.showToast(json.message || 'Perbaikan kamera offline selesai.');
                await this.fetchCameras(this.meta.current_page || 1);
            } catch (e) {
                this.showToast(e.message || 'Gagal memperbaiki kamera offline', 'error');
            } finally {
                this.repairingOffline = false;
            }
        },

        async repairSingleCamera(cam) {
            if (!this.isAdmin || !cam || this.repairingOffline) return;
            this.repairingOffline = true;
            this.showToast('Mencoba memperbaiki ' + (cam.camera_code || cam.name) + '...');
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/repair-offline`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify({ camera_id: cam.id }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(json.message || 'Gagal memperbaiki kamera');
                if (json.camera) {
                    this.cameras = this.cameras.map(c => c.id === json.camera.id ? json.camera : c);
                    this.selectedCameras = this.selectedCameras.map(c => c.id === json.camera.id ? json.camera : c);
                }
                this.queryCache = {};
                this.showToast(json.message || 'Pemeriksaan perbaikan kamera selesai.');
                await this.fetchCameras(this.meta.current_page || 1);
            } catch (e) {
                this.showToast(e.message || 'Gagal memperbaiki kamera', 'error');
            } finally {
                this.repairingOffline = false;
            }
        },

        askDeleteCamera(cam) {
            this.deleteTarget = cam;
        },

        async confirmDelete() {
            if (!this.deleteTarget) return;
            this.deleting = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/cameras/${this.deleteTarget.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Gagal menghapus kamera');

                this.cameras = this.cameras.filter(c => c.id !== this.deleteTarget.id);
                this.deleteTarget = null;
                this.queryCache = {};
                this.showToast(json.message);
                await this.fetchCameras(this.meta.current_page || 1);
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.deleting = false;
            }
        },

        async syncSources() {
            this.syncing = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/sync/sources`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify({ async: false }),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Sinkronisasi gagal');

                this.syncSummary = json;
                this.queryCache = {};
                this.showToast(json.message);
                await this.fetchCameras(1);
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.syncing = false;
            }
        },

        async submitBulkImport() {
            this.bulkSaving = true;
            try {
                const res = await fetch(`${this.baseUrl}/api/sync/bulk-import`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken() },
                    body: JSON.stringify(this.bulk),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Import gagal');

                this.syncSummary = json;
                this.bulkModalOpen = false;
                this.bulk.payload = '';
                this.queryCache = {};
                this.showToast(json.message);
                await this.fetchCameras(1);
            } catch (e) {
                this.showToast(e.message, 'error');
            } finally {
                this.bulkSaving = false;
            }
        },
    };
}

function resolvePlaybackUrl(rawUrl, proxyUrl, useProxy) {
    if (!rawUrl) return '';
    if (useProxy && proxyUrl) {
        return proxyUrl + '?url=' + encodeURIComponent(rawUrl);
    }
    return rawUrl;
}

function createHlsPlayer(video, url, lowLatency, onFatalError) {
    if (!video || !url) return null;
    if (window.Hls && Hls.isSupported()) {
        const hls = new Hls({
            enableWorker: true,
            lowLatencyMode: false,
            capLevelToPlayerSize: true,
            startFragPrefetch: true,
            liveSyncDurationCount: 1,
            liveMaxLatencyDurationCount: 4,
            manifestLoadingTimeOut: 20000,
            manifestLoadingMaxRetry: 3,
            levelLoadingTimeOut: 20000,
            fragLoadingTimeOut: 22000,
            fragLoadingMaxRetry: 3,
            maxBufferLength: lowLatency ? 8 : 6,
            maxMaxBufferLength: lowLatency ? 16 : 12,
            backBufferLength: 2,
        });
        hls.loadSource(url);
        hls.attachMedia(video);
        if (typeof onFatalError === 'function') {
            hls.on(Hls.Events.ERROR, (_, data) => {
                if (data.fatal) onFatalError(data);
            });
        }
        return hls;
    }
    if (video.canPlayType('application/vnd.apple.mpegurl')) {
        video.src = url;
    }
    return null;
}

function captureMediaSnapshot(media, cam) {
    if (!media || !cam) {
        window.__cctvNotify?.('Snapshot PNG langsung hanya mendukung stream Video/HLS/MJPEG (bukan Iframe eksternal).', 'error');
        return;
    }
    const width = media.videoWidth || media.naturalWidth || 1280;
    const height = media.videoHeight || media.naturalHeight || 720;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');

    try {
        ctx.drawImage(media, 0, 0, width, height);
        ctx.fillStyle = 'rgba(5, 8, 15, 0.78)';
        ctx.fillRect(0, height - 42, width, 42);
        ctx.fillStyle = '#4ADE80';
        ctx.font = 'bold 16px monospace';
        const stamp = new Date().toLocaleString('id-ID') + ' WIB';
        ctx.fillText(cam.camera_code + ' // ' + cam.name + ' // ' + stamp, 16, height - 16);

        const link = document.createElement('a');
        link.download = cam.camera_code + '_snapshot.png';
        link.href = canvas.toDataURL('image/png');
        link.click();
        window.__cctvNotify?.('Snapshot ' + cam.camera_code + ' berhasil diunduh.');
    } catch (_) {
        window.__cctvNotify?.('Browser memblokir capture lintas-origin. Aktifkan Proxy Server pada kamera ini untuk Snapshot.', 'error');
    }
}

function searchableFilter(options, defaultLabel, getter, setter) {
    return {
        open: false,
        query: '',
        options: Array.isArray(options) ? options : [],
        defaultLabel,
        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.query = '';
                this.$nextTick(() => this.$refs.comboInput?.focus());
            }
        },
        close() {
            this.open = false;
        },
        currentLabel() {
            const val = getter();
            if (!val || val === 'ALL') return this.defaultLabel;
            const found = this.options.find(o => o.value === val);
            return found ? found.label : val;
        },
        filtered() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(o =>
                String(o.label).toLowerCase().includes(q) ||
                String(o.value).toLowerCase().includes(q) ||
                String(o.group || '').toLowerCase().includes(q)
            );
        },
        pick(val) {
            setter(val);
            this.open = false;
            this.query = '';
        },
        pickFirst() {
            const list = this.filtered();
            if (list.length > 0) {
                this.pick(list[0].value);
            }
        },
    };
}

function cameraPlayer(cam, slotIndex = 0) {
    return {
        cam,
        slotIndex: Number(slotIndex) || 0,
        hls: null,
        mjpegTimer: null,
        mountTimer: null,
        observer: null,
        inViewport: true,
        ecoPaused: window.__cctvEcoMode ? window.__cctvEcoMode() : false,
        pageHidden: typeof document !== 'undefined' ? document.hidden : false,
        mjpegTick: Date.now(),
        sourceIndex: 0,
        usingProxy: Boolean(cam.use_proxy),
        errorMessage: '',
        streamState: cam.status === 'Offline' ? 'error' : 'loading',
        reconnectAttempts: 0,
        reconnectTimer: null,
        stallTimer: null,
        watchdogTimer: null,
        lastVideoTime: -1,
        freezeStrikes: 0,
        refreshNonce: 0,

        streamBadgeLabel() {
            if (this.cam.status === 'Offline' || this.streamState === 'error') return '⚠ GANGGUAN';
            if (this.streamState === 'reconnecting') return '⟳ RECONNECT';
            if (this.streamState === 'live') return '● LIVE';
            return '⟳ LOADING';
        },

        streamBadgeClass() {
            if (this.cam.status === 'Offline' || this.streamState === 'error') {
                return 'text-rose-300 border-rose-500/50 bg-rose-950/80';
            }
            if (this.streamState === 'reconnecting') {
                return 'text-amber-300 border-amber-500/50 bg-amber-950/80';
            }
            if (this.streamState === 'live') {
                return 'text-emerald-300 border-emerald-500/50 bg-emerald-950/80';
            }
            return 'text-cyan-300 border-cyan-500/40 bg-slate-950/85';
        },

        markLive() {
            this.reconnectAttempts = 0;
            this.errorMessage = '';
            this.streamState = 'live';
            if (this.stallTimer) { clearTimeout(this.stallTimer); this.stallTimer = null; }
        },

        markBuffering() {
            if (this.cam.status === 'Offline' || this.ecoPaused) return;
            if (this.streamState !== 'reconnecting' && this.streamState !== 'error') {
                this.streamState = 'loading';
            }
            if (this.stallTimer) clearTimeout(this.stallTimer);
            this.stallTimer = setTimeout(() => {
                if (this.inViewport && !this.ecoPaused && !this.pageHidden && this.cam.status !== 'Offline' && this.streamState !== 'live') {
                    this.scheduleReconnect('Stream lambat merespons (> 25 detik)');
                }
            }, 25000);
        },

        onVideoStalled() {
            this.markBuffering();
        },

        get allSources() {
            const list = [{
                source_portal: this.cam.source_portal,
                stream_type: this.cam.stream_type,
                stream_url: this.cam.resolved_stream_url || this.cam.stream_url,
            }];
            for (const b of (this.cam.backup_urls || [])) {
                if (b && b.stream_url) list.push(b);
            }
            return list;
        },

        get totalSources() { return this.allSources.length; },
        get currentSource() { return this.allSources[this.sourceIndex] || this.allSources[0]; },
        get activeType() { return this.currentSource?.stream_type || 'Embed'; },
        get activePortalName() { return this.currentSource?.source_portal || this.cam.source_portal; },

        get activePlaybackUrl() {
            return resolvePlaybackUrl(this.currentSource?.stream_url || '', this.cam.proxy_url, this.usingProxy);
        },

        get mjpegSrc() {
            const base = this.activePlaybackUrl;
            const sep = base.includes('?') ? '&' : '?';
            return `${base}${sep}_ts=${this.mjpegTick}`;
        },

        get iframePlaybackUrl() {
            const base = this.activePlaybackUrl;
            if (!base || !this.refreshNonce) return base;
            const sep = base.includes('?') ? '&' : '?';
            return `${base}${sep}_ref=${this.refreshNonce}`;
        },

        forceReloadStream() {
            if (this.cam.status === 'Offline' || this.ecoPaused) return;
            this.reconnectAttempts = 0;
            this.freezeStrikes = 0;
            this.lastVideoTime = -1;
            this.refreshNonce = Date.now();
            this.mjpegTick = Date.now();
            this.streamState = 'reconnecting';
            if (this.activeType === 'HLS' || this.activeType === 'RTSP_BRIDGE' || this.activeType === 'MP4') {
                this.initPlayer();
            } else {
                setTimeout(() => {
                    if (this.streamState === 'reconnecting') this.streamState = 'live';
                }, 1200);
            }
        },

        manualPlay() {
            this.ecoPaused = false;
            this.initPlayer();
        },

        initPlayer(stagger = false) {
            this.setupObservers();
            this.cleanup();
            if (this.cam.status === 'Offline' || this.ecoPaused || this.pageHidden) {
                this.streamState = this.cam.status === 'Offline' ? 'error' : 'loading';
                return;
            }
            if (this.streamState !== 'reconnecting') {
                this.streamState = 'loading';
            }

            const startDelay = stagger ? Math.min(this.slotIndex * 140, 2200) : 0;
            this.mountTimer = setTimeout(() => {
                this.$nextTick(() => {
                    if (this.activeType === 'HLS' || this.activeType === 'RTSP_BRIDGE') {
                        this.mountHls();
                    } else if (this.activeType === 'MP4') {
                        const video = this.$refs.videoEl;
                        if (video) video.src = this.activePlaybackUrl;
                    } else if (this.activeType === 'MJPEG') {
                        this.mjpegTimer = setInterval(() => {
                            if (this.inViewport) this.mjpegTick = Date.now();
                        }, 3500);
                    }
                });
            }, startDelay);
        },

        setupObservers() {
            if (this._observersReady) return;
            this._observersReady = true;

            this._ecoHandler = (e) => {
                this.ecoPaused = Boolean(e.detail);
                if (!this.ecoPaused) this.initPlayer();
                else this.cleanup();
            };
            window.addEventListener('cctv-eco-changed', this._ecoHandler);

            this._onlineHandler = () => {
                if (this.cam.status !== 'Offline' && !this.ecoPaused && (this.streamState === 'error' || this.streamState === 'reconnecting')) {
                    this.reconnectAttempts = 0;
                    this.streamState = 'reconnecting';
                    this.initPlayer();
                }
            };
            window.addEventListener('online', this._onlineHandler);

            this._refreshHandler = () => this.forceReloadStream();
            window.addEventListener('cctv-refresh-streams', this._refreshHandler);

            this._visHandler = () => {
                const hidden = document.hidden;
                if (this.pageHidden === hidden) return;
                this.pageHidden = hidden;
                if (hidden) {
                    this.cleanup();
                    const video = this.$refs.videoEl;
                    if (video) {
                        try { video.pause(); } catch (_) {}
                    }
                } else if (!this.ecoPaused && this.inViewport && this.cam.status !== 'Offline') {
                    this.initPlayer();
                }
            };
            document.addEventListener('visibilitychange', this._visHandler);

            if ('IntersectionObserver' in window && this.$refs.viewportEl) {
                this.observer = new IntersectionObserver((entries) => {
                    for (const entry of entries) {
                        this.inViewport = entry.isIntersecting;
                        const video = this.$refs.videoEl;
                        if (this.hls) {
                            if (entry.isIntersecting && !this.ecoPaused) this.hls.startLoad();
                            else if (!entry.isIntersecting) this.hls.stopLoad();
                        }
                        if (video) {
                            if (entry.isIntersecting && !this.ecoPaused) video.play().catch(() => {});
                            else if (!entry.isIntersecting) video.pause();
                        }
                    }
                }, { threshold: 0.1 });
                this.observer.observe(this.$refs.viewportEl);
            }
        },

        mountHls() {
            const video = this.$refs.videoEl;
            if (!video) return;
            this.hls = createHlsPlayer(video, this.activePlaybackUrl, false, (data) => {
                if (window.Hls && data?.type === Hls.ErrorTypes.MEDIA_ERROR && this.hls && this.reconnectAttempts === 0) {
                    this.reconnectAttempts++;
                    this.streamState = 'reconnecting';
                    this.hls.recoverMediaError();
                    return;
                }
                this.handleStreamError('HLS error: ' + (data?.details || 'fatal'));
            });
            this.markBuffering();
            this.startWatchdog();
        },

        startWatchdog() {
            if (this.watchdogTimer) clearInterval(this.watchdogTimer);
            this.lastVideoTime = -1;
            this.freezeStrikes = 0;
            this.watchdogTimer = setInterval(() => {
                const video = this.$refs.videoEl;
                if (!video || !this.inViewport || this.ecoPaused || this.pageHidden || this.cam.status === 'Offline') return;
                if (this.streamState !== 'live') return;
                if (video.paused) {
                    video.play().catch(() => {});
                }
                const cur = Number(video.currentTime || 0);
                if (cur > this.lastVideoTime + 0.05) {
                    this.lastVideoTime = cur;
                    this.freezeStrikes = 0;
                    return;
                }
                this.freezeStrikes++;
                if (this.freezeStrikes === 1 && this.hls && this.hls.liveSyncPosition) {
                    try {
                        video.currentTime = this.hls.liveSyncPosition;
                        video.play().catch(() => {});
                    } catch (_) {}
                } else if (this.freezeStrikes >= 2) {
                    this.freezeStrikes = 0;
                    this.streamState = 'reconnecting';
                    this.initPlayer();
                }
            }, 8000);
        },

        captureSnapshot() {
            const media = this.$refs.videoEl || this.$refs.imgEl;
            captureMediaSnapshot(media, this.cam);
        },

        handleStreamError(reason) {
            if (!this.usingProxy && (this.activeType === 'HLS' || this.activeType === 'MJPEG')) {
                this.usingProxy = true;
                this.streamState = 'reconnecting';
                this.initPlayer();
                return;
            }
            if (this.sourceIndex + 1 < this.totalSources) {
                this.sourceIndex++;
                this.usingProxy = Boolean(this.cam.use_proxy);
                this.streamState = 'reconnecting';
                this.initPlayer();
                return;
            }
            this.scheduleReconnect(reason);
        },

        scheduleReconnect(reason) {
            if (this.cam.status === 'Offline' || this.ecoPaused || this.pageHidden) return;
            const delays = [3000, 6000, 12000, 18000, 25000];
            const waitMs = this.reconnectAttempts >= 5 ? 45000 : (delays[this.reconnectAttempts] || 20000);
            this.reconnectAttempts++;
            this.streamState = this.reconnectAttempts > 5 ? 'error' : 'reconnecting';
            this.errorMessage = reason;

            if (this.reconnectTimer) clearTimeout(this.reconnectTimer);
            this.reconnectTimer = setTimeout(() => {
                if (this.cam.status !== 'Offline' && !this.ecoPaused) {
                    this.initPlayer();
                }
            }, waitMs);
        },

        switchBackupSource() {
            if (this.totalSources <= 1) return;
            this.sourceIndex = (this.sourceIndex + 1) % this.totalSources;
            this.usingProxy = Boolean(this.cam.use_proxy);
            this.initPlayer();
        },

        cleanup() {
            if (this.mountTimer) { clearTimeout(this.mountTimer); this.mountTimer = null; }
            if (this.hls) { this.hls.destroy(); this.hls = null; }
            if (this.mjpegTimer) { clearInterval(this.mjpegTimer); this.mjpegTimer = null; }
            if (this.reconnectTimer) { clearTimeout(this.reconnectTimer); this.reconnectTimer = null; }
            if (this.stallTimer) { clearTimeout(this.stallTimer); this.stallTimer = null; }
            if (this.watchdogTimer) { clearInterval(this.watchdogTimer); this.watchdogTimer = null; }
        },

        destroy() {
            this.cleanup();
            if (this.observer) { this.observer.disconnect(); this.observer = null; }
            if (this._ecoHandler) {
                window.removeEventListener('cctv-eco-changed', this._ecoHandler);
                this._ecoHandler = null;
            }
            if (this._onlineHandler) {
                window.removeEventListener('online', this._onlineHandler);
                this._onlineHandler = null;
            }
            if (this._refreshHandler) {
                window.removeEventListener('cctv-refresh-streams', this._refreshHandler);
                this._refreshHandler = null;
            }
            if (this._visHandler) {
                document.removeEventListener('visibilitychange', this._visHandler);
                this._visHandler = null;
            }
        },
    };
}
</script>

{{-- HYBRID LIVE DRONE OVERLAY DOCK (CCTV + LIVE DRONE DALAM 1 LAYAR) --}}
<div x-data="hybridDroneDock({ baseUrl: '{{ url('/') }}' })"
     x-init="init()"
     @toggle-hybrid-drone.window="toggleDock()"
     class="fixed bottom-3 left-3 right-3 sm:left-auto sm:bottom-4 sm:right-4 z-50 flex flex-col items-end gap-2 pointer-events-none">

    {{-- Floating Trigger Pill when Live Drone is ON AIR and Dock is minimized --}}
    <button type="button"
            x-show="!dockOpen && liveDrones.length > 0" x-cloak
            @click.prevent="openDock()"
            class="pointer-events-auto inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-slate-950/95 border border-emerald-400/70 text-emerald-300 font-mono text-xs font-bold shadow-[0_0_24px_rgba(16,185,129,0.35)] hover:bg-emerald-500/20 transition-all cursor-pointer">
        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
        <span x-text="'HYBRID DRONE · ' + liveDrones.length + ' ON AIR'"></span>
    </button>

    {{-- Expandable Hybrid Live Drone Panel --}}
    <div x-show="dockOpen" x-cloak x-transition
         class="pointer-events-auto rounded-2xl hud-glass border border-amber-500/50 bg-[#05080F]/95 shadow-2xl overflow-hidden flex flex-col transition-all w-full"
         :class="expanded ? 'sm:w-[760px]' : 'sm:w-[420px]'">
        <div class="px-3 py-2 sm:px-3.5 border-b border-amber-500/30 bg-black/50 flex items-center justify-between gap-2 font-mono text-xs">
            <div class="flex items-center gap-2 min-w-0">
                <span class="w-2 h-2 rounded-full shrink-0" :class="liveDrones.length > 0 ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400'"></span>
                <span class="font-bold text-amber-300 truncate" x-text="'HYBRID DRONE WALL (' + liveDrones.length + ' ON AIR)'"></span>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" @click.prevent="expanded = !expanded"
                        class="hidden sm:inline-flex px-2 py-0.5 rounded border border-slate-700 text-[10px] text-slate-300 hover:border-amber-400 cursor-pointer"
                        x-text="expanded ? 'Kecil' : 'Besar'"></button>
                <a href="{{ route('drone.index') }}"
                   class="px-2 py-0.5 rounded border border-cyan-500/40 text-[10px] text-cyan-300 hover:bg-cyan-500/15">Portal</a>
                <button type="button" @click.prevent="closeDock()"
                        class="px-2 py-0.5 rounded border border-rose-500/40 text-[10px] text-rose-300 hover:bg-rose-500/15 cursor-pointer">✕</button>
            </div>
        </div>

        <div class="p-2.5">
            <div x-show="liveDrones.length === 0" class="py-6 px-4 text-center font-mono text-xs text-slate-400 space-y-1">
                <div class="text-amber-300 font-bold">BELUM ADA DRONE ON AIR</div>
                <p class="text-[11px]">Video udara akan otomatis tampil di sini begitu pilot menyalakan siaran.</p>
            </div>

            <div x-show="liveDrones.length > 0" class="grid gap-2"
                 :class="liveDrones.length >= 2 && expanded ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'">
                <template x-for="drone in liveDrones.slice(0, 2)" :key="drone.id">
                    <div class="relative aspect-video rounded-xl overflow-hidden border border-emerald-500/40 bg-black"
                         x-data="hybridDroneTile(drone)"
                         x-init="connect()"
                         @hybrid-dock-close.window="disconnect()">
                        <video x-ref="vid" autoplay muted playsinline controls class="w-full h-full object-cover bg-black"></video>
                        <div class="absolute top-1.5 left-1.5 px-2 py-0.5 rounded bg-black/75 border border-emerald-400/50 text-[10px] font-mono font-bold text-emerald-300 backdrop-blur pointer-events-none">
                            <span x-text="drone.drone_code + ' · ' + drone.name"></span>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

{{-- MODAL LOG AUDIT LOGIN (ADMIN ONLY) --}}
<div x-data="loginAuditModal({ baseUrl: '{{ url('/') }}' })"
     @open-audit-modal.window="open()"
     x-show="isOpen" x-cloak
     class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="w-full max-w-4xl hud-card hud-bracket rounded-2xl border border-emerald-500/40 bg-[#070B14] text-slate-100 overflow-hidden flex flex-col max-h-[88vh]"
         @click.outside="isOpen = false">
        <div class="px-5 py-3.5 border-b border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-white">Log Audit Login Command Center</h3>
                <p class="text-xs font-mono text-slate-400">Rekam jejak login berhasil, gagal, terkunci, dan logout (IP, waktu WIB, perangkat).</p>
            </div>
            <div class="flex items-center gap-2 font-mono text-xs">
                <select x-model="statusFilter" @change="load()"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-xs text-slate-200">
                    <option value="">Semua Status</option>
                    <option value="success">SUCCESS</option>
                    <option value="failed">FAILED</option>
                    <option value="locked">LOCKED</option>
                    <option value="logout">LOGOUT</option>
                </select>
                <a href="{{ route('api.audit_logs.export') }}"
                   class="px-3 py-1 rounded-lg border border-emerald-500/50 bg-emerald-500/15 text-emerald-300 font-bold">Export CSV</a>
                <button type="button" @click.prevent="isOpen = false"
                        class="px-2.5 py-1 rounded-lg border border-slate-700 text-slate-300 hover:text-white cursor-pointer">✕</button>
            </div>
        </div>
        <div class="overflow-auto flex-1">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-slate-900/90 text-[10px] uppercase text-slate-400 border-b border-slate-800 sticky top-0">
                    <tr>
                        <th class="px-4 py-2.5">Waktu (WIB)</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">User / Identifier</th>
                        <th class="px-4 py-2.5">Role</th>
                        <th class="px-4 py-2.5">IP Address</th>
                        <th class="px-4 py-2.5">Perangkat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    <tr x-show="loading"><td colspan="6" class="px-4 py-8 text-center text-slate-400">Memuat log audit...</td></tr>
                    <tr x-show="!loading && logs.length === 0"><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada catatan aktivitas login.</td></tr>
                    <template x-for="row in logs" :key="row.id">
                        <tr class="hover:bg-white/[0.02]">
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-300" x-text="formatTime(row.created_at)"></td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                      :class="row.status === 'success'
                                          ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-300'
                                          : (row.status === 'logout'
                                              ? 'bg-cyan-500/15 border-cyan-500/40 text-cyan-300'
                                              : 'bg-rose-500/15 border-rose-500/40 text-rose-300')"
                                      x-text="(row.status || '').toUpperCase()"></span>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="text-white font-semibold" x-text="row.user_name"></div>
                                <div class="text-[10px] text-slate-400" x-text="row.identifier"></div>
                            </td>
                            <td class="px-4 py-2.5 uppercase text-amber-300" x-text="row.role"></td>
                            <td class="px-4 py-2.5 text-cyan-300" x-text="row.ip_address"></td>
                            <td class="px-4 py-2.5 max-w-xs truncate text-slate-400" :title="row.user_agent" x-text="row.user_agent"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function hybridDroneDock(cfg) {
    return {
        baseUrl: cfg.baseUrl,
        dockOpen: false,
        expanded: false,
        liveDrones: [],

        init() {
            this.poll();
            setInterval(() => {
                if (!document.hidden) this.poll();
            }, 6000);
        },

        toggleDock() {
            if (this.dockOpen) {
                this.closeDock();
            } else {
                this.openDock();
            }
        },

        openDock() {
            this.dockOpen = true;
            this.poll();
        },

        closeDock() {
            this.dockOpen = false;
            window.dispatchEvent(new CustomEvent('hybrid-dock-close'));
        },

        async poll() {
            try {
                const res = await fetch(`${this.baseUrl}/api/drones/sync-live`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ status: 'Live' }),
                });
                if (!res.ok) return;
                const json = await res.json();
                this.liveDrones = (json.data || []).filter((d) => d.status === 'Live');
            } catch (_) {}
        },
    };
}

function hybridDroneTile(drone) {
    return {
        drone,
        pc: null,
        hls: null,

        async connect() {
            const video = this.$refs.vid;
            if (!video) return;
            const whepUrl = this.drone.webrtc_whep_url || (this.drone.webrtc_playback_url ? this.drone.webrtc_playback_url.replace(/\/+$/, '') + '/whep' : '');
            if (whepUrl && typeof RTCPeerConnection !== 'undefined') {
                try {
                    const pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] });
                    const stream = new MediaStream();
                    let attached = false;
                    pc.addTransceiver('video', { direction: 'recvonly' });
                    pc.addTransceiver('audio', { direction: 'recvonly' });
                    pc.ontrack = (e) => {
                        if (e.track) stream.addTrack(e.track);
                        if (!attached) {
                            attached = true;
                            video.srcObject = stream;
                            video.play().catch(() => {});
                        }
                    };
                    const offer = await pc.createOffer();
                    await pc.setLocalDescription(offer);
                    await new Promise((r) => {
                        if (pc.iceGatheringState === 'complete') return r();
                        const t = setTimeout(r, 350);
                        pc.onicegatheringstatechange = () => {
                            if (pc.iceGatheringState === 'complete') { clearTimeout(t); r(); }
                        };
                    });
                    const res = await fetch(whepUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/sdp' },
                        body: pc.localDescription.sdp,
                    });
                    if (res.ok) {
                        await pc.setRemoteDescription({ type: 'answer', sdp: await res.text() });
                        this.pc = pc;
                        return;
                    }
                    pc.close();
                } catch (_) {}
            }
            if (window.Hls && window.Hls.isSupported() && this.drone.proxy_stream_url) {
                const hls = new window.Hls({ lowLatencyMode: true, liveSyncDurationCount: 1 });
                this.hls = hls;
                hls.loadSource(this.drone.proxy_stream_url);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.MANIFEST_PARSED, () => video.play().catch(() => {}));
            }
        },

        disconnect() {
            if (this.pc) { try { this.pc.close(); } catch (_) {} this.pc = null; }
            if (this.hls) { this.hls.destroy(); this.hls = null; }
        },
    };
}

function loginAuditModal(cfg) {
    return {
        baseUrl: cfg.baseUrl,
        isOpen: false,
        loading: false,
        statusFilter: '',
        logs: [],

        open() {
            this.isOpen = true;
            this.load();
        },

        async load() {
            this.loading = true;
            try {
                const qs = this.statusFilter ? `?status=${encodeURIComponent(this.statusFilter)}` : '';
                const res = await fetch(`${this.baseUrl}/api/audit-logs${qs}`, { headers: { 'Accept': 'application/json' } });
                if (res.ok) {
                    const json = await res.json();
                    this.logs = json.data || [];
                }
            } catch (_) {} finally {
                this.loading = false;
            }
        },

        formatTime(iso) {
            if (!iso) return '-';
            const d = new Date(iso);
            return Number.isNaN(d.getTime()) ? '-' : d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
        },
    };
}
</script>
@endsection
