@extends('layouts.app', ['initialTheme' => 'dark'])

@section('title', $expired ? 'Link Pantau Kedaluwarsa // Live Drone' : ($drone->drone_code . ' · ' . $drone->name . ' // Live Pantau Sementara'))

@section('content')
@if($expired)
<div class="min-h-screen flex items-center justify-center p-6">
    <div class="max-w-md w-full hud-card hud-bracket rounded-2xl border border-rose-500/40 p-6 text-center space-y-4">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-rose-500/15 border border-rose-500/40 flex items-center justify-center text-rose-400">
            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
        </div>
        <h1 class="text-lg font-bold text-white">Link Pantau Sementara Tidak Aktif</h1>
        <p class="text-xs font-mono text-slate-400">
            Tautan siaran drone ini sudah melewati batas waktu berlaku atau telah dicabut oleh Admin Command Center.
        </p>
        <p class="text-[11px] font-mono text-amber-300/90">
            Hubungi operator Command Center untuk meminta link pantau baru.
        </p>
    </div>
</div>
@else
<div x-data="guestDroneViewer({
        drone: @js([
            'id' => $drone->id,
            'drone_code' => $drone->drone_code,
            'name' => $drone->name,
            'drone_model' => $drone->drone_model,
            'pilot_name' => $drone->pilot_name,
            'sector_mission' => $drone->sector_mission,
            'stream_mode' => $drone->stream_mode,
            'use_proxy' => $drone->use_proxy,
            'webrtc_playback_url' => $drone->webrtc_playback_url,
            'webrtc_whep_url' => $webrtcWhepUrl,
            'resolved_playback_url' => $drone->resolved_playback_url,
            'proxy_stream_url' => $streamProxyUrl,
            'latitude' => $drone->latitude,
            'longitude' => $drone->longitude,
        ]),
        expiresAt: '{{ $shareLink->expires_at->toIso8601String() }}',
        label: @js($shareLink->label ?? 'Pantau Sementara'),
     })"
     x-init="init()"
     class="min-h-screen flex flex-col bg-[#05080F] text-slate-100">

    <header class="shrink-0 hud-glass border-b border-amber-500/30 px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <span class="px-2.5 py-1 rounded-md bg-amber-500/20 border border-amber-400/50 text-amber-300 font-mono text-xs font-bold shrink-0"
                  x-text="drone.drone_code"></span>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="font-bold text-sm sm:text-base text-white truncate" x-text="drone.name"></h1>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-mono font-bold border"
                          :class="streamState === 'live'
                              ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300'
                              : 'bg-amber-500/15 border-amber-500/40 text-amber-300'">
                        <span class="w-1.5 h-1.5 rounded-full"
                              :class="streamState === 'live' ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400'"></span>
                        <span x-text="streamState === 'live' ? 'ON AIR' : 'MENUNGGU SINYAL'"></span>
                    </span>
                </div>
                <p class="font-mono text-[11px] text-slate-400 truncate">
                    <span x-text="label"></span>
                    <span x-show="drone.sector_mission" x-text="' · ' + drone.sector_mission"></span>
                    <span x-show="drone.pilot_name" x-text="' · Pilot: ' + drone.pilot_name"></span>
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 font-mono text-xs">
            <span class="px-2.5 py-1 rounded-md bg-slate-900 border border-slate-700 text-cyan-300 text-[11px]"
                  x-text="liveClock"></span>
            <span class="px-2.5 py-1 rounded-md bg-amber-500/15 border border-amber-500/40 text-amber-300 text-[11px]"
                  x-text="'Akses: ' + expiryCountdown"></span>
            <button type="button"
                    x-show="useVideoElement()"
                    @click.prevent="captureSnapshot()"
                    class="px-2.5 py-1 rounded-md bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/50 text-emerald-200 text-[11px] font-bold cursor-pointer">
                Snapshot Foto
            </button>
            <button type="button"
                    @click.prevent="reconnect()"
                    class="px-2.5 py-1 rounded-md bg-amber-500 hover:bg-amber-400 text-slate-950 text-[11px] font-bold cursor-pointer">
                Reconnect
            </button>
        </div>
    </header>

    <main class="flex-1 flex flex-col p-3 sm:p-5 max-w-[1600px] w-full mx-auto">
        <div class="relative flex-1 min-h-[70vh] rounded-2xl overflow-hidden border border-amber-500/35 bg-black shadow-2xl">
            <video x-show="useVideoElement()"
                   x-ref="videoEl"
                   autoplay muted playsinline controls
                   class="w-full h-full object-cover bg-black"></video>

            <template x-if="!useVideoElement()">
                <iframe :src="drone.resolved_playback_url"
                        class="w-full h-full min-h-[70vh] border-0 bg-black"
                        allow="autoplay; fullscreen; picture-in-picture"
                        allowfullscreen></iframe>
            </template>

            {{-- Telemetry HUD Overlay --}}
            <div x-show="useVideoElement() && streamState === 'live'" x-cloak
                 class="absolute top-3 left-3 z-10 flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
                <span class="px-2 py-0.5 rounded bg-black/75 border border-emerald-400/50 text-emerald-300 font-bold backdrop-blur"
                      x-text="activeMode === 'webrtc' ? '● WEBRTC <1s' : '● HLS PROXY'"></span>
                <span x-show="telemetry.resolution"
                      class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-slate-200 backdrop-blur"
                      x-text="telemetry.resolution"></span>
                <span x-show="telemetry.fps > 0"
                      class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-cyan-300 backdrop-blur"
                      x-text="telemetry.fps + ' FPS'"></span>
                <span x-show="telemetry.rttMs !== null"
                      class="px-2 py-0.5 rounded bg-black/75 border border-white/15 text-amber-300 backdrop-blur"
                      x-text="telemetry.rttMs + ' ms'"></span>
            </div>

            {{-- Waiting Overlay --}}
            <div x-show="useVideoElement() && streamState !== 'live'"
                 class="absolute inset-0 flex items-center justify-center p-6 bg-slate-950/90">
                <div class="max-w-sm rounded-2xl border border-amber-500/40 bg-black/80 p-5 text-center space-y-2.5">
                    <div class="font-mono text-xs font-bold text-amber-300"
                         x-text="streamState === 'connecting' ? 'MENGHUBUNGKAN STREAM DRONE...' : 'MENUNGGU SINYAL PILOT DRONE...'"></div>
                    <p class="text-xs text-slate-400">Halaman ini akan otomatis menyambung kembali saat pilot memulai siaran langsung.</p>
                    <button type="button" @click.prevent="reconnect()"
                            class="px-4 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-mono text-xs font-bold cursor-pointer">
                        Coba Sambung Sekarang
                    </button>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
