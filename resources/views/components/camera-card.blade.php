<template x-for="(cam, camIdx) in cameras" :key="cam.id">
    <article
        x-data="cameraPlayer(cam, camIdx)"
        x-init="initPlayer(true)"
        :style="cam.status === 'Offline' ? 'order: 99;' : (streamState === 'error' ? 'order: 50;' : 'order: 1;')"
        class="hud-card hud-bracket hud-glow border overflow-hidden flex flex-col transition-all duration-200 group/card"
        :class="[
            commandMode ? 'h-full min-h-0 rounded-2xl ring-1 ring-inset ring-white/10' : 'rounded-xl shadow-lg',
            (commandMode && (cameras.length === 5 || cameras.length === 8 || cameras.length === 11) && camIdx === 0) ? 'lg:col-span-2' : '',
            (!commandMode && gridMode === '1+5' && camIdx === 0) ? 'md:col-span-2 md:row-span-2' : '',
            commandMode
                ? (streamState === 'error'
                    ? 'border-rose-500/75 shadow-[0_12px_28px_rgba(0,0,0,0.65),0_0_18px_rgba(244,63,94,0.25)]'
                    : (streamState === 'reconnecting'
                        ? 'border-amber-400/75 shadow-[0_12px_28px_rgba(0,0,0,0.65),0_0_18px_rgba(245,158,11,0.22)]'
                        : 'border-orange-400/40 hover:border-orange-300 shadow-[0_12px_28px_rgba(0,0,0,0.65),0_0_20px_rgba(6,182,212,0.16)]'))
                : (cam.is_pinned ? 'border-amber-400/60 dark:border-amber-400/50' : 'border-slate-300/80 dark:border-orange-500/30 hover:border-orange-400')
        ]"
        x-on:destroy="destroy()">

        {{-- Card Header: Code + Category + Pin + Status (hidden in Command Center mode) --}}
        <div x-show="!commandMode"
             class="border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-2"
             :class="(gridMode === '4x4' || gridMode === '5x5') ? 'px-2.5 py-1.5' : 'px-3.5 py-2.5'">
            <div class="flex items-center gap-1.5 min-w-0">
                <span class="font-mono font-semibold px-1.5 py-0.5 rounded bg-orange-500/10 text-orange-700 dark:text-hudcyan border border-orange-500/30 shrink-0"
                      :class="(gridMode === '4x4' || gridMode === '5x5') ? 'text-[10px]' : 'text-[11px] px-2'"
                      x-text="cam.camera_code"></span>
                <span x-show="gridMode !== '5x5'"
                      class="font-mono text-[10px] uppercase px-1.5 py-0.5 rounded bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300 shrink-0"
                      x-text="cam.category"></span>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button x-show="isAdmin" type="button"
                        @click.prevent="togglePinCamera(cam)"
                        :title="cam.is_pinned ? 'Lepas dari Favorit' : 'Sematkan ke Favorit'"
                        class="p-1 rounded transition-colors"
                        :class="cam.is_pinned ? 'text-amber-400 bg-amber-500/15' : 'text-slate-400 hover:text-amber-400'">
                    <svg class="w-3.5 h-3.5" :fill="cam.is_pinned ? 'currentColor' : 'none'" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                    </svg>
                </button>
                <span class="inline-flex items-center gap-1.5 font-mono text-[11px] font-semibold px-2 py-0.5 rounded-full"
                      :class="cam.status === 'Online'
                          ? 'bg-emerald-500/15 text-emerald-700 dark:text-hudemerald border border-emerald-500/30'
                          : 'bg-rose-500/15 text-rose-700 dark:text-hudcrimson border border-rose-500/30'">
                    <span class="w-1.5 h-1.5 rounded-full"
                          :class="cam.status === 'Online' ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'"></span>
                    <span x-text="cam.status"></span>
                </span>
            </div>
        </div>

        {{-- Video Viewport --}}
        <div x-ref="viewportEl"
             @dblclick.prevent="openFocus(cam)"
             title="Klik 2x untuk Zoom Fokus"
             class="relative bg-slate-950 overflow-hidden group cursor-zoom-in"
             :class="commandMode ? 'flex-1 w-full h-full min-h-0' : 'aspect-video'">
            {{-- Offline / TV Static Overlay --}}
            <div x-show="cam.status === 'Offline'"
                 class="absolute inset-0 z-20 tv-static bg-slate-950/90 flex flex-col items-center justify-center p-4 text-center">
                <svg class="w-8 h-8 text-hudcrimson mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 2.829a4.978 4.978 0 01-1.414-2.83m-1.414 5.658a9 9 0 01-2.167-9.238m7.824 2.167a1 1 0 111.414 1.414m-1.414-1.414L3 3m8.293 8.293l1.414 1.414" />
                </svg>
                <p class="font-mono text-xs text-hudcrimson font-semibold tracking-wider">NO SIGNAL // STREAM OFFLINE</p>
                <p class="font-mono text-[10px] text-slate-400 mt-1" x-text="errorMessage || 'Menunggu koneksi ulang atau jalur cadangan'"></p>
                <button x-show="isAdmin && !commandMode"
                        type="button"
                        @click.prevent="repairSingleCamera(cam)"
                        :disabled="repairingOffline"
                        class="mt-3 px-3 py-1.5 rounded-lg border border-emerald-400/60 bg-emerald-500/20 hover:bg-emerald-500/35 text-emerald-300 font-mono text-[11px] font-semibold transition-colors disabled:opacity-50 cursor-pointer">
                    <span x-text="repairingOffline ? 'Memperbaiki...' : 'Perbaiki Kamera Ini'"></span>
                </button>
            </div>

            {{-- Bandwidth Saver / Click-to-Play Overlay --}}
            <div x-show="cam.status !== 'Offline' && ecoPaused"
                 x-cloak
                 class="absolute inset-0 z-20 bg-slate-950/85 flex flex-col items-center justify-center p-4 text-center">
                <button type="button"
                        @click.prevent="manualPlay()"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-orange-500/20 border border-orange-400/60 text-orange-300 hover:bg-orange-500/30 font-mono text-xs transition-all">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M8 5v14l11-7z" />
                    </svg>
                    <span>PUTAR STREAM (MODE HEMAT)</span>
                </button>
                <span class="mt-2 font-mono text-[10px] text-slate-400" x-text="activeType + ' // ' + activePortalName"></span>
            </div>

            {{-- HLS / HTML5 Video Player --}}
            <template x-if="(activeType === 'HLS' || activeType === 'RTSP_BRIDGE' || activeType === 'MP4') && !ecoPaused">
                <video x-ref="videoEl"
                       crossorigin="anonymous"
                       class="w-full h-full object-cover"
                       :controls="!commandMode"
                       muted
                       autoplay
                       playsinline
                       @playing="markLive()"
                       @waiting="markBuffering()"
                       @stalled="onVideoStalled()"
                       x-on:error="handleStreamError('Video error')"></video>
            </template>

            {{-- MJPEG / Snapshot Auto-Refresh Viewer --}}
            <template x-if="activeType === 'MJPEG' && !ecoPaused">
                <img x-ref="imgEl"
                     :src="mjpegSrc"
                     crossorigin="anonymous"
                     @load="markLive()"
                     x-on:error="handleStreamError('MJPEG frame gagal dimuat')"
                     alt="CCTV Feed"
                     class="w-full h-full object-cover">
            </template>

            {{-- Clean Iframe Embed / WebRTC Player --}}
            <template x-if="(activeType === 'Embed' || activeType === 'WebRTC' || activeType === 'Custom') && !ecoPaused">
                <iframe :src="iframePlaybackUrl"
                        @load="markLive()"
                        class="w-full h-full border-0"
                        allow="autoplay; fullscreen; picture-in-picture"
                        loading="lazy"
                        referrerpolicy="strict-origin-when-cross-origin"></iframe>
            </template>

            {{-- Telemetry HUD & Real-time Stream Status Badge --}}
            <div class="pointer-events-none absolute top-2 left-2 z-10 flex items-center gap-1.5">
                <span class="inline-flex items-center gap-1.5 font-mono text-[10px] font-semibold px-2 py-0.5 rounded-md bg-slate-950/85 backdrop-blur-sm border shadow"
                      :class="streamBadgeClass()">
                    <span x-show="streamState === 'live'" class="relative flex h-1.5 w-1.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-emerald-400"></span>
                    </span>
                    <span x-text="streamBadgeLabel()"></span>
                </span>
                <span x-show="!commandMode"
                      class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-slate-950/75 text-orange-300 border border-orange-500/30"
                      x-text="activeType"></span>
                <span x-show="!commandMode && usingProxy"
                      class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/40">
                    PROXY
                </span>
                <span x-show="!commandMode && sourceIndex > 0"
                      class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/40"
                      x-text="'BACKUP #' + sourceIndex"></span>
            </div>

            {{-- Quick Command Center Focus Trigger --}}
            <button type="button"
                    @click.prevent="openFocus(cam)"
                    title="Fokus Command Center (Workstation)"
                    class="absolute top-2 right-2 z-10 inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-mono text-[10px] transition-all"
                    :class="commandMode
                        ? 'bg-orange-500 text-slate-950 font-bold opacity-0 group-hover:opacity-100 shadow-lg'
                        : 'bg-slate-950/80 border border-orange-500/40 text-orange-300 hover:bg-orange-500/25 hover:border-orange-400 opacity-85 group-hover:opacity-100'">
                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <span>FOKUS</span>
            </button>

            {{-- Command Center Minimal Location Bar --}}
            <div x-show="commandMode" x-cloak
                 class="pointer-events-none absolute inset-x-0 bottom-0 z-10 bg-gradient-to-t from-slate-950/95 via-slate-950/70 to-transparent px-3 pt-6 pb-2 flex items-end justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-sans text-xs sm:text-sm font-semibold text-white truncate drop-shadow" x-text="cam.name || cam.location"></p>
                    <p class="font-mono text-[10px] text-orange-300/85 truncate" x-text="(cam.region ? cam.region + ' · ' : '') + activePortalName"></p>
                </div>
                <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-orange-500/20 text-orange-200 border border-orange-400/35 shrink-0"
                      x-text="cam.camera_code"></span>
            </div>
        </div>

        {{-- Card Body: Clean Metadata + Compact Hover/Menu Actions (hidden in Command Center mode) --}}
        <div x-show="!commandMode"
             x-data="{ menuOpen: false }"
             @click.outside="menuOpen = false"
             class="flex-1 flex flex-col justify-between relative"
             :class="(gridMode === '4x4' || gridMode === '5x5') ? 'p-2.5 gap-1.5' : 'p-3 gap-2'">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <h3 class="font-semibold text-slate-900 dark:text-white leading-snug truncate"
                        :class="gridMode === '5x5' ? 'text-xs' : 'text-sm'"
                        x-text="cam.name"></h3>
                    <div class="mt-0.5 flex items-center gap-1.5 text-slate-500 dark:text-slate-400 truncate"
                         :class="(gridMode === '4x4' || gridMode === '5x5') ? 'text-[11px]' : 'text-xs'">
                        <svg class="w-3 h-3 text-orange-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span class="truncate" x-text="cam.region ? (cam.region + ' — ' + cam.location) : cam.location"></span>
                    </div>
                </div>

                {{-- Compact Actions: Utama (1+5), + Command, and Menu ⋮ --}}
                <div class="flex items-center gap-1 shrink-0">
                    <button x-show="gridMode === '1+5' && camIdx > 0"
                            type="button"
                            @click.prevent="swapToMain(camIdx)"
                            title="Tukar ke Layar Utama"
                            class="text-[10px] font-mono px-2 py-1 rounded border border-amber-400/60 bg-amber-500/15 text-amber-400 hover:bg-amber-500/25 font-bold transition-colors">
                        ⇄ Utama
                    </button>
                    <button type="button"
                            @click.prevent="toggleSelectCamera(cam)"
                            :title="isCameraSelected(cam.id) ? 'Hapus dari Pilihan' : 'Pilih ke Board Campuran / Command'"
                            class="text-[10px] font-mono px-1.5 py-1 rounded border transition-all"
                            :class="isCameraSelected(cam.id)
                                ? 'bg-emerald-500/20 border-emerald-400 text-emerald-500 dark:text-emerald-300 font-bold'
                                : 'border-slate-300 dark:border-slate-700 text-slate-500 dark:text-slate-400 opacity-80 group-hover/card:opacity-100 hover:border-emerald-500 hover:text-emerald-400'">
                        <span x-text="isCameraSelected(cam.id) ? '✓' : '+'"></span>
                    </button>
                    <div class="relative">
                        <button type="button"
                                @click.prevent="menuOpen = !menuOpen"
                                title="Menu Aksi Kamera"
                                class="p-1 rounded-lg border border-slate-300/70 dark:border-slate-700/80 text-slate-500 dark:text-slate-300 hover:border-orange-500 hover:text-orange-400 transition-colors">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v.01M12 12v.01M12 19v.01" />
                            </svg>
                        </button>
                        <div x-show="menuOpen" x-cloak
                             x-transition
                             class="absolute right-0 bottom-full mb-1.5 w-44 rounded-xl border border-slate-300 dark:border-orange-500/40 bg-white dark:bg-slate-950 shadow-2xl p-1.5 z-30 font-mono text-[11px] space-y-0.5">
                            <button type="button" @click="openFocus(cam); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-orange-500/15 text-slate-700 dark:text-slate-200 flex items-center justify-between">
                                <span>Zoom Fokus</span><span class="text-[10px] text-orange-400">2x Klik</span>
                            </button>
                            <button type="button" @click="forceReloadStream(); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-emerald-500/15 text-slate-700 dark:text-slate-200">
                                Segarkan Stream
                            </button>
                            <button type="button" @click="captureSnapshot(); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-orange-500/15 text-slate-700 dark:text-slate-200">
                                Snapshot PNG
                            </button>
                            <button type="button" @click="openIncidentModal(cam); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-amber-500/15 text-slate-700 dark:text-slate-200 flex items-center justify-between">
                                <span>Catat Insiden</span>
                                <span x-show="cam.incidents_count > 0" class="text-amber-400" x-text="'(' + cam.incidents_count + ')'"></span>
                            </button>
                            <button x-show="totalSources > 1" type="button" @click="switchBackupSource(); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-orange-500/15 text-orange-500">
                                Ganti Jalur (<span x-text="(sourceIndex + 1) + '/' + totalSources"></span>)
                            </button>
                            <button x-show="isAdmin" type="button" @click="toggleCameraStatus(cam); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-slate-200/60 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200"
                                    x-text="cam.status === 'Online' ? 'Set Offline' : 'Set Online'"></button>
                            <button x-show="isAdmin" type="button" @click="openEditModal(cam); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-orange-500/15 text-orange-500">
                                Edit Kamera
                            </button>
                            <button x-show="isAdmin" type="button" @click="askDeleteCamera(cam); menuOpen = false"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-rose-500/15 text-rose-500">
                                Hapus Kamera
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </article>
</template>
