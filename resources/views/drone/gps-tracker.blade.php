@extends('layouts.app', ['initialTheme' => 'dark'])

@section('title', 'Pilot GPS Tracker // ' . $drone->drone_code)

@section('content')
<div x-data="pilotGpsTracker({
        droneCode: @js($drone->drone_code),
        droneName: @js($drone->name),
        updateUrl: @js($updateUrl),
        gpsToken: @js($gpsToken),
     })"
     class="min-h-screen bg-[#05080F] text-slate-100 flex items-center justify-center p-4">

    <div class="w-full max-w-md hud-card hud-bracket rounded-2xl border border-amber-500/45 p-5 space-y-4">
        <div class="flex items-center justify-between gap-2 border-b border-slate-800 pb-3">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-amber-500/20 border border-amber-400/50 text-amber-300 font-mono text-xs font-bold" x-text="droneCode"></span>
                    <h1 class="text-sm font-bold text-white" x-text="droneName"></h1>
                </div>
                <p class="text-[11px] font-mono text-slate-400 mt-1">Pilot GPS Companion · Kirim koordinat live ke Peta Command Center</p>
            </div>
            <span class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold border"
                  :class="tracking ? 'bg-emerald-500/20 border-emerald-400/60 text-emerald-300' : 'bg-slate-800 border-slate-700 text-slate-400'"
                  x-text="tracking ? '● LIVE GPS' : 'STANDBY'"></span>
        </div>

        <div class="grid grid-cols-2 gap-2.5 font-mono text-xs">
            <div class="rounded-xl border border-slate-800 bg-black/40 p-3">
                <div class="text-[10px] text-slate-400">LATITUDE</div>
                <div class="text-sm font-bold text-cyan-300 mt-0.5" x-text="coords.lat !== null ? coords.lat.toFixed(6) : '-'"></div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-black/40 p-3">
                <div class="text-[10px] text-slate-400">LONGITUDE</div>
                <div class="text-sm font-bold text-cyan-300 mt-0.5" x-text="coords.lng !== null ? coords.lng.toFixed(6) : '-'"></div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-black/40 p-3">
                <div class="text-[10px] text-slate-400">KETINGGIAN / SPEED</div>
                <div class="text-xs font-bold text-amber-300 mt-0.5"
                     x-text="(coords.alt !== null ? Math.round(coords.alt) + ' m' : '-') + ' · ' + (coords.speedKmh !== null ? coords.speedKmh.toFixed(1) + ' km/j' : '-')"></div>
            </div>
            <div class="rounded-xl border border-slate-800 bg-black/40 p-3">
                <div class="text-[10px] text-slate-400">ARAH / TERKIRIM</div>
                <div class="text-xs font-bold text-emerald-300 mt-0.5"
                     x-text="(coords.heading !== null ? Math.round(coords.heading) + '°' : '-') + ' · ' + sentCount + 'x'"></div>
            </div>
        </div>

        <div x-show="statusMessage" class="rounded-lg border px-3 py-2 font-mono text-[11px]"
             :class="hasError ? 'border-rose-500/50 bg-rose-500/10 text-rose-200' : 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200'"
             x-text="statusMessage"></div>

        <div class="flex flex-col gap-2">
            <button type="button"
                    @click.prevent="tracking ? stopTracking() : startTracking()"
                    class="w-full py-3 rounded-xl font-mono text-xs font-bold transition-all cursor-pointer"
                    :class="tracking
                        ? 'bg-rose-600 hover:bg-rose-500 text-white'
                        : 'bg-emerald-500 hover:bg-emerald-400 text-slate-950'"
                    x-text="tracking ? 'HENTIKAN PELACAKAN GPS' : 'MULAI KIRIM GPS REAL-TIME'"></button>
            <p class="text-[10px] font-mono text-slate-500 text-center">
                Biarkan layar tetap menyala di HP/Remote Pilot. Lokasi dikirim otomatis setiap 4 detik ke Peta Operasi Drone.
            </p>
        </div>
    </div>
</div>

<script>
function pilotGpsTracker(cfg) {
    return {
        droneCode: cfg.droneCode,
        droneName: cfg.droneName,
        updateUrl: cfg.updateUrl,
        gpsToken: cfg.gpsToken,
        tracking: false,
        watchId: null,
        lastPushAt: 0,
        sentCount: 0,
        statusMessage: '',
        hasError: false,
        coords: { lat: null, lng: null, alt: null, heading: null, speedKmh: null },

        startTracking() {
            if (!navigator.geolocation) {
                this.hasError = true;
                this.statusMessage = 'Browser/HP ini tidak mendukung GPS Geolocation.';
                return;
            }
            this.tracking = true;
            this.hasError = false;
            this.statusMessage = 'Mengunci satelit GPS perangkat...';

            this.watchId = navigator.geolocation.watchPosition(
                (pos) => {
                    const c = pos.coords;
                    this.coords = {
                        lat: c.latitude,
                        lng: c.longitude,
                        alt: typeof c.altitude === 'number' ? c.altitude : null,
                        heading: typeof c.heading === 'number' && !Number.isNaN(c.heading) ? c.heading : null,
                        speedKmh: typeof c.speed === 'number' && c.speed >= 0 ? c.speed * 3.6 : null,
                    };
                    const now = Date.now();
                    if (now - this.lastPushAt >= 3500) {
                        this.lastPushAt = now;
                        this.pushCoords();
                    }
                },
                (err) => {
                    this.hasError = true;
                    this.statusMessage = 'Gagal membaca GPS: ' + (err.message || 'Pastikan izin lokasi HP aktif.');
                },
                { enableHighAccuracy: true, maximumAge: 2000, timeout: 10000 }
            );
        },

        stopTracking() {
            if (this.watchId !== null && navigator.geolocation) {
                navigator.geolocation.clearWatch(this.watchId);
                this.watchId = null;
            }
            this.tracking = false;
            this.hasError = false;
            this.statusMessage = 'Pelacakan GPS dihentikan.';
        },

        async pushCoords() {
            if (this.coords.lat === null || this.coords.lng === null) return;
            let batteryPct = null;
            try {
                if (navigator.getBattery) {
                    const bat = await navigator.getBattery();
                    batteryPct = Math.round(bat.level * 100);
                }
            } catch (_) {}

            try {
                const res = await fetch(this.updateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Drone-Gps-Token': this.gpsToken,
                    },
                    body: JSON.stringify({
                        t: this.gpsToken,
                        latitude: this.coords.lat,
                        longitude: this.coords.lng,
                        altitude_m: this.coords.alt,
                        heading_deg: this.coords.heading,
                        speed_kmh: this.coords.speedKmh,
                        battery_pct: batteryPct,
                    }),
                });
                if (res.ok) {
                    this.sentCount += 1;
                    this.hasError = false;
                    this.statusMessage = 'Terkirim ke Command Center (' + new Date().toLocaleTimeString('id-ID', { hour12: false }) + ' WIB)';
                } else {
                    this.hasError = true;
                    this.statusMessage = 'Server menolak update GPS (HTTP ' + res.status + ').';
                }
            } catch (_) {
                this.hasError = true;
                this.statusMessage = 'Koneksi internet terganggu, mencoba ulang otomatis...';
            }
        },
    };
}
</script>
@endsection