function guestDroneViewer(cfg) {
    return {
        drone: cfg.drone,
        expiresAt: new Date(cfg.expiresAt),
        label: cfg.label,
        liveClock: '',
        expiryCountdown: '--:--:--',
        streamState: 'standby',
        activeMode: 'webrtc',
        pc: null,
        hls: null,
        statsTimer: null,
        retryTimer: null,
        telemetry: { resolution: '', fps: 0, rttMs: null },

        useVideoElement() {
            return this.drone.stream_mode === 'RTMP_INGEST' || this.drone.stream_mode === 'HLS';
        },

        init() {
            this.tickClock();
            setInterval(() => this.tickClock(), 1000);
            if (!this.useVideoElement()) {
                this.streamState = 'live';
                return;
            }
            this.$nextTick(() => this.connect());
            this.retryTimer = setInterval(() => {
                if (!document.hidden && this.streamState === 'standby') {
                    this.connect();
                }
            }, 5000);
        },

        tickClock() {
            const now = new Date();
            this.liveClock = now.toLocaleTimeString('id-ID', { hour12: false }) + ' WIB';
            const diffSec = Math.max(0, Math.floor((this.expiresAt.getTime() - now.getTime()) / 1000));
            if (diffSec <= 0) {
                window.location.reload();
                return;
            }
            const h = String(Math.floor(diffSec / 3600)).padStart(2, '0');
            const m = String(Math.floor((diffSec % 3600) / 60)).padStart(2, '0');
            const s = String(diffSec % 60).padStart(2, '0');
            this.expiryCountdown = `${h}:${m}:${s}`;
        },

        destroyPlayer() {
            clearInterval(this.statsTimer);
            this.statsTimer = null;
            if (this.pc) {
                try { this.pc.onconnectionstatechange = null; this.pc.close(); } catch (_) {}
                this.pc = null;
            }
            if (this.hls) {
                this.hls.destroy();
                this.hls = null;
            }
            this.telemetry = { resolution: '', fps: 0, rttMs: null };
        },

        reconnect() {
            this.destroyPlayer();
            if (this.useVideoElement()) {
                this.connect();
            }
        },

        async connect() {
            const video = this.$refs.videoEl;
            if (!video) return;
            this.destroyPlayer();
            this.streamState = 'connecting';

            const whepUrl = this.drone.webrtc_whep_url || (this.drone.webrtc_playback_url ? this.drone.webrtc_playback_url.replace(/\/+$/, '') + '/whep' : '');
            if (this.drone.stream_mode === 'RTMP_INGEST' && whepUrl && typeof RTCPeerConnection !== 'undefined') {
                const pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] });
                const stream = new MediaStream();
                let attached = false;
                let disconnectTimer = null;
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
                pc.onconnectionstatechange = () => {
                    if (pc.connectionState === 'connected') {
                        clearTimeout(disconnectTimer);
                    } else if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                        clearTimeout(disconnectTimer);
                        if (!attached) {
                            this.attachHls();
                        } else {
                            this.destroyPlayer();
                            this.streamState = 'standby';
                        }
                    } else if (pc.connectionState === 'disconnected') {
                        clearTimeout(disconnectTimer);
                        disconnectTimer = setTimeout(() => {
                            if (pc.connectionState === 'disconnected' || pc.connectionState === 'failed') {
                                this.destroyPlayer();
                                this.streamState = 'standby';
                            }
                        }, 3500);
                    }
                };
                try {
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
                    if (res.status === 401 || res.status === 403) {
                        pc.close();
                        window.location.reload();
                        return;
                    }
                    if (res.status === 404) {
                        pc.close();
                        this.streamState = 'standby';
                        return;
                    }
                    if (res.ok) {
                        await pc.setRemoteDescription({ type: 'answer', sdp: await res.text() });
                        this.pc = pc;
                        this.activeMode = 'webrtc';
                        this.streamState = 'live';
                        this.startStatsPoll(video);
                        return;
                    }
                    pc.close();
                } catch (_) {
                    try { pc.close(); } catch (__) {}
                }
            }

            this.attachHls();
        },

        attachHls() {
            const video = this.$refs.videoEl;
            if (!video) return;
            this.destroyPlayer();
            this.activeMode = 'hls';
            const src = this.drone.use_proxy ? this.drone.proxy_stream_url : this.drone.resolved_playback_url;
            if (window.Hls && window.Hls.isSupported()) {
                const hls = new window.Hls({ lowLatencyMode: true, liveSyncDurationCount: 1 });
                this.hls = hls;
                hls.loadSource(src);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                    this.streamState = 'live';
                    video.play().catch(() => {});
                    this.startStatsPoll(video);
                });
                hls.on(window.Hls.Events.ERROR, (_, data) => {
                    if (data && data.fatal) {
                        this.destroyPlayer();
                        this.streamState = 'standby';
                    }
                });
            } else {
                video.src = src;
                video.play().catch(() => {});
            }
        },

        startStatsPoll(video) {
            clearInterval(this.statsTimer);
            this.statsTimer = setInterval(async () => {
                if (video.videoWidth > 0 && video.videoHeight > 0) {
                    this.telemetry.resolution = `${video.videoWidth}x${video.videoHeight}`;
                }
                if (this.pc) {
                    try {
                        const stats = await this.pc.getStats();
                        stats.forEach((r) => {
                            if (r.type === 'inbound-rtp' && r.kind === 'video' && typeof r.framesPerSecond === 'number') {
                                this.telemetry.fps = Math.round(r.framesPerSecond);
                            }
                            if (r.type === 'candidate-pair' && r.state === 'succeeded' && typeof r.currentRoundTripTime === 'number') {
                                this.telemetry.rttMs = Math.round(r.currentRoundTripTime * 1000);
                            }
                        });
                    } catch (_) {}
                }
            }, 1500);
        },

        captureSnapshot() {
            const video = this.$refs.videoEl;
            if (!video || video.readyState < 2) return;
            const w = video.videoWidth || 1280;
            const h = video.videoHeight || 720;
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(video, 0, 0, w, h);

            const barH = Math.max(44, Math.round(h * 0.075));
            ctx.fillStyle = 'rgba(5, 8, 15, 0.78)';
            ctx.fillRect(0, h - barH, w, barH);
            ctx.fillStyle = '#F59E0B';
            ctx.fillRect(0, h - barH, 5, barH);

            const fontSize = Math.max(13, Math.round(h * 0.022));
            ctx.font = `bold ${fontSize}px monospace`;
            ctx.fillStyle = '#FFFFFF';
            const leftText = `${this.drone.drone_code} · ${this.drone.name}${this.drone.sector_mission ? ' · ' + this.drone.sector_mission : ''}`;
            ctx.fillText(leftText, 16, h - Math.round(barH * 0.42));

            ctx.font = `${Math.max(11, fontSize - 2)}px monospace`;
            ctx.fillStyle = '#67E8F9';
            const nowStr = new Date().toLocaleString('id-ID', { hour12: false }) + ' WIB';
            const coords = (this.drone.latitude != null && this.drone.longitude != null) ? ` · ${Number(this.drone.latitude).toFixed(5)}, ${Number(this.drone.longitude).toFixed(5)}` : '';
            ctx.fillText(`${nowStr}${coords}`, 16, h - Math.round(barH * 0.14));

            const a = document.createElement('a');
            a.href = canvas.toDataURL('image/png');
            a.download = `SNAPSHOT_${this.drone.drone_code}_${Date.now()}.png`;
            a.click();
        },
    };
}
</script>
@endif
@endsection
