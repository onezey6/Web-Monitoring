/**
 * MonitorBos 3D Drone & FPV Flight Simulator Engine (Real HD Scenic Multi-Level v4)
 * Supports:
 *  - Mode 1: DJI Mavic 2 Enterprise GPS Mode (Self-leveling, Altitude Hold, Active Brake, 3-Axis Stabilized Gimbal 0..-90 deg)
 *  - Mode 2: FPV Angle Mode (Manual throttle + self-level tilt limit)
 *  - Mode 3: FPV Acro Mode (Full 6-DOF Quaternion manual angular rates + Betaflight-style Expo)
 *  - 4 Real-HD Scenic Progressive Levels:
 *      Level 1 (training): Sirkuit Taman, Danau Kecil, Hanggar & Windsock (10 Gates)
 *      Level 2 (city):     Patroli Kota Monas, Sungai + Jembatan, Air Mancur, Helipad Atap & Videotron (8 Gates)
 *      Level 3 (coastal):  Teluk Pantai, Dermaga, Kontainer + Crane, Mercusuar 360°, Kapal & Helipad Laut (8 Gates)
 *      Level 4 (mountain): Lembah Pegunungan, Danau + Air Terjun, Jembatan Gantung & 4 Turbin Angin (8 Gates)
 *  - 3 Atmospheric Lighting Modes: Siang Cerah (day), Sore Golden (sunset), Malam Taktis (night)
 *  - 3 Performance/Graphics Presets: Ringan (low), HD (hd), Ultra (ultra)
 *  - 3 Camera Views: FPV/Gimbal Cockpit, Spring-Damped Chase 3D, Ground LOS
 *  - Direct DJI USB Serial (RM500/Mavic 2) + Web Gamepad API + Keyboard
 */
(function (window) {
    'use strict';

    const STORAGE_KEY = 'monitorbos_drone_sim_gamepad_v1';
    const GFX_STORAGE_KEY = 'monitorbos_drone_sim_gfx_v1';

    const DEFAULT_CALIBRATION = {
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
    };

    const BEGINNER_STEPS = [
        {
            id: 'takeoff_hover',
            number: 1,
            title: 'Lepas Landas & Hover Stabil',
            instruction: 'Tahan [W] (atau dorong Stik Kiri ke atas) hingga masuk cincin biru di atas Helipad (≥ 3.5 m), lalu lepas stik agar melayang tenang.',
            keys: 'TAHAN [W] / STIK KIRI ↑',
            tip: 'Lepas semua tombol saat sudah di dalam cincin — GPS otomatis menahan posisi drone.',
        },
        {
            id: 'pitch_forward',
            number: 2,
            title: 'Terbang Maju & Rem (Pitch)',
            instruction: 'Tahan [↑] (Panah Atas / Stik Kanan ke atas) untuk terbang maju memasuki cincin target hijau di depan.',
            keys: 'TAHAN [↑] MAJU · [↓] MUNDUR',
            tip: 'Lepas tombol panah kapan saja untuk mengerem otomatis di udara.',
        },
        {
            id: 'roll_strafe',
            number: 3,
            title: 'Geser Kiri & Kanan (Roll)',
            instruction: 'Geser drone menyamping ke cincin kiri dengan [←], lalu lanjut geser ke cincin kanan dengan [→].',
            keys: 'TAHAN [←] KIRI · [→] KANAN',
            tip: 'Gerakan Roll menggeser badan drone menyamping tanpa memutar arah kamera.',
        },
        {
            id: 'yaw_360',
            number: 4,
            title: 'Putar Panorama 360° (Yaw)',
            instruction: 'Tahan [A] atau [D] (Stik Kiri kiri/kanan) untuk memutar hidung drone perlahan hingga satu putaran penuh 360°.',
            keys: 'TAHAN [A] / [D] PUTAR ARAH',
            tip: 'Putaran Yaw dipakai pilot untuk memantau area sekitar sebelum bermanuver.',
        },
        {
            id: 'gimbal_camera',
            number: 5,
            title: 'Kontrol Gimbal & Sudut Kamera',
            instruction: 'Tahan [E] untuk menundukkan gimbal kamera ke bawah (≤ -30°), lalu tekan [C] untuk mencoba tampilan kamera FPV / 3D.',
            keys: 'TAHAN [E] GIMBAL · TEKAN [C] KAMERA',
            tip: 'Tekan [Q] untuk menaikkan kembali sudut gimbal kamera ke depan.',
        },
        {
            id: 'gates_combo',
            number: 6,
            title: 'Manuver Gabungan (3 Gerbang)',
            instruction: 'Gabungkan semua kendali! Terbangkan drone melewati 3 Gerbang Hijau lebar di depan secara berurutan.',
            keys: 'W/S + A/D + PANAH ARUS HALUS',
            tip: 'Ikuti cahaya hijau gerbang aktif — gerakkan stik perlahan agar lintasan mulus.',
        },
        {
            id: 'precision_landing',
            number: 7,
            title: 'Pendaratan Presisi di Helipad H',
            instruction: 'Arahkan drone kembali ke atas Helipad H (ikuti cahaya hijau pemandu), lalu tahan [S] perlahan hingga mendarat mulus!',
            keys: 'POSISI DI HELIPAD H · TAHAN [S] TURUN',
            tip: 'Turunkan perlahan dekat tanah untuk merasakan bantalan udara (ground-effect).',
        },
    ];

    const LEVELS = [
        {
            key: 'beginner',
            number: 0,
            title: 'Mode Pemula · Akademi Pilot Dasar',
            subtitle: '7 Tahap Interaktif · Take-Off, Hover, Pitch, Roll, Yaw, Gimbal & Landing',
            nextKey: 'training',
            isBeginner: true,
        },
        {
            key: 'training',
            number: 1,
            title: 'Level 1 · Sirkuit Taman & Hanggar',
            subtitle: 'Lapangan Hijau · Danau Kecil · Hanggar · Windsock',
            nextKey: 'city',
        },
        {
            key: 'city',
            number: 2,
            title: 'Level 2 · Kota Monas & Sungai',
            subtitle: 'Tugu Monas · Sungai & Jembatan · Air Mancur · Helipad Atap',
            nextKey: 'coastal',
        },
        {
            key: 'coastal',
            number: 3,
            title: 'Level 3 · Teluk Pantai & Mercusuar',
            subtitle: 'Laut Berombak · Mercusuar 360° · Dermaga · Kapal & Helipad Laut',
            nextKey: 'mountain',
        },
        {
            key: 'mountain',
            number: 4,
            title: 'Level 4 · Lembah Gunung & Turbin',
            subtitle: 'Jembatan Gantung · Air Terjun · Danau · 4 Turbin Angin',
            nextKey: 'gegana',
        },
        {
            key: 'gegana',
            number: 5,
            title: 'Level 5 · Mako Gegana Kelapa Dua',
            subtitle: 'Lapangan Satbantek · Satya Haprabu · Oktagonal · Lap. Tembak',
            nextKey: null,
        },
        {
            key: 'combat',
            number: 6,
            title: 'Mode Tempur · Zona Operasi FPV',
            subtitle: 'Tank MBT · Truk Radar EW · SAM · Konvoi · Bunker',
            nextKey: null,
            isCombat: true,
        },
    ];

    function getLevelMeta(key) {
        return LEVELS.find((l) => l.key === key) || LEVELS[0];
    }

    const QUALITY_PRESETS = {
        low: {
            maxDpr: 0.9,
            shadows: false,
            shadowMapSize: 512,
            shadowFrustum: 64,
            shadowRadius: 1.2,
            fogScale: 1.15,
            cloudCount: 6,
            particleCount: 0,
            anisotropy: 2,
            exposureBoost: 0,
        },
        hd: {
            maxDpr: 1.0,
            shadows: true,
            shadowMapSize: 1024,
            shadowFrustum: 64,
            shadowRadius: 2.0,
            fogScale: 1.0,
            cloudCount: 10,
            particleCount: 42,
            anisotropy: 4,
            exposureBoost: 0.02,
        },
        ultra: {
            maxDpr: 1.25,
            shadows: true,
            shadowMapSize: 1536,
            shadowFrustum: 74,
            shadowRadius: 3.0,
            fogScale: 0.85,
            cloudCount: 14,
            particleCount: 120,
            anisotropy: 8,
            exposureBoost: 0.04,
        },
    };

    const ATMOSPHERE_THEMES = {
        day: {
            topColor: 0x3f78b8,
            horizonColor: 0xd9e6f0,
            bottomColor: 0x6f7c82,
            fogColor: 0xc5d5e2,
            fogDensity: 0.00105,
            sunDir: [0.58, 0.68, 0.44],
            sunColor: 0xfff5e2,
            sunGlow: 0xffe4bc,
            sunIntensity: 2.75,
            hemiSky: 0xdce9f5,
            hemiGround: 0x4b4c42,
            hemiIntensity: 1.05,
            exposure: 1.04,
            starStrength: 0.0,
            cloudColor: 0xf4f7fa,
            cloudOpacity: 0.72,
            windowEmissive: 0.06,
            lampGlow: 0.08,
            beamOpacity: 0.08,
            mountainColor: 0x677985,
            osdBackdrop: true,
        },
        sunset: {
            topColor: 0x1c2d61,
            horizonColor: 0xf58e52,
            bottomColor: 0x38242e,
            fogColor: 0xd1825e,
            fogDensity: 0.00118,
            sunDir: [-0.68, 0.24, -0.69],
            sunColor: 0xffb36b,
            sunGlow: 0xff703d,
            sunIntensity: 2.3,
            hemiSky: 0xffba90,
            hemiGround: 0x2b2028,
            hemiIntensity: 0.86,
            exposure: 1.06,
            starStrength: 0.2,
            cloudColor: 0xffcca3,
            cloudOpacity: 0.7,
            windowEmissive: 0.58,
            lampGlow: 0.7,
            beamOpacity: 0.22,
            mountainColor: 0x4b394d,
            osdBackdrop: true,
        },
        night: {
            topColor: 0x040914,
            horizonColor: 0x10233b,
            bottomColor: 0x050a12,
            fogColor: 0x0a1728,
            fogDensity: 0.00145,
            sunDir: [0.35, 0.58, -0.73],
            sunColor: 0xa3caff,
            sunGlow: 0x6592cc,
            sunIntensity: 1.0,
            hemiSky: 0x305282,
            hemiGround: 0x0d151d,
            hemiIntensity: 0.72,
            exposure: 1.14,
            starStrength: 0.95,
            cloudColor: 0x1e3048,
            cloudOpacity: 0.36,
            windowEmissive: 1.15,
            lampGlow: 1.0,
            beamOpacity: 0.34,
            mountainColor: 0x0c1726,
            osdBackdrop: false,
        },
    };

    function clamp(v, min, max) {
        return Math.max(min, Math.min(max, v));
    }

    function dampFactor(rate, dt) {
        return 1 - Math.exp(-rate * dt);
    }

    function lerp(a, b, t) {
        return a + (b - a) * t;
    }

    function applyDeadzoneAndExpo(val, deadzone, expo) {
        if (Math.abs(val) < deadzone) return 0;
        const sign = Math.sign(val);
        const norm = (Math.abs(val) - deadzone) / Math.max(0.01, 1 - deadzone);
        const shaped = (1 - expo) * norm + expo * norm * norm * norm;
        return sign * clamp(shaped, 0, 1);
    }

    function loadCalibration() {
        try {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            if (!raw) return { ...DEFAULT_CALIBRATION };
            return { ...DEFAULT_CALIBRATION, ...JSON.parse(raw) };
        } catch (_) {
            return { ...DEFAULT_CALIBRATION };
        }
    }

    function saveCalibration(cal) {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(cal));
        } catch (_) {}
    }

    function loadGfxPrefs() {
        try {
            const raw = window.localStorage.getItem(GFX_STORAGE_KEY);
            if (!raw) return { quality: 'hd', timeOfDay: 'day', colorGrade: 'cinematic', motionBlur: true };
            const parsed = JSON.parse(raw);
            const validGrades = ['cinematic', 'tactical', 'natural', 'dramatic'];
            return {
                quality: QUALITY_PRESETS[parsed.quality] ? parsed.quality : 'hd',
                timeOfDay: ATMOSPHERE_THEMES[parsed.timeOfDay] ? parsed.timeOfDay : 'day',
                colorGrade: validGrades.includes(parsed.colorGrade) ? parsed.colorGrade : 'cinematic',
                motionBlur: parsed.motionBlur !== false,
            };
        } catch (_) {
            return { quality: 'hd', timeOfDay: 'day', colorGrade: 'cinematic', motionBlur: true };
        }
    }

    function saveGfxPrefs(prefs) {
        try {
            window.localStorage.setItem(GFX_STORAGE_KEY, JSON.stringify(prefs));
        } catch (_) {}
    }

    function playChime(freqs, vol) {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            freqs.forEach((f, idx) => {
                const osc = ctx.createOscillator();
                const g = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(f, now + idx * 0.085);
                g.gain.setValueAtTime(0.001, now + idx * 0.085);
                g.gain.exponentialRampToValueAtTime(vol || 0.08, now + idx * 0.085 + 0.015);
                g.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.085 + 0.14);
                osc.connect(g);
                g.connect(ctx.destination);
                osc.start(now + idx * 0.085);
                osc.stop(now + idx * 0.085 + 0.15);
            });
            setTimeout(() => ctx.close().catch(() => {}), 650);
        } catch (_) {}
    }

    function playExplosionAudio(enabled, big) {
        if (!enabled) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            const dur = big ? 1.15 : 0.78;

            // Filtered noise blast
            const sampleRate = ctx.sampleRate;
            const buf = ctx.createBuffer(1, Math.floor(sampleRate * dur), sampleRate);
            const data = buf.getChannelData(0);
            for (let i = 0; i < data.length; i++) {
                data[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / data.length, 1.5);
            }
            const noise = ctx.createBufferSource();
            noise.buffer = buf;
            const filter = ctx.createBiquadFilter();
            filter.type = 'lowpass';
            filter.frequency.setValueAtTime(big ? 780 : 620, now);
            filter.frequency.exponentialRampToValueAtTime(65, now + dur);
            const nGain = ctx.createGain();
            nGain.gain.setValueAtTime(big ? 0.32 : 0.24, now);
            nGain.gain.exponentialRampToValueAtTime(0.001, now + dur);
            noise.connect(filter);
            filter.connect(nGain);
            nGain.connect(ctx.destination);
            noise.start(now);

            // Deep sub-bass punch
            const osc = ctx.createOscillator();
            const oGain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(big ? 115 : 95, now);
            osc.frequency.exponentialRampToValueAtTime(24, now + 0.45);
            oGain.gain.setValueAtTime(big ? 0.34 : 0.24, now);
            oGain.gain.exponentialRampToValueAtTime(0.001, now + 0.48);
            osc.connect(oGain);
            oGain.connect(ctx.destination);
            osc.start(now);
            osc.stop(now + 0.5);

            setTimeout(() => ctx.close().catch(() => {}), 1400);
        } catch (_) {}
    }

    function mulberry32(seed) {
        let a = seed >>> 0;
        return function () {
            a |= 0;
            a = (a + 0x6d2b79f5) | 0;
            let t = Math.imul(a ^ (a >>> 15), 1 | a);
            t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
            return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
        };
    }

    // Real-HD Procedural CanvasTexture Factory (zero external asset failures, full anisotropy + mipmaps)
    class ProceduralTextures {
        constructor(THREE, maxAnisotropy) {
            this.THREE = THREE;
            this.anisotropy = Math.max(1, maxAnisotropy || 4);
            this.cache = new Map();
        }

        setAnisotropy(val) {
            this.anisotropy = Math.max(1, val || 4);
            this.cache.forEach((tex) => {
                if (tex && tex.isTexture) {
                    tex.anisotropy = this.anisotropy;
                    tex.needsUpdate = true;
                } else if (tex && tex.map) {
                    tex.map.anisotropy = this.anisotropy;
                    tex.map.needsUpdate = true;
                    if (tex.emissiveMap) {
                        tex.emissiveMap.anisotropy = this.anisotropy;
                        tex.emissiveMap.needsUpdate = true;
                    }
                }
            });
        }

        _makeCanvasTex(key, sizeW, sizeH, drawFn, opts) {
            if (this.cache.has(key)) return this.cache.get(key);
            const canvas = document.createElement('canvas');
            canvas.width = sizeW;
            canvas.height = sizeH;
            const ctx = canvas.getContext('2d');
            drawFn(ctx, sizeW, sizeH);

            const tex = new this.THREE.CanvasTexture(canvas);
            if (!opts || opts.srgb !== false) {
                tex.colorSpace = this.THREE.SRGBColorSpace;
            }
            if (opts && opts.repeat) {
                tex.wrapS = this.THREE.RepeatWrapping;
                tex.wrapT = this.THREE.RepeatWrapping;
                tex.repeat.set(opts.repeat[0], opts.repeat[1]);
            }
            tex.anisotropy = this.anisotropy;
            tex.needsUpdate = true;
            this.cache.set(key, tex);
            return tex;
        }

        grass(variant) {
            const key = 'grass_' + (variant || 'training');
            return this._makeCanvasTex(
                key,
                512,
                512,
                (ctx, w, h) => {
                    const seed = variant === 'city' ? 411 : variant === 'mountain' ? 829 : 109;
                    const rand = mulberry32(seed);
                    ctx.fillStyle =
                        variant === 'city' ? '#365438' : variant === 'mountain' ? '#395f36' : '#3d693a';
                    ctx.fillRect(0, 0, w, h);

                    if (variant === 'training') {
                        for (let i = 0; i < 8; i++) {
                            ctx.fillStyle = i % 2 === 0 ? 'rgba(255,255,255,0.035)' : 'rgba(0,0,0,0.035)';
                            ctx.fillRect(i * (w / 8), 0, w / 8, h);
                        }
                    }

                    for (let i = 0; i < 180; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const r = 16 + rand() * 48;
                        const g = ctx.createRadialGradient(x, y, 1, x, y, r);
                        const bright = rand() > 0.48;
                        g.addColorStop(0, bright ? 'rgba(115,172,82,0.18)' : 'rgba(24,45,22,0.2)');
                        g.addColorStop(1, 'rgba(0,0,0,0)');
                        ctx.fillStyle = g;
                        ctx.beginPath();
                        ctx.arc(x, y, r, 0, Math.PI * 2);
                        ctx.fill();
                    }

                    for (let i = 0; i < 5200; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const s = rand();
                        ctx.fillStyle =
                            s > 0.65
                                ? 'rgba(146,198,104,0.24)'
                                : s > 0.32
                                ? 'rgba(38,68,35,0.28)'
                                : 'rgba(186,174,116,0.14)';
                        ctx.fillRect(x, y, 2, 3);
                    }
                },
                { repeat: [46, 46] }
            );
        }

        sand(rep) {
            const r = rep || 24;
            return this._makeCanvasTex(
                'sand_' + r,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(607);
                    ctx.fillStyle = '#d9c08f';
                    ctx.fillRect(0, 0, w, h);

                    // Subtle wind-swept sand ripples
                    for (let y = 0; y < h; y += 16) {
                        const g = ctx.createLinearGradient(0, y, 0, y + 16);
                        g.addColorStop(0, 'rgba(255,244,218,0.16)');
                        g.addColorStop(0.5, 'rgba(176,144,96,0.14)');
                        g.addColorStop(1, 'rgba(255,244,218,0.0)');
                        ctx.fillStyle = g;
                        ctx.fillRect(0, y, w, 16);
                    }

                    // Natural sand grains & shells
                    for (let i = 0; i < 6000; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const v = rand();
                        ctx.fillStyle =
                            v > 0.65
                                ? 'rgba(255,248,225,0.34)'
                                : v > 0.3
                                ? 'rgba(164,132,86,0.28)'
                                : 'rgba(128,102,68,0.22)';
                        ctx.fillRect(x, y, 2, 2);
                    }
                },
                { repeat: [r, r] }
            );
        }

        water(variant, repeatX, repeatY) {
            const rx = repeatX || 26;
            const ry = repeatY || 26;
            const key = `water_${variant}_${rx}_${ry}`;
            return this._makeCanvasTex(
                key,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(variant === 'ocean' ? 918 : variant === 'lake' ? 404 : 212);
                    const base =
                        variant === 'ocean'
                            ? '#0d5b86'
                            : variant === 'lake'
                            ? '#146f8a'
                            : '#17627a';
                    ctx.fillStyle = base;
                    ctx.fillRect(0, 0, w, h);

                    // Layered sunlit ripple bands (seamless horizontal & vertical wraps)
                    for (let i = 0; i < 160; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const rw = 26 + rand() * 84;
                        const rh = 4 + rand() * 11;
                        const bright = rand() > 0.42;
                        ctx.fillStyle = bright ? 'rgba(145,224,252,0.16)' : 'rgba(6,38,62,0.22)';
                        ctx.beginPath();
                        ctx.ellipse(x, y, rw, rh, 0, 0, Math.PI * 2);
                        ctx.fill();
                    }

                    // Crisp water highlight glints
                    for (let i = 0; i < 360; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        ctx.fillStyle = 'rgba(224,248,255,0.28)';
                        ctx.fillRect(x, y, 8 + rand() * 18, 2);
                    }
                },
                { repeat: [rx, ry] }
            );
        }

        rockCliff() {
            return this._makeCanvasTex(
                'rock_cliff',
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(3177);
                    ctx.fillStyle = '#5a6168';
                    ctx.fillRect(0, 0, w, h);

                    // Stratified granite/rock layers
                    for (let y = 0; y < h; y += 12) {
                        const shade = 72 + Math.floor(rand() * 44);
                        ctx.fillStyle = `rgba(${shade},${shade + 4},${shade + 8},0.35)`;
                        ctx.fillRect(0, y, w, 6 + rand() * 10);
                    }

                    // Crags, crevices & alpine moss hints
                    for (let i = 0; i < 420; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const rw = 8 + rand() * 34;
                        const rh = 6 + rand() * 24;
                        const roll = rand();
                        ctx.fillStyle =
                            roll > 0.78
                                ? 'rgba(65,98,54,0.26)'
                                : roll > 0.35
                                ? 'rgba(35,40,46,0.34)'
                                : 'rgba(148,154,162,0.24)';
                        ctx.fillRect(x, y, rw, rh);
                    }
                },
                { repeat: [4, 3] }
            );
        }

        woodDeck(repX, repY) {
            const rx = repX || 2;
            const ry = repY || 12;
            return this._makeCanvasTex(
                `wood_${rx}_${ry}`,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(771);
                    ctx.fillStyle = '#7d5a3b';
                    ctx.fillRect(0, 0, w, h);

                    const planks = 10;
                    const ph = h / planks;
                    for (let i = 0; i < planks; i++) {
                        const tone = Math.floor((rand() - 0.5) * 26);
                        ctx.fillStyle = `rgb(${124 + tone},${88 + Math.floor(tone * 0.7)},${58 + Math.floor(tone * 0.5)})`;
                        ctx.fillRect(0, i * ph + 2, w, ph - 4);
                        ctx.fillStyle = 'rgba(28,18,10,0.65)';
                        ctx.fillRect(0, i * ph, w, 3);
                    }
                    // Wood grain lines
                    for (let i = 0; i < 900; i++) {
                        ctx.fillStyle = rand() > 0.5 ? 'rgba(215,180,136,0.12)' : 'rgba(42,26,14,0.16)';
                        ctx.fillRect(rand() * w, rand() * h, 30 + rand() * 70, 2);
                    }
                },
                { repeat: [rx, ry] }
            );
        }

        container(colorHex) {
            const key = 'cont_' + colorHex.toString(16);
            return this._makeCanvasTex(key, 256, 256, (ctx, w, h) => {
                const hex = '#' + colorHex.toString(16).padStart(6, '0');
                ctx.fillStyle = hex;
                ctx.fillRect(0, 0, w, h);

                // Corrugated steel vertical ribs
                for (let x = 0; x < w; x += 12) {
                    ctx.fillStyle = 'rgba(255,255,255,0.15)';
                    ctx.fillRect(x, 8, 4, h - 16);
                    ctx.fillStyle = 'rgba(0,0,0,0.22)';
                    ctx.fillRect(x + 6, 8, 4, h - 16);
                }
                // Top & bottom structural frame beams
                ctx.fillStyle = 'rgba(0,0,0,0.32)';
                ctx.fillRect(0, 0, w, 12);
                ctx.fillRect(0, h - 12, w, 12);
                ctx.fillStyle = 'rgba(255,255,255,0.75)';
                ctx.font = 'bold 18px monospace';
                ctx.fillText('MBSU 4820', 18, 42);
            });
        }

        lighthouseStripe() {
            return this._makeCanvasTex('lighthouse_stripe', 256, 512, (ctx, w, h) => {
                const bands = 6;
                const bh = h / bands;
                for (let i = 0; i < bands; i++) {
                    ctx.fillStyle = i % 2 === 0 ? '#dc2626' : '#f8fafc';
                    ctx.fillRect(0, i * bh, w, bh);
                }
                // Small dark maritime tower windows
                ctx.fillStyle = '#0f172a';
                for (let i = 1; i < bands; i++) {
                    ctx.fillRect(w * 0.45, i * bh + 18, 18, 28);
                    ctx.strokeStyle = '#94a3b8';
                    ctx.lineWidth = 3;
                    ctx.strokeRect(w * 0.45, i * bh + 18, 18, 28);
                }
            });
        }

        billboard(variant) {
            const key = 'billboard_' + variant;
            return this._makeCanvasTex(key, 512, 256, (ctx, w, h) => {
                const g = ctx.createLinearGradient(0, 0, w, h);
                if (variant === 0) {
                    g.addColorStop(0, '#072a46');
                    g.addColorStop(1, '#0d5e7a');
                } else {
                    g.addColorStop(0, '#1e1b4b');
                    g.addColorStop(1, '#0f766e');
                }
                ctx.fillStyle = g;
                ctx.fillRect(0, 0, w, h);

                ctx.strokeStyle = variant === 0 ? '#38bdf8' : '#34d399';
                ctx.lineWidth = 8;
                ctx.strokeRect(10, 10, w - 20, h - 20);

                ctx.fillStyle = '#ffffff';
                ctx.font = 'bold 42px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(variant === 0 ? 'MONITORBOS 3D' : 'SMART CITY OPS', w / 2, 108);

                ctx.fillStyle = variant === 0 ? '#fde047' : '#67e8f9';
                ctx.font = 'bold 26px monospace';
                ctx.fillText(variant === 0 ? 'AERIAL PATROL COMMAND' : 'LIVE DRONE & CCTV 24/7', w / 2, 168);
            });
        }

        asphalt(repeatY) {
            const key = 'asphalt_' + repeatY;
            return this._makeCanvasTex(
                key,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(733);
                    ctx.fillStyle = '#2b3139';
                    ctx.fillRect(0, 0, w, h);

                    for (let i = 0; i < 6500; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const v = 35 + Math.floor(rand() * 38);
                        ctx.fillStyle = `rgba(${v},${v + 3},${v + 7},0.35)`;
                        ctx.fillRect(x, y, 2, 2);
                    }

                    ctx.fillStyle = 'rgba(16,20,25,0.24)';
                    ctx.fillRect(w * 0.21, 0, w * 0.14, h);
                    ctx.fillRect(w * 0.65, 0, w * 0.14, h);

                    ctx.fillStyle = 'rgba(235,242,248,0.88)';
                    ctx.fillRect(w * 0.055, 0, 8, h);
                    ctx.fillRect(w * 0.945 - 8, 0, 8, h);

                    ctx.fillStyle = '#f5b038';
                    ctx.fillRect(w * 0.5 - 8, 0, 5, h);
                    ctx.fillRect(w * 0.5 + 3, 0, 5, h);

                    ctx.fillStyle = 'rgba(241,245,249,0.78)';
                    for (let y = 20; y < h; y += 96) {
                        ctx.fillRect(w * 0.275 - 3, y, 6, 46);
                        ctx.fillRect(w * 0.725 - 3, y, 6, 46);
                    }
                },
                { repeat: [1, repeatY || 18] }
            );
        }

        helipad(label) {
            const lbl = label || 'PAD 01';
            const key = 'helipad_' + lbl;
            return this._makeCanvasTex(key, 512, 512, (ctx, w, h) => {
                const rand = mulberry32(902);
                const cx = w / 2;
                const cy = h / 2;

                ctx.fillStyle = '#3c4550';
                ctx.fillRect(0, 0, w, h);

                for (let i = 0; i < 4500; i++) {
                    const x = rand() * w;
                    const y = rand() * h;
                    const v = 50 + Math.floor(rand() * 44);
                    ctx.fillStyle = `rgba(${v},${v + 4},${v + 8},0.28)`;
                    ctx.fillRect(x, y, 2, 2);
                }

                ctx.strokeStyle = 'rgba(18,22,28,0.45)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(cx, 0);
                ctx.lineTo(cx, h);
                ctx.moveTo(0, cy);
                ctx.lineTo(w, cy);
                ctx.stroke();

                ctx.fillStyle = '#252d37';
                ctx.beginPath();
                ctx.arc(cx, cy, 224, 0, Math.PI * 2);
                ctx.fill();

                ctx.strokeStyle = '#f59e0b';
                ctx.lineWidth = 20;
                ctx.beginPath();
                ctx.arc(cx, cy, 200, 0, Math.PI * 2);
                ctx.stroke();

                ctx.save();
                ctx.strokeStyle = 'rgba(255,255,255,0.68)';
                ctx.lineWidth = 5;
                ctx.setLineDash([16, 14]);
                ctx.beginPath();
                ctx.arc(cx, cy, 162, 0, Math.PI * 2);
                ctx.stroke();
                ctx.restore();

                ctx.fillStyle = '#f8fafc';
                ctx.fillRect(cx - 86, cy - 102, 34, 204);
                ctx.fillRect(cx + 52, cy - 102, 34, 204);
                ctx.fillRect(cx - 60, cy - 18, 120, 36);

                ctx.fillStyle = 'rgba(245,158,11,0.95)';
                ctx.font = 'bold 24px monospace';
                ctx.textAlign = 'center';
                ctx.fillText(lbl, cx, cy + 148);
                ctx.fillText('MONITORBOS', cx, cy - 130);
            });
        }

        buildingFacade(variant) {
            const key = 'facade_v' + variant;
            if (this.cache.has(key)) return this.cache.get(key);

            const colorCanvas = document.createElement('canvas');
            const emissiveCanvas = document.createElement('canvas');
            colorCanvas.width = emissiveCanvas.width = 512;
            colorCanvas.height = emissiveCanvas.height = 512;
            const cctx = colorCanvas.getContext('2d');
            const ectx = emissiveCanvas.getContext('2d');

            const rand = mulberry32(1200 + variant * 97);
            const palettes = [
                { frame: '#2a3442', glass: '#5685ab', glassAlt: '#3f6787' },
                { frame: '#3d4756', glass: '#6e94b0', glassAlt: '#4e6f87' },
                { frame: '#2b313c', glass: '#467a99', glassAlt: '#305973' },
            ];
            const pal = palettes[variant % palettes.length];

            cctx.fillStyle = pal.frame;
            cctx.fillRect(0, 0, 512, 512);
            ectx.fillStyle = '#000000';
            ectx.fillRect(0, 0, 512, 512);

            const cols = variant === 1 ? 8 : 6;
            const rows = 12;
            const padX = 7;
            const padY = 6;
            const cellW = 512 / cols;
            const cellH = 512 / rows;

            for (let r = 0; r < rows; r++) {
                const floorLitBias = rand();
                for (let c = 0; c < cols; c++) {
                    const x = c * cellW + padX;
                    const y = r * cellH + padY;
                    const ww = cellW - padX * 2;
                    const wh = cellH - padY * 2;

                    const grad = cctx.createLinearGradient(x, y, x + ww, y + wh);
                    grad.addColorStop(0, rand() > 0.35 ? pal.glass : pal.glassAlt);
                    grad.addColorStop(0.55, '#2b435c');
                    grad.addColorStop(1, '#1d2f42');
                    cctx.fillStyle = grad;
                    cctx.fillRect(x, y, ww, wh);

                    cctx.fillStyle = 'rgba(220,242,255,0.18)';
                    cctx.fillRect(x + 2, y + 2, ww - 4, Math.max(3, wh * 0.24));

                    const isLit = rand() < (floorLitBias > 0.45 ? 0.6 : 0.25);
                    if (isLit) {
                        const warm = rand();
                        ectx.fillStyle =
                            warm > 0.35
                                ? `rgba(255, 224, 158, ${(0.58 + rand() * 0.42).toFixed(2)})`
                                : `rgba(166, 226, 255, ${(0.48 + rand() * 0.44).toFixed(2)})`;
                        ectx.fillRect(x + 2, y + 2, ww - 4, wh - 4);
                    }
                }
                cctx.fillStyle = 'rgba(15,20,28,0.48)';
                cctx.fillRect(0, r * cellH, 512, 4);
            }

            const map = new this.THREE.CanvasTexture(colorCanvas);
            map.colorSpace = this.THREE.SRGBColorSpace;
            map.wrapS = map.wrapT = this.THREE.RepeatWrapping;
            map.anisotropy = this.anisotropy;

            const emissiveMap = new this.THREE.CanvasTexture(emissiveCanvas);
            emissiveMap.colorSpace = this.THREE.SRGBColorSpace;
            emissiveMap.wrapS = emissiveMap.wrapT = this.THREE.RepeatWrapping;
            emissiveMap.anisotropy = this.anisotropy;

            const bundle = { map, emissiveMap };
            this.cache.set(key, bundle);
            return bundle;
        }

        weatheredApartment(variant) {
            const v = variant || 0;
            const key = 'weathered_apt_' + v;
            return this._makeCanvasTex(
                key,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(4400 + v * 173);
                    const bases = ['#8d8a81', '#7d7f7c', '#989082', '#747571'];
                    ctx.fillStyle = bases[v % bases.length];
                    ctx.fillRect(0, 0, w, h);

                    // Precast concrete slab grid seams
                    const cols = 4;
                    const rows = 5;
                    const cw = w / cols;
                    const ch = h / rows;

                    // Subtle mottled concrete weathering
                    for (let i = 0; i < 160; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const r = 18 + rand() * 54;
                        const g = ctx.createRadialGradient(x, y, 2, x, y, r);
                        g.addColorStop(0, rand() > 0.5 ? 'rgba(42,40,36,0.16)' : 'rgba(220,216,204,0.12)');
                        g.addColorStop(1, 'rgba(0,0,0,0)');
                        ctx.fillStyle = g;
                        ctx.beginPath();
                        ctx.arc(x, y, r, 0, Math.PI * 2);
                        ctx.fill();
                    }

                    // Panel joint lines
                    ctx.strokeStyle = 'rgba(38,36,33,0.45)';
                    ctx.lineWidth = 2;
                    for (let r = 0; r <= rows; r++) {
                        ctx.beginPath();
                        ctx.moveTo(0, r * ch);
                        ctx.lineTo(w, r * ch);
                        ctx.stroke();
                    }
                    for (let c = 0; c <= cols; c++) {
                        ctx.beginPath();
                        ctx.moveTo(c * cw, 0);
                        ctx.lineTo(c * cw, h);
                        ctx.stroke();
                    }

                    // Recessed weathered apartment windows, dark blown-out rooms & rain/soot streaks
                    for (let r = 0; r < rows; r++) {
                        for (let c = 0; c < cols; c++) {
                            const wx = c * cw + 18;
                            const wy = r * ch + 18;
                            const ww = cw - 36;
                            const wh = ch - 34;

                            // Concrete sill shadow & grime streak underneath
                            const streak = ctx.createLinearGradient(0, wy + wh, 0, wy + wh + 28);
                            streak.addColorStop(0, 'rgba(30,28,25,0.42)');
                            streak.addColorStop(1, 'rgba(30,28,25,0)');
                            ctx.fillStyle = streak;
                            ctx.fillRect(wx - 2, wy + wh, ww + 4, 28);

                            // Outer recessed concrete frame
                            ctx.fillStyle = '#53514b';
                            ctx.fillRect(wx - 4, wy - 4, ww + 8, wh + 8);

                            // Dark interior cavity / shattered glass
                            const blownOut = rand() < 0.42;
                            if (blownOut) {
                                ctx.fillStyle = '#0d0f11';
                                ctx.fillRect(wx, wy, ww, wh);
                                // Blast soot above blown-out window
                                const soot = ctx.createRadialGradient(
                                    wx + ww / 2,
                                    wy,
                                    4,
                                    wx + ww / 2,
                                    wy - 6,
                                    ww * 0.75
                                );
                                soot.addColorStop(0, 'rgba(18,16,14,0.62)');
                                soot.addColorStop(1, 'rgba(18,16,14,0)');
                                ctx.fillStyle = soot;
                                ctx.fillRect(wx - 16, wy - 24, ww + 32, 30);
                            } else {
                                const wg = ctx.createLinearGradient(wx, wy, wx + ww, wy + wh);
                                wg.addColorStop(0, '#2a3740');
                                wg.addColorStop(0.5, '#1a2329');
                                wg.addColorStop(1, '#101518');
                                ctx.fillStyle = wg;
                                ctx.fillRect(wx, wy, ww, wh);
                                // Mullions (weathered white/grey frame bars)
                                ctx.fillStyle = '#9e9b90';
                                ctx.fillRect(wx + ww * 0.48, wy, 3, wh);
                                ctx.fillRect(wx, wy + wh * 0.34, ww, 3);
                            }

                            // Concrete window sill ledge
                            ctx.fillStyle = '#b1ada2';
                            ctx.fillRect(wx - 5, wy + wh + 1, ww + 10, 5);
                        }
                    }

                    // Fine grit & concrete grain
                    for (let i = 0; i < 3200; i++) {
                        ctx.fillStyle = rand() > 0.5 ? 'rgba(255,250,240,0.08)' : 'rgba(24,22,19,0.12)';
                        ctx.fillRect(rand() * w, rand() * h, 2, 2);
                    }
                },
                { repeat: [1, 1] }
            );
        }

        dirtField() {
            return this._makeCanvasTex(
                'dirt_warzone',
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(9911);
                    ctx.fillStyle = '#635b49';
                    ctx.fillRect(0, 0, w, h);

                    for (let i = 0; i < 220; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const r = 14 + rand() * 54;
                        const g = ctx.createRadialGradient(x, y, 2, x, y, r);
                        const roll = rand();
                        g.addColorStop(
                            0,
                            roll > 0.62
                                ? 'rgba(82,90,56,0.26)'
                                : roll > 0.3
                                ? 'rgba(132,118,90,0.22)'
                                : 'rgba(54,48,38,0.28)'
                        );
                        g.addColorStop(1, 'rgba(0,0,0,0)');
                        ctx.fillStyle = g;
                        ctx.beginPath();
                        ctx.arc(x, y, r, 0, Math.PI * 2);
                        ctx.fill();
                    }

                    for (let i = 0; i < 5800; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const v = rand();
                        ctx.fillStyle =
                            v > 0.68
                                ? 'rgba(154,142,116,0.25)'
                                : v > 0.34
                                ? 'rgba(66,60,48,0.28)'
                                : 'rgba(92,102,64,0.22)';
                        ctx.fillRect(x, y, 2, 2);
                    }
                },
                { repeat: [44, 44] }
            );
        }

        dirtRoad(repY) {
            const ry = repY || 22;
            return this._makeCanvasTex(
                'dirt_road_' + ry,
                256,
                256,
                (ctx, w, h) => {
                    const rand = mulberry32(8123);
                    ctx.fillStyle = '#6b5e49';
                    ctx.fillRect(0, 0, w, h);
                    // Armored tread tracks
                    ctx.fillStyle = 'rgba(42,35,26,0.34)';
                    ctx.fillRect(w * 0.18, 0, w * 0.16, h);
                    ctx.fillRect(w * 0.66, 0, w * 0.16, h);
                    for (let i = 0; i < 1600; i++) {
                        ctx.fillStyle = rand() > 0.5 ? 'rgba(155,138,108,0.24)' : 'rgba(48,40,30,0.26)';
                        ctx.fillRect(rand() * w, rand() * h, 2, 3);
                    }
                },
                { repeat: [1, ry] }
            );
        }

        rotorBlur() {
            return this._makeCanvasTex('rotor_blur', 256, 256, (ctx, w, h) => {
                const cx = w / 2;
                const cy = h / 2;
                ctx.clearRect(0, 0, w, h);

                const rg = ctx.createRadialGradient(cx, cy, 12, cx, cy, 122);
                rg.addColorStop(0, 'rgba(200,214,230,0.0)');
                rg.addColorStop(0.28, 'rgba(210,224,240,0.16)');
                rg.addColorStop(0.84, 'rgba(226,238,250,0.22)');
                rg.addColorStop(0.93, 'rgba(245,158,11,0.52)');
                rg.addColorStop(1, 'rgba(245,158,11,0.0)');
                ctx.fillStyle = rg;
                ctx.beginPath();
                ctx.arc(cx, cy, 122, 0, Math.PI * 2);
                ctx.fill();

                for (let b = 0; b < 2; b++) {
                    ctx.save();
                    ctx.translate(cx, cy);
                    ctx.rotate(b * Math.PI);
                    const bg = ctx.createLinearGradient(0, -18, 0, 18);
                    bg.addColorStop(0, 'rgba(255,255,255,0)');
                    bg.addColorStop(0.5, 'rgba(230,240,250,0.34)');
                    bg.addColorStop(1, 'rgba(255,255,255,0)');
                    ctx.fillStyle = bg;
                    ctx.beginPath();
                    ctx.moveTo(12, 0);
                    ctx.arc(0, 0, 118, -0.26, 0.26);
                    ctx.closePath();
                    ctx.fill();
                    ctx.restore();
                }
            });
        }

        softGlow() {
            return this._makeCanvasTex('soft_glow', 128, 128, (ctx, w, h) => {
                const cx = w / 2;
                const cy = h / 2;
                const g = ctx.createRadialGradient(cx, cy, 2, cx, cy, 62);
                g.addColorStop(0, 'rgba(255,255,255,1)');
                g.addColorStop(0.25, 'rgba(255,255,255,0.62)');
                g.addColorStop(0.6, 'rgba(255,255,255,0.16)');
                g.addColorStop(1, 'rgba(255,255,255,0)');
                ctx.fillStyle = g;
                ctx.fillRect(0, 0, w, h);
            });
        }

        groundShadow() {
            return this._makeCanvasTex('ground_shadow', 128, 128, (ctx, w, h) => {
                const cx = w / 2;
                const cy = h / 2;
                const g = ctx.createRadialGradient(cx, cy, 4, cx, cy, 60);
                g.addColorStop(0, 'rgba(0,0,0,0.62)');
                g.addColorStop(0.5, 'rgba(0,0,0,0.28)');
                g.addColorStop(1, 'rgba(0,0,0,0)');
                ctx.fillStyle = g;
                ctx.fillRect(0, 0, w, h);
            });
        }

        cloudPuff() {
            return this._makeCanvasTex('cloud_puff', 256, 128, (ctx, w, h) => {
                ctx.clearRect(0, 0, w, h);
                const puffs = [
                    [82, 72, 48],
                    [126, 56, 56],
                    [170, 72, 46],
                    [110, 80, 42],
                    [152, 78, 40],
                ];
                puffs.forEach(([x, y, r]) => {
                    const g = ctx.createRadialGradient(x, y - 6, 4, x, y, r);
                    g.addColorStop(0, 'rgba(255,255,255,0.90)');
                    g.addColorStop(0.55, 'rgba(242,248,255,0.46)');
                    g.addColorStop(1, 'rgba(240,248,255,0)');
                    ctx.fillStyle = g;
                    ctx.beginPath();
                    ctx.arc(x, y, r, 0, Math.PI * 2);
                    ctx.fill();
                });
            });
        }

        gateSign(num) {
            const key = 'gate_sign_' + num;
            return this._makeCanvasTex(key, 256, 96, (ctx, w, h) => {
                ctx.fillStyle = '#0b1522';
                ctx.fillRect(0, 0, w, h);
                ctx.strokeStyle = '#38bdf8';
                ctx.lineWidth = 6;
                ctx.strokeRect(4, 4, w - 8, h - 8);
                ctx.fillStyle = '#f8fafc';
                ctx.font = 'bold 42px monospace';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('GATE ' + String(num).padStart(2, '0'), w / 2, h / 2 + 2);
            });
        }

        dispose() {
            this.cache.forEach((v) => {
                if (v && v.isTexture) {
                    v.dispose();
                } else if (v && v.map) {
                    v.map.dispose();
                    if (v.emissiveMap) v.emissiveMap.dispose();
                }
            });
            this.cache.clear();
        }
    }

    // Realistic 4-Motor Brushless Quadrotor + Aerodynamic Propwash + ESC Chime Audio Engine
    class RotorAudio {
        constructor() {
            this.ctx = null;
            this.motors = [];
            this.masterGain = null;
            this.motorFilter = null;
            this.whineFilter = null;
            this.whineGain = null;
            this.airFilter = null;
            this.airGain = null;
            this.propwashFilter = null;
            this.propwashGain = null;
            this.groundEffectFilter = null;
            this.groundEffectGain = null;
            this.ambientFilter = null;
            this.ambientGain = null;
            this.enabled = false;
            this._smoothRpm = 0.08;
            this._nextBirdTime = 0;
        }

        playTouchdownThump() {
            if (!this.enabled || !this.ctx) return;
            try {
                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const g = this.ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(110, now);
                osc.frequency.exponentialRampToValueAtTime(36, now + 0.14);
                g.gain.setValueAtTime(0.18, now);
                g.gain.exponentialRampToValueAtTime(0.0001, now + 0.16);
                osc.connect(g);
                g.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.18);
            } catch (_) {}
        }

        playStepCompleteChime() {
            if (!this.enabled) {
                playChime([659, 880, 1175], 0.08);
                return;
            }
            this.init();
            if (!this.ctx) return;
            try {
                const now = this.ctx.currentTime;
                [659.25, 880.0, 1174.66].forEach((f, idx) => {
                    const osc = this.ctx.createOscillator();
                    const g = this.ctx.createGain();
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(f, now + idx * 0.085);
                    g.gain.setValueAtTime(0.0001, now + idx * 0.085);
                    g.gain.linearRampToValueAtTime(0.11, now + idx * 0.085 + 0.015);
                    g.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.085 + 0.22);
                    osc.connect(g);
                    g.connect(this.ctx.destination);
                    osc.start(now + idx * 0.085);
                    osc.stop(now + idx * 0.085 + 0.24);
                });
            } catch (_) {}
        }

        playVictoryFanfare() {
            if (!this.enabled) {
                playChime([523, 659, 784, 1046, 1318], 0.1);
                return;
            }
            this.init();
            if (!this.ctx) return;
            try {
                const now = this.ctx.currentTime;
                const notes = [
                    { f: 523.25, t: 0.0, d: 0.14 },
                    { f: 659.25, t: 0.11, d: 0.14 },
                    { f: 783.99, t: 0.22, d: 0.14 },
                    { f: 1046.5, t: 0.34, d: 0.28 },
                    { f: 1318.5, t: 0.52, d: 0.42 },
                ];
                notes.forEach((n) => {
                    const osc = this.ctx.createOscillator();
                    const g = this.ctx.createGain();
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(n.f, now + n.t);
                    g.gain.setValueAtTime(0.0001, now + n.t);
                    g.gain.linearRampToValueAtTime(0.12, now + n.t + 0.02);
                    g.gain.exponentialRampToValueAtTime(0.0001, now + n.t + n.d);
                    osc.connect(g);
                    g.connect(this.ctx.destination);
                    osc.start(now + n.t);
                    osc.stop(now + n.t + n.d + 0.03);
                });
            } catch (_) {}
        }

        playAmbientBirdChirp() {
            if (!this.enabled || !this.ctx) return;
            try {
                const now = this.ctx.currentTime;
                const base = 2400 + Math.random() * 1400;
                const chirps = 2 + Math.floor(Math.random() * 2);
                for (let i = 0; i < chirps; i++) {
                    const t0 = now + i * 0.11;
                    const osc = this.ctx.createOscillator();
                    const g = this.ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(base, t0);
                    osc.frequency.exponentialRampToValueAtTime(base * 1.28, t0 + 0.045);
                    osc.frequency.exponentialRampToValueAtTime(base * 0.92, t0 + 0.085);
                    g.gain.setValueAtTime(0.0001, t0);
                    g.gain.linearRampToValueAtTime(0.011, t0 + 0.018);
                    g.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.09);
                    osc.connect(g);
                    g.connect(this.ctx.destination);
                    osc.start(t0);
                    osc.stop(t0 + 0.1);
                }
            } catch (_) {}
        }

        setEnabled(on) {
            const wasEnabled = this.enabled;
            this.enabled = Boolean(on);
            if (this.enabled) {
                this.init();
                if (!wasEnabled) {
                    this.playArmChime();
                }
            } else if (this.masterGain && this.ctx) {
                this.masterGain.gain.setTargetAtTime(0.0001, this.ctx.currentTime, 0.06);
            }
        }

        playArmChime() {
            if (!this.enabled) return;
            this.init();
            if (!this.ctx) return;
            try {
                // Authentic BLHeli / Betaflight / DJI ESC brushless motor startup sequence
                const notes = [
                    { f: 1175, t: 0.0, d: 0.09, v: 0.07 },
                    { f: 1397, t: 0.1, d: 0.09, v: 0.075 },
                    { f: 1760, t: 0.2, d: 0.11, v: 0.08 },
                    { f: 1397, t: 0.38, d: 0.09, v: 0.075 },
                    { f: 2093, t: 0.49, d: 0.22, v: 0.09 },
                ];
                const now = this.ctx.currentTime + 0.02;
                notes.forEach((n) => {
                    const osc = this.ctx.createOscillator();
                    const g = this.ctx.createGain();
                    osc.type = 'square';
                    const lp = this.ctx.createBiquadFilter();
                    lp.type = 'lowpass';
                    lp.frequency.value = n.f * 2.2;
                    osc.frequency.setValueAtTime(n.f, now + n.t);
                    g.gain.setValueAtTime(0.0001, now + n.t);
                    g.gain.linearRampToValueAtTime(n.v, now + n.t + 0.012);
                    g.gain.exponentialRampToValueAtTime(0.0001, now + n.t + n.d);
                    osc.connect(lp);
                    lp.connect(g);
                    g.connect(this.ctx.destination);
                    osc.start(now + n.t);
                    osc.stop(now + n.t + n.d + 0.02);
                });
            } catch (_) {}
        }

        init() {
            if (this.ctx) {
                if (this.ctx.state === 'suspended') this.ctx.resume().catch(() => {});
                return;
            }
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                const ctx = new AudioCtx();
                this.ctx = ctx;

                // Master chain: DynamicsCompressor -> MasterGain -> Destination
                const comp = ctx.createDynamicsCompressor();
                comp.threshold.value = -16;
                comp.knee.value = 18;
                comp.ratio.value = 6;
                comp.attack.value = 0.004;
                comp.release.value = 0.12;

                this.masterGain = ctx.createGain();
                this.masterGain.gain.value = 0.0001;
                comp.connect(this.masterGain);
                this.masterGain.connect(ctx.destination);

                // Shared Motor Body Filter (warm BPF buzz & prop harmonic timbre)
                this.motorFilter = ctx.createBiquadFilter();
                this.motorFilter.type = 'lowpass';
                this.motorFilter.frequency.value = 1200;
                this.motorFilter.Q.value = 1.8;
                this.motorFilter.connect(comp);

                // Shared High-KV Brushless Bell Whine Bus (iconic FPV scream on punch-outs!)
                this.whineFilter = ctx.createBiquadFilter();
                this.whineFilter.type = 'bandpass';
                this.whineFilter.frequency.value = 1850;
                this.whineFilter.Q.value = 2.6;
                this.whineGain = ctx.createGain();
                this.whineGain.gain.value = 0.015;
                this.whineFilter.connect(this.whineGain);
                this.whineGain.connect(comp);

                // 4 Slightly Detuned Brushless Motors (FL, FR, RL, RR) for natural quadrotor chorus
                const motorSpecs = [
                    { detune: 0.986, p: 1, r: 1, y: -1 },
                    { detune: 1.014, p: 1, r: -1, y: 1 },
                    { detune: 0.993, p: -1, r: 1, y: 1 },
                    { detune: 1.025, p: -1, r: -1, y: -1 },
                ];

                this.motors = motorSpecs.map((spec) => {
                    const oscFund = ctx.createOscillator();
                    const oscHarm = ctx.createOscillator();
                    const oscWhine = ctx.createOscillator();
                    const fundGain = ctx.createGain();
                    const harmGain = ctx.createGain();
                    const wGain = ctx.createGain();

                    oscFund.type = 'triangle';
                    oscHarm.type = 'sawtooth';
                    oscWhine.type = 'sine';

                    oscFund.frequency.value = 140 * spec.detune;
                    oscHarm.frequency.value = 280 * spec.detune;
                    oscWhine.frequency.value = 580 * spec.detune;

                    fundGain.gain.value = 0.14;
                    harmGain.gain.value = 0.055;
                    wGain.gain.value = 0.04;

                    oscFund.connect(fundGain);
                    oscHarm.connect(harmGain);
                    fundGain.connect(this.motorFilter);
                    harmGain.connect(this.motorFilter);

                    oscWhine.connect(wGain);
                    wGain.connect(this.whineFilter);

                    oscFund.start();
                    oscHarm.start();
                    oscWhine.start();

                    return { spec, oscFund, oscHarm, oscWhine, harmGain, wGain };
                });

                // 2-Second Looping Pink-Weighted Noise Buffer for Real Prop Air Slice & Propwash
                const bufLen = ctx.sampleRate * 2;
                const noiseBuf = ctx.createBuffer(1, bufLen, ctx.sampleRate);
                const data = noiseBuf.getChannelData(0);
                let b0 = 0,
                    b1 = 0,
                    b2 = 0;
                for (let i = 0; i < bufLen; i++) {
                    const white = Math.random() * 2 - 1;
                    b0 = 0.997 * b0 + white * 0.029;
                    b1 = 0.985 * b1 + white * 0.032;
                    b2 = 0.95 * b2 + white * 0.048;
                    data[i] = clamp((b0 + b1 + b2 + white * 0.24) * 1.4, -1, 1);
                }

                // Air Slice / Wind Rush Path
                const airNoise = ctx.createBufferSource();
                airNoise.buffer = noiseBuf;
                airNoise.loop = true;
                this.airFilter = ctx.createBiquadFilter();
                this.airFilter.type = 'bandpass';
                this.airFilter.frequency.value = 950;
                this.airFilter.Q.value = 0.75;
                this.airGain = ctx.createGain();
                this.airGain.gain.value = 0.02;
                airNoise.connect(this.airFilter);
                this.airFilter.connect(this.airGain);
                this.airGain.connect(comp);
                airNoise.start();

                // Low-Mid Propwash Turbulence Flutter Path (activates on dives & sharp maneuvers!)
                const washNoise = ctx.createBufferSource();
                washNoise.buffer = noiseBuf;
                washNoise.loop = true;
                this.propwashFilter = ctx.createBiquadFilter();
                this.propwashFilter.type = 'bandpass';
                this.propwashFilter.frequency.value = 260;
                this.propwashFilter.Q.value = 1.4;
                this.propwashGain = ctx.createGain();
                this.propwashGain.gain.value = 0.01;
                washNoise.connect(this.propwashFilter);
                this.propwashFilter.connect(this.propwashGain);
                this.propwashGain.connect(comp);
                washNoise.start();

                // Ground-Effect Air-Cushion Resonance (deeper throatier whoosh when ALT < 4m!)
                const geNoise = ctx.createBufferSource();
                geNoise.buffer = noiseBuf;
                geNoise.loop = true;
                this.groundEffectFilter = ctx.createBiquadFilter();
                this.groundEffectFilter.type = 'bandpass';
                this.groundEffectFilter.frequency.value = 185;
                this.groundEffectFilter.Q.value = 2.0;
                this.groundEffectGain = ctx.createGain();
                this.groundEffectGain.gain.value = 0.0001;
                geNoise.connect(this.groundEffectFilter);
                this.groundEffectFilter.connect(this.groundEffectGain);
                this.groundEffectGain.connect(comp);
                geNoise.start();

                // Soft Outdoor Field Breeze Ambience (makes training park feel alive!)
                const ambNoise = ctx.createBufferSource();
                ambNoise.buffer = noiseBuf;
                ambNoise.loop = true;
                this.ambientFilter = ctx.createBiquadFilter();
                this.ambientFilter.type = 'lowpass';
                this.ambientFilter.frequency.value = 420;
                this.ambientGain = ctx.createGain();
                this.ambientGain.gain.value = 0.0001;
                ambNoise.connect(this.ambientFilter);
                this.ambientFilter.connect(this.ambientGain);
                this.ambientGain.connect(ctx.destination);
                ambNoise.start();
                this._nextBirdTime = ctx.currentTime + 3.5;
            } catch (_) {}
        }

        update(throttleNorm, speedMs, airborne, opts) {
            if (!this.enabled || !this.ctx || !this.masterGain) return;
            const o = opts || {};
            const isFpv = o.flightMode !== 'mavic_gps' || o.mavicSpeedTier === 'sport' || o.simMode === 'combat';
            const roll = o.roll || 0;
            const pitch = o.pitch || 0;
            const yaw = o.yaw || 0;
            const velY = o.velY || 0;
            const crashed = Boolean(o.crashed || o.signalLost);

            const now = this.ctx.currentTime;
            if (crashed) {
                this.masterGain.gain.setTargetAtTime(0.0001, now, 0.04);
                return;
            }

            const maneuverLoad = (Math.abs(roll) + Math.abs(pitch) + Math.abs(yaw)) * 0.14;
            const thrLift = isFpv
                ? clamp(0.45 + throttleNorm * 0.55, 0.05, 1.0)
                : clamp(0.32 + Math.max(0, throttleNorm) * 0.52 + Math.abs(throttleNorm) * 0.12, 0.08, 1.0);
            const targetRpm = airborne
                ? clamp(thrLift * 0.72 + speedMs * 0.012 + maneuverLoad, 0.18, 1.15)
                : 0.09;

            // Fast spool-up like real brushless ESCs
            this._smoothRpm = lerp(this._smoothRpm, targetRpm, 0.24);
            const rpm = this._smoothRpm;

            // Acoustic Profile: 5-inch High-KV FPV scream vs Quiet Mavic 2 Enterprise hum
            const baseBpf = isFpv ? 155 + rpm * 375 : 112 + rpm * 168;
            const whineMult = isFpv ? 3.85 : 2.95;

            for (let i = 0; i < this.motors.length; i++) {
                const m = this.motors[i];
                const mixerDelta =
                    airborne
                        ? (pitch * m.spec.p * 0.085 + roll * m.spec.r * 0.105 + yaw * m.spec.y * 0.07)
                        : 0;
                const mFreq = clamp(baseBpf * m.spec.detune * (1 + mixerDelta), 65, 920);
                m.oscFund.frequency.setTargetAtTime(mFreq, now, 0.025);
                m.oscHarm.frequency.setTargetAtTime(mFreq * 2.01, now, 0.025);
                m.oscWhine.frequency.setTargetAtTime(mFreq * whineMult, now, 0.025);
                m.harmGain.gain.setTargetAtTime(isFpv ? 0.075 : 0.038, now, 0.04);
                m.wGain.gain.setTargetAtTime(isFpv ? 0.055 : 0.018, now, 0.04);
            }

            // Dynamic Timbre & Aerodynamic Air / Propwash Turbulence
            this.motorFilter.frequency.setTargetAtTime(
                isFpv ? 780 + rpm * 2150 : 540 + rpm * 1050,
                now,
                0.035
            );
            this.whineFilter.frequency.setTargetAtTime(
                clamp(baseBpf * whineMult, 480, 3600),
                now,
                0.03
            );
            this.whineGain.gain.setTargetAtTime(
                airborne ? (isFpv ? 0.05 + rpm * 0.14 : 0.012 + rpm * 0.035) : 0.005,
                now,
                0.04
            );

            // Air rush surges with RPM + forward airspeed
            const airCutoff = clamp(580 + rpm * 1250 + speedMs * 48, 450, 3800);
            const airLevel = airborne ? clamp(0.035 + rpm * 0.095 + speedMs * 0.0045, 0.02, 0.28) : 0.008;
            this.airFilter.frequency.setTargetAtTime(airCutoff, now, 0.04);
            this.airGain.gain.setTargetAtTime(airLevel, now, 0.05);

            // Propwash turbulence flutter when descending rapidly or carving tight turns
            const descentWash = velY < -1.2 ? clamp((-velY - 1.2) * 0.08, 0, 0.24) : 0;
            const turnWash = airborne ? clamp(maneuverLoad * 0.35, 0, 0.16) : 0;
            const washFlutter = 0.8 + 0.2 * Math.sin(now * 48);
            this.propwashFilter.frequency.setTargetAtTime(210 + rpm * 190, now, 0.04);
            this.propwashGain.gain.setTargetAtTime((descentWash + turnWash) * washFlutter, now, 0.04);

            // Ground-effect air cushion resonance when hovering/taking off/landing below 4.0m
            const alt = typeof o.altitude === 'number' ? o.altitude : 10;
            if (this.groundEffectGain && this.groundEffectFilter) {
                const geFactor = airborne && alt < 4.0 ? clamp(1 - alt / 4.0, 0, 1) : 0;
                this.groundEffectFilter.frequency.setTargetAtTime(145 + rpm * 135, now, 0.05);
                this.groundEffectGain.gain.setTargetAtTime(geFactor * (0.09 + rpm * 0.14), now, 0.05);
            }

            // Soft outdoor breeze & occasional distant birdsong in Beginner / Training park
            if (this.ambientGain && this.ambientFilter) {
                const isOutdoorPark = o.simMode === 'beginner' || o.simMode === 'training';
                const windNorm = clamp((o.windLevel || 0) / 9, 0.15, 1.0);
                this.ambientFilter.frequency.setTargetAtTime(320 + windNorm * 380, now, 0.2);
                this.ambientGain.gain.setTargetAtTime(isOutdoorPark ? 0.012 + windNorm * 0.018 : 0.004, now, 0.25);
                if (isOutdoorPark && o.timeOfDay !== 'night' && now > this._nextBirdTime) {
                    this._nextBirdTime = now + 5.5 + Math.random() * 6.5;
                    this.playAmbientBirdChirp();
                }
            }

            // Master output level
            const masterTarget = airborne ? clamp(0.11 + rpm * 0.16, 0.08, 0.3) : 0.035;
            this.masterGain.gain.setTargetAtTime(masterTarget, now, 0.045);
        }

        destroy() {
            if (this.ctx) {
                try {
                    this.ctx.close();
                } catch (_) {}
                this.ctx = null;
                this.motors = [];
            }
        }
    }

    class DroneSimulatorEngine {
        constructor(containerEl, osdCanvasEl, onStateUpdate) {
            this.containerEl = containerEl;
            this.osdCanvasEl = osdCanvasEl;
            this.onStateUpdate = onStateUpdate || (() => {});

            this.THREE = window.THREE;
            this.scene = null;
            this.camera = null;
            this.renderer = null;
            this.pmrem = null;
            this.envRT = null;
            this.textures = null;
            this.pbrLib = null;
            this.planarWater = null;
            this.volumetricLights = null;
            this.postFx = null;
            this.sssUniforms = {
                uSunDir: { value: new this.THREE.Vector3(0.58, 0.68, 0.44).normalize() },
                uSunColor: { value: new this.THREE.Color(0xfff5e2) },
                uSssIntensity: { value: 0.65 },
            };
            this._prevCamForward = new this.THREE.Vector3(0, 0, -1);
            this._curCamForward = new this.THREE.Vector3(0, 0, -1);
            this._camRight = new this.THREE.Vector3(1, 0, 0);
            this._camUp = new this.THREE.Vector3(0, 1, 0);
            this._smoothBlurX = 0;
            this._smoothBlurY = 0;
            this._smoothRadialBlur = 0;
            this.rafId = null;
            this.lastTime = 0;
            this.running = false;

            // Lighting & Sky
            this.hemiLight = null;
            this.sunLight = null;
            this.skyDome = null;
            this.skyUniforms = null;
            this.cloudGroup = null;
            this.clouds = [];
            this.mountainRing = null;
            this.airParticles = null;
            this.burstParticles = [];

            // World & Dynamic Objects (cleared on every level switch)
            this.worldGroup = null;
            this.droneGroup = null;
            this.gimbalPivot = null;
            this.strobeSprite = null;
            this.droneGroundShadow = null;
            this.rotors = [];
            this.gates = [];
            this.colliders = [];
            this.landingPads = [];
            this.movingCars = [];
            this.movingBoats = [];
            this.windTurbines = [];
            this.lighthouseBeams = [];
            this.waterTextures = [];
            this.waterStreams = [];
            if (this.planarWater) {
                this.planarWater.clear();
            }
            this.fountains = [];
            this.windsockPivot = null;
            this.buildingMaterials = [];
            this.lampSprites = [];
            this.aviationLights = [];
            this.padBeacons = [];
            this.beaconMesh = null;
            this.livingBirds = [];
            this.rotorWashGroup = null;
            this.rotorWashRing = null;
            this.rotorWashRingMat = null;
            this.rotorWashPts = null;
            this.rotorWashAngles = [];
            this.landingGuideRing = null;
            this.landingGuideMat = null;

            // Beginner Academy 7-Step State
            this.beginnerStepIndex = 0;
            this.beginnerProgress = 0;
            this.beginnerCompleted = false;
            this.beginnerToast = '';
            this.beginnerToastTimer = 0;
            this.beginnerBeaconGroup = null;
            this.beginnerBeaconRing = null;
            this.beginnerBeaconBeam = null;
            this.beginnerBeaconArrow = null;
            this.beginnerTargetPos = new this.THREE.Vector3(0, 4.5, 0);
            this._begHoverTimer = 0;
            this._begStrafeLeftDone = false;
            this._begYawAccum = 0;
            this._begLastYaw = 0;
            this._begGimbalDone = false;
            this._begCamSwitched = false;
            this._begGatesStart = 0;
            this._pendingTrees = [];
            this._pendingPalms = [];
            this._lastShadowSnapX = 99999;
            this._lastShadowSnapZ = 99999;
            this._shadowFrameSkip = 0;

            // Combat Mode State (FPV Kamikaze + Tactical Drop)
            this.simMode = 'training'; // 'training' | 'combat'
            this.lastTrainingArena = 'training';
            this.payloadMesh = null;
            this.combatTargets = [];
            this.explosions = [];
            this.smokePuffs = [];
            this.droppedBombs = [];
            this.armed = true;
            this.combatWave = 1;
            this.combatScore = 0;
            this.targetsDestroyed = 0;
            this.totalCombatTargets = 0;
            this.dronesRemaining = 10;
            this.dropCooldown = 0;
            this.ewJamStrength = 0;
            this.signalLostTimer = 0;
            this.signalLostMessage = '';
            this.missionStatus = 'active'; // 'active' | 'victory' | 'out_of_drones'
            this.lastKillFeed = '';
            this.lastKillFeedTimer = 0;

            // Live FPS Monitor & Adaptive 60 FPS Governor
            this._fpsFrames = 0;
            this._fpsLastSample = 0;
            this.currentFps = 60;
            this._lowFpsStreak = 0;
            this._highFpsStreak = 0;
            this._adaptiveScale = 1.0;
            this._osdFrameSkip = 0;
            this.gpuName = '';
            this.isSoftwareGpu = false;
            this.isIntegratedGpu = false;

            // Simulation & Graphics Settings
            const gfxPrefs = loadGfxPrefs();
            this.quality = gfxPrefs.quality;
            this.timeOfDay = gfxPrefs.timeOfDay;
            this.colorGrade = gfxPrefs.colorGrade || 'cinematic';
            this.motionBlurEnabled = gfxPrefs.motionBlur !== false;
            this.arena = 'training'; // 'training' | 'city' | 'coastal' | 'mountain'
            this.flightMode = 'mavic_gps';
            this.mavicSpeedTier = 'normal';
            this.cameraView = 'fpv';
            this.fpvUptiltDeg = 22;
            this.windLevel = 0;
            this.sound = new RotorAudio();
            this.calibration = loadCalibration();

            // Drone Physical State
            this.pos = new this.THREE.Vector3(0, 0.45, 0);
            this.vel = new this.THREE.Vector3(0, 0, 0);
            this.quat = new this.THREE.Quaternion();
            this.yawRad = 0;
            this.pitchRad = 0;
            this.rollRad = 0;
            this.gimbalPitchDeg = -8;
            this.smoothGimbalPitchDeg = -8;
            this.batteryPct = 100;
            this.airborne = false;
            this.crashed = false;
            this.crashMessage = '';
            this.landedScore = '';

            // Smooth Camera State
            this.chaseCamPos = new this.THREE.Vector3(0, 2.2, 4.6);
            this.chaseLookTarget = new this.THREE.Vector3(0, 0.8, 0);
            this.currentFov = 72;
            this.fpvSmoothQuat = new this.THREE.Quaternion();
            this.cameraSnapPending = true;

            // Gate Race & Level Progression State
            this.nextGateIndex = 0;
            this.gatesPassed = 0;
            this.lapStartedAt = null;
            this.lapElapsedSec = 0;
            this.bestLapSec = null;
            this.levelCompleted = false;
            this.completedLapTime = null;

            // Input State
            this.keys = {};
            this.sticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.smoothSticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.rawGamepad = { connected: false, name: '', axes: [], buttonsCount: 0, source: 'none' };
            this.serialInput = { connected: false, name: '', axes: [] };
            this.lastTelemetryPush = 0;
            this.simClockSec = 0;

            // Scratch objects (zero GC churn)
            this._vTmp1 = new this.THREE.Vector3();
            this._vTmp2 = new this.THREE.Vector3();
            this._vTmp3 = new this.THREE.Vector3();
            this._qTmp1 = new this.THREE.Quaternion();
            this._qTmp2 = new this.THREE.Quaternion();
            this._eTmp1 = new this.THREE.Euler(0, 0, 0, 'YXZ');

            this._boundKeyDown = this.handleKeyDown.bind(this);
            this._boundKeyUp = this.handleKeyUp.bind(this);
            this._boundResize = this.handleResize.bind(this);
        }

        detectGpuProfile() {
            let name = '';
            try {
                const probe = document.createElement('canvas');
                const gl = probe.getContext('webgl2') || probe.getContext('webgl');
                if (gl) {
                    const ext = gl.getExtension('WEBGL_debug_renderer_info');
                    if (ext) {
                        name = String(gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || '');
                    } else {
                        name = String(gl.getParameter(gl.RENDERER) || '');
                    }
                    const lose = gl.getExtension('WEBGL_lose_context');
                    if (lose) lose.loseContext();
                }
            } catch (_) {}
            this.gpuName = name || 'WebGL';
            this.isSoftwareGpu = /swiftshader|llvmpipe|softpipe|basic render/i.test(this.gpuName);
            this.isIntegratedGpu = this.isSoftwareGpu || /intel|uhd|iris|hd graphics|vega\s*[0-9]|radeon\(tm\)\s*graphics/i.test(this.gpuName);
        }

        init() {
            if (!this.THREE || !this.containerEl) return false;
            const THREE = this.THREE;
            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
            this.detectGpuProfile();

            this.scene = new THREE.Scene();

            const w = Math.max(1, this.containerEl.clientWidth);
            const h = Math.max(1, this.containerEl.clientHeight);
            this.camera = new THREE.PerspectiveCamera(72, w / h, 0.45, this.quality === 'ultra' ? 1200 : 780);

            // Disable costly 4x MSAA on integrated/software GPUs for HD & Low so frame rate stays locked at 60 FPS
            const useAntialias = this.quality === 'ultra' || (!this.isIntegratedGpu && this.quality === 'hd');
            this.renderer = new THREE.WebGLRenderer({
                antialias: useAntialias,
                powerPreference: 'high-performance',
            });
            this._adaptiveScale = this.isSoftwareGpu ? 0.65 : 1.0;
            const baseDpr = Math.min(window.devicePixelRatio || 1, preset.maxDpr);
            this.renderer.setSize(w, h);
            this.renderer.setPixelRatio(Math.max(0.5, baseDpr * this._adaptiveScale));
            this.renderer.outputColorSpace = THREE.SRGBColorSpace;
            this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
            this.renderer.toneMappingExposure = 1.08;
            const enableShadows = preset.shadows !== false && !this.isSoftwareGpu;
            this.renderer.shadowMap.enabled = enableShadows;
            this.renderer.shadowMap.type = this.quality === 'ultra' ? THREE.PCFSoftShadowMap : THREE.PCFShadowMap;
            this.renderer.shadowMap.autoUpdate = this.quality === 'ultra';
            this.renderer.shadowMap.needsUpdate = true;
            this.containerEl.innerHTML = '';
            this.containerEl.appendChild(this.renderer.domElement);

            this.pmrem = new THREE.PMREMGenerator(this.renderer);
            this.pmrem.compileEquirectangularShader();

            const maxAniso = Math.min(preset.anisotropy, this.renderer.capabilities.getMaxAnisotropy() || 4);
            this.textures = new ProceduralTextures(THREE, maxAniso);
            const Fx = window.DroneSimCinematicFx || null;
            if (Fx) {
                this.pbrLib = new Fx.ProceduralPbrLibrary(THREE, maxAniso);
                this.planarWater = new Fx.PlanarReflectionWater(THREE, this.pbrLib, this.quality);
                this.volumetricLights = new Fx.VolumetricLightShafts(THREE);
                this.scene.add(this.volumetricLights.group);
                this.postFx = new Fx.CinematicPostProcessor(THREE, this.renderer, w, h, this.quality);
                this.postFx.setColorGrade(this.colorGrade);
                this.postFx.setMotionBlur(this.motionBlurEnabled);
            }

            this.hemiLight = new THREE.HemisphereLight(0xe3f3ff, 0x42563d, 1.1);
            this.scene.add(this.hemiLight);

            this.sunLight = new THREE.DirectionalLight(0xfff8ea, 2.45);
            this.sunLight.castShadow = preset.shadows !== false;
            this.sunLight.shadow.mapSize.set(preset.shadowMapSize, preset.shadowMapSize);
            this.sunLight.shadow.radius = preset.shadowRadius || 2.6;
            this.sunLight.shadow.camera.near = 10;
            this.sunLight.shadow.camera.far = 380;
            this.sunLight.shadow.bias = -0.0005;
            this.sunLight.shadow.normalBias = 0.045;
            const d = preset.shadowFrustum;
            this.sunLight.shadow.camera.left = -d;
            this.sunLight.shadow.camera.right = d;
            this.sunLight.shadow.camera.top = d;
            this.sunLight.shadow.camera.bottom = -d;
            this.scene.add(this.sunLight);
            this.scene.add(this.sunLight.target);

            this.buildSkyAndClouds();
            this.buildAirParticles();
            this.buildDroneModel();
            if (Fx && this.pbrLib && this.droneGroup && this.quality === 'ultra') {
                Fx.enhanceGroupWithPbr(this.droneGroup, this.pbrLib, this.sssUniforms);
            }
            this.buildRotorWashEffects();
            this.buildArena(this.arena);
            this.applyAtmosphere(this.timeOfDay);
            this.resetDrone();

            window.addEventListener('keydown', this._boundKeyDown);
            window.addEventListener('keyup', this._boundKeyUp);
            window.addEventListener('resize', this._boundResize);

            this.running = true;
            this.lastTime = performance.now();
            this.loop(this.lastTime);
            return true;
        }

        buildSkyAndClouds() {
            const THREE = this.THREE;
            this.skyUniforms = {
                uTopColor: { value: new THREE.Color(0x1668cc) },
                uHorizonColor: { value: new THREE.Color(0xb7dff9) },
                uBottomColor: { value: new THREE.Color(0x628599) },
                uSunDir: { value: new THREE.Vector3(0.54, 0.72, 0.43).normalize() },
                uSunColor: { value: new THREE.Color(0xfff8ea) },
                uSunGlow: { value: new THREE.Color(0xffe6b8) },
                uStarStrength: { value: 0.0 },
                uTime: { value: 0.0 },
                uCloudDensity: { value: 0.72 },
            };

            const Fx = window.DroneSimCinematicFx || null;
            const skyMat = Fx
                ? Fx.createHdriSkyMaterial(THREE, this.skyUniforms)
                : new THREE.ShaderMaterial({
                      uniforms: this.skyUniforms,
                      side: THREE.BackSide,
                      depthWrite: false,
                      vertexShader: `
                          varying vec3 vWorldDir;
                          void main() {
                              vWorldDir = normalize(position);
                              gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
                          }
                      `,
                      fragmentShader: `
                          uniform vec3 uTopColor;
                          uniform vec3 uHorizonColor;
                          uniform vec3 uBottomColor;
                          uniform vec3 uSunDir;
                          uniform vec3 uSunColor;
                          uniform vec3 uSunGlow;
                          varying vec3 vWorldDir;
                          void main() {
                              vec3 dir = normalize(vWorldDir);
                              vec3 col = dir.y >= 0.0
                                  ? mix(uHorizonColor, uTopColor, pow(clamp(dir.y, 0.0, 1.0), 0.52))
                                  : mix(uHorizonColor, uBottomColor, pow(clamp(-dir.y, 0.0, 1.0), 0.65));
                              float sunDot = max(dot(dir, normalize(uSunDir)), 0.0);
                              col += uSunGlow * pow(sunDot, 10.0) * 0.36 + uSunColor * pow(sunDot, 96.0) * 0.65;
                              gl_FragColor = vec4(col, 1.0);
                          }
                      `,
                  });

            this.skyDome = new THREE.Mesh(new THREE.SphereGeometry(620, 32, 24), skyMat);
            this.skyDome.renderOrder = -10;
            this.skyDome.userData.skipPbrEnhance = true;
            this.scene.add(this.skyDome);

            this.rebuildClouds();
        }

        rebuildClouds() {
            const THREE = this.THREE;
            if (this.cloudGroup) {
                this.scene.remove(this.cloudGroup);
            }
            this.cloudGroup = new THREE.Group();
            this.clouds = [];

            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
            const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
            const cloudTex = this.textures.cloudPuff();
            const rand = mulberry32(5512);

            for (let i = 0; i < preset.cloudCount; i++) {
                const mat = new THREE.SpriteMaterial({
                    map: cloudTex,
                    color: theme.cloudColor,
                    transparent: true,
                    opacity: theme.cloudOpacity * (0.72 + rand() * 0.28),
                    depthWrite: false,
                    fog: true,
                });
                const sprite = new THREE.Sprite(mat);
                const scaleW = 60 + rand() * 105;
                sprite.scale.set(scaleW, scaleW * 0.48, 1);
                sprite.position.set((rand() - 0.5) * 760, 122 + rand() * 82, (rand() - 0.5) * 760);
                this.cloudGroup.add(sprite);
                this.clouds.push({ sprite, mat, speed: 1.5 + rand() * 2.3 });
            }

            this.scene.add(this.cloudGroup);
        }

        buildAirParticles() {
            const THREE = this.THREE;
            if (this.airParticles) {
                this.scene.remove(this.airParticles);
                this.airParticles.geometry.dispose();
                this.airParticles.material.dispose();
                this.airParticles = null;
            }

            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
            const count = preset.particleCount;
            if (!count || count <= 0) return;
            const positions = new Float32Array(count * 3);
            const rand = mulberry32(8841);

            for (let i = 0; i < count; i++) {
                positions[i * 3] = (rand() - 0.5) * 64;
                positions[i * 3 + 1] = (rand() - 0.5) * 32;
                positions[i * 3 + 2] = (rand() - 0.5) * 64;
            }

            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));

            const mat = new THREE.PointsMaterial({
                color: 0xffffff,
                size: 0.21,
                transparent: true,
                opacity: 0.3,
                depthWrite: false,
                map: this.textures.softGlow(),
                blending: THREE.AdditiveBlending,
            });

            this.airParticles = new THREE.Points(geo, mat);
            this.airParticles.frustumCulled = false;
            this.scene.add(this.airParticles);
        }

        updateEnvMap(theme) {
            if (!this.scene) return;
            // PMREM CubeUV IBL runs only on Ultra; Low & HD use fast Hemisphere + Directional lighting for 60 FPS
            if (this.quality !== 'ultra') {
                this.scene.environment = null;
                if (this.envRT) {
                    this.envRT.dispose();
                    this.envRT = null;
                }
                return;
            }
            if (!this.pmrem || !this.skyUniforms) return;
            const THREE = this.THREE;

            const envScene = new THREE.Scene();
            const envGeo = new THREE.SphereGeometry(40, 16, 12);
            const envMat = new THREE.ShaderMaterial({
                side: THREE.BackSide,
                uniforms: {
                    uTop: { value: new THREE.Color(theme.topColor) },
                    uHor: { value: new THREE.Color(theme.horizonColor) },
                    uBot: { value: new THREE.Color(theme.bottomColor) },
                    uSunDir: { value: new THREE.Vector3(...theme.sunDir).normalize() },
                    uSunCol: { value: new THREE.Color(theme.sunColor) },
                },
                vertexShader: `
                    varying vec3 vDir;
                    void main() {
                        vDir = normalize(position);
                        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
                    }
                `,
                fragmentShader: `
                    uniform vec3 uTop;
                    uniform vec3 uHor;
                    uniform vec3 uBot;
                    uniform vec3 uSunDir;
                    uniform vec3 uSunCol;
                    varying vec3 vDir;
                    void main() {
                        vec3 d = normalize(vDir);
                        vec3 c = d.y >= 0.0 ? mix(uHor, uTop, pow(d.y, 0.55)) : mix(uHor, uBot, pow(-d.y, 0.65));
                        float s = pow(max(dot(d, normalize(uSunDir)), 0.0), 18.0);
                        float sCore = pow(max(dot(d, normalize(uSunDir)), 0.0), 160.0);
                        c += uSunCol * (s * 1.35 + sCore * 3.2);
                        gl_FragColor = vec4(c, 1.0);
                    }
                `,
            });
            envScene.add(new THREE.Mesh(envGeo, envMat));

            if (this.envRT) {
                this.envRT.dispose();
            }
            this.envRT = this.pmrem.fromScene(envScene, 0.04);
            this.scene.environment = this.envRT.texture;
            envGeo.dispose();
            envMat.dispose();
        }

        applyAtmosphere(tod) {
            const THREE = this.THREE;
            const key = ATMOSPHERE_THEMES[tod] ? tod : 'day';
            this.timeOfDay = key;
            const theme = ATMOSPHERE_THEMES[key];
            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;

            if (this.scene) {
                this.scene.background = new THREE.Color(theme.fogColor);
                this.scene.fog = new THREE.FogExp2(theme.fogColor, theme.fogDensity * preset.fogScale);
            }
            if (this.renderer) {
                const gradeBoost = { cinematic: 0.02, tactical: -0.04, natural: 0.0, dramatic: 0.08 }[this.colorGrade] || 0;
                this.renderer.toneMappingExposure = theme.exposure + preset.exposureBoost + (this.quality !== 'ultra' ? gradeBoost : 0);
            }
            if (this.skyUniforms) {
                this.skyUniforms.uTopColor.value.setHex(theme.topColor);
                this.skyUniforms.uHorizonColor.value.setHex(theme.horizonColor);
                this.skyUniforms.uBottomColor.value.setHex(theme.bottomColor);
                this.skyUniforms.uSunDir.value.set(...theme.sunDir).normalize();
                this.skyUniforms.uSunColor.value.setHex(theme.sunColor);
                this.skyUniforms.uSunGlow.value.setHex(theme.sunGlow);
                this.skyUniforms.uStarStrength.value = theme.starStrength;
                if (this.skyUniforms.uCloudDensity) {
                    // Procedural per-pixel sky clouds run only on Ultra (3D clouds cover Low/HD at 60 FPS)
                    this.skyUniforms.uCloudDensity.value = this.quality === 'ultra'
                        ? (key === 'night' ? 0.28 : theme.cloudOpacity)
                        : 0.0;
                }
            }
            if (this.sssUniforms) {
                this.sssUniforms.uSunDir.value.set(...theme.sunDir).normalize();
                this.sssUniforms.uSunColor.value.setHex(theme.sunColor);
                this.sssUniforms.uSssIntensity.value = key === 'sunset' ? 0.85 : key === 'night' ? 0.14 : 0.62;
            }
            if (this.planarWater) {
                this.planarWater.syncAtmosphere(theme.fogColor, theme.fogDensity * preset.fogScale);
            }
            if (this.volumetricLights) {
                this.volumetricLights.updateAtmosphere(theme, key, this.quality);
            }
            if (this.postFx) {
                this.postFx.setAtmosphere(key, theme.exposure + preset.exposureBoost);
            }
            if (this.hemiLight) {
                this.hemiLight.color.setHex(theme.hemiSky);
                this.hemiLight.groundColor.setHex(theme.hemiGround);
                // Compensate for disabled PMREM IBL on Low/HD so scene stays bright & rich
                this.hemiLight.intensity = this.quality === 'ultra' ? theme.hemiIntensity : theme.hemiIntensity * 1.28;
            }
            if (this.sunLight) {
                this.sunLight.color.setHex(theme.sunColor);
                this.sunLight.intensity = theme.sunIntensity;
            }
            if (this.clouds.length) {
                this.clouds.forEach((c) => {
                    c.mat.color.setHex(theme.cloudColor);
                    c.mat.opacity = theme.cloudOpacity * 0.85;
                });
            }
            if (this.mountainRing && this.mountainRing.material) {
                this.mountainRing.material.color.setHex(theme.mountainColor);
            }
            if (this.buildingMaterials.length) {
                this.buildingMaterials.forEach((m) => {
                    m.emissiveIntensity = theme.windowEmissive;
                });
            }
            if (this.lampSprites.length) {
                this.lampSprites.forEach((sp) => {
                    sp.material.opacity = theme.lampGlow;
                    sp.visible = theme.lampGlow > 0.12;
                });
            }
            if (this.lighthouseBeams.length) {
                this.lighthouseBeams.forEach((lb) => {
                    lb.beamMat.opacity = theme.beamOpacity;
                });
            }

            this.updateEnvMap(theme);
        }

        buildDroneModel() {
            const THREE = this.THREE;
            this.droneGroup = new THREE.Group();
            this.rotors = [];

            const bodyMat = new THREE.MeshStandardMaterial({ color: 0x3b4553, roughness: 0.32, metalness: 0.64 });
            const darkCarbonMat = new THREE.MeshStandardMaterial({ color: 0x1b212b, roughness: 0.44, metalness: 0.44 });
            const accentMat = new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.28, metalness: 0.35 });
            const copperMat = new THREE.MeshStandardMaterial({ color: 0xd97706, roughness: 0.3, metalness: 0.85 });
            const lensGlassMat = new THREE.MeshStandardMaterial({ color: 0x0b1526, roughness: 0.08, metalness: 0.92 });
            const bladeMat = new THREE.MeshStandardMaterial({
                color: 0x1f2937,
                roughness: 0.32,
                metalness: 0.3,
                transparent: true,
                opacity: 0.95,
            });
            const rotorBlurMat = new THREE.MeshBasicMaterial({
                map: this.textures.rotorBlur(),
                transparent: true,
                opacity: 0.18,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            const glowTex = this.textures.softGlow();

            const lowerBelly = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.08, 0.56), darkCarbonMat);
            lowerBelly.position.set(0, -0.04, 0.02);
            lowerBelly.castShadow = true;
            this.droneGroup.add(lowerBelly);

            const mainHull = new THREE.Mesh(new THREE.BoxGeometry(0.4, 0.12, 0.66), bodyMat);
            mainHull.position.set(0, 0.02, 0);
            mainHull.castShadow = true;
            this.droneGroup.add(mainHull);

            const noseCone = new THREE.Mesh(new THREE.CylinderGeometry(0.11, 0.2, 0.18, 8), bodyMat);
            noseCone.rotation.x = Math.PI / 2;
            noseCone.scale.set(1.0, 1.0, 0.55);
            noseCone.position.set(0, 0.02, -0.36);
            noseCone.castShadow = true;
            this.droneGroup.add(noseCone);

            const topCanopy = new THREE.Mesh(new THREE.BoxGeometry(0.3, 0.06, 0.44), bodyMat);
            topCanopy.position.set(0, 0.095, 0.04);
            topCanopy.castShadow = true;
            this.droneGroup.add(topCanopy);

            [-0.085, 0.085].forEach((sx) => {
                const sensor = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.022, 0.03, 12), lensGlassMat);
                sensor.rotation.x = Math.PI / 2;
                sensor.position.set(sx, 0.035, -0.43);
                this.droneGroup.add(sensor);
            });

            const podBase = new THREE.Mesh(new THREE.BoxGeometry(0.2, 0.055, 0.2), darkCarbonMat);
            podBase.position.set(0, 0.145, -0.04);
            this.droneGroup.add(podBase);

            const podAccent = new THREE.Mesh(new THREE.BoxGeometry(0.21, 0.02, 0.16), accentMat);
            podAccent.position.set(0, 0.155, -0.04);
            this.droneGroup.add(podAccent);

            this.strobeSprite = new THREE.Sprite(
                new THREE.SpriteMaterial({
                    map: glowTex,
                    color: 0xffffff,
                    transparent: true,
                    opacity: 0.9,
                    blending: THREE.AdditiveBlending,
                    depthWrite: false,
                })
            );
            this.strobeSprite.position.set(0, 0.22, -0.04);
            this.strobeSprite.scale.set(0.38, 0.38, 1);
            this.droneGroup.add(this.strobeSprite);

            const gimbalBracket = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.06, 0.08), darkCarbonMat);
            gimbalBracket.position.set(0, -0.04, -0.35);
            this.droneGroup.add(gimbalBracket);

            this.gimbalPivot = new THREE.Group();
            this.gimbalPivot.position.set(0, -0.075, -0.38);
            this.gimbalPivot.add(new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.095, 0.1), darkCarbonMat));

            const lensBarrel = new THREE.Mesh(new THREE.CylinderGeometry(0.038, 0.042, 0.05, 16), bodyMat);
            lensBarrel.rotation.x = Math.PI / 2;
            lensBarrel.position.set(0, 0, -0.06);
            this.gimbalPivot.add(lensBarrel);

            const lensGlass = new THREE.Mesh(new THREE.CylinderGeometry(0.031, 0.031, 0.012, 16), lensGlassMat);
            lensGlass.rotation.x = Math.PI / 2;
            lensGlass.position.set(0, 0, -0.084);
            this.gimbalPivot.add(lensGlass);

            const lensRing = new THREE.Mesh(new THREE.TorusGeometry(0.036, 0.004, 8, 20), accentMat);
            lensRing.position.set(0, 0, -0.086);
            this.gimbalPivot.add(lensRing);

            this.droneGroup.add(this.gimbalPivot);

            // Tactical Payload Warhead under belly (visible only in Combat Mode when Armed)
            this.payloadMesh = new THREE.Group();
            this.payloadMesh.position.set(0, -0.11, -0.02);
            const warheadBody = new THREE.Mesh(
                new THREE.CylinderGeometry(0.055, 0.06, 0.34, 10),
                new THREE.MeshStandardMaterial({ color: 0x3f4a36, roughness: 0.55, metalness: 0.3 })
            );
            warheadBody.rotation.x = Math.PI / 2;
            this.payloadMesh.add(warheadBody);
            const warheadBand = new THREE.Mesh(
                new THREE.CylinderGeometry(0.061, 0.061, 0.055, 10),
                new THREE.MeshBasicMaterial({ color: 0xef4444 })
            );
            warheadBand.rotation.x = Math.PI / 2;
            warheadBand.position.z = -0.11;
            this.payloadMesh.add(warheadBand);
            const warheadTip = new THREE.Mesh(
                new THREE.ConeGeometry(0.055, 0.1, 10),
                new THREE.MeshStandardMaterial({ color: 0x991b1b, roughness: 0.4, metalness: 0.5 })
            );
            warheadTip.rotation.x = -Math.PI / 2;
            warheadTip.position.z = -0.21;
            this.payloadMesh.add(warheadTip);
            this.payloadMesh.visible = false;
            this.droneGroup.add(this.payloadMesh);

            const armOffsets = [
                { x: -0.45, y: 0.04, z: -0.38, led: 0x22c55e, dir: 1, front: true },
                { x: 0.45, y: 0.04, z: -0.38, led: 0x22c55e, dir: -1, front: true },
                { x: -0.43, y: -0.01, z: 0.39, led: 0xf43f5e, dir: -1, front: false },
                { x: 0.43, y: -0.01, z: 0.39, led: 0xf43f5e, dir: 1, front: false },
            ];

            armOffsets.forEach((a) => {
                const startX = Math.sign(a.x) * 0.14;
                const startZ = Math.sign(a.z) * 0.14;
                const dx = a.x - startX;
                const dz = a.z - startZ;
                const armLen = Math.hypot(dx, dz);

                const arm = new THREE.Mesh(new THREE.BoxGeometry(0.058, 0.044, armLen), bodyMat);
                arm.position.set(startX + dx / 2, a.y, startZ + dz / 2);
                arm.rotation.y = Math.atan2(dx, dz);
                arm.castShadow = true;
                this.droneGroup.add(arm);

                const hinge = new THREE.Mesh(new THREE.CylinderGeometry(0.036, 0.036, 0.055, 10), darkCarbonMat);
                hinge.position.set(startX, a.y, startZ);
                this.droneGroup.add(hinge);

                if (a.front) {
                    const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.016, 0.012, 0.22, 8), darkCarbonMat);
                    leg.position.set(a.x, a.y - 0.12, a.z);
                    leg.castShadow = true;
                    this.droneGroup.add(leg);
                }

                const motor = new THREE.Mesh(new THREE.CylinderGeometry(0.066, 0.072, 0.085, 16), darkCarbonMat);
                motor.position.set(a.x, a.y + 0.045, a.z);
                motor.castShadow = true;
                this.droneGroup.add(motor);

                const copperBand = new THREE.Mesh(new THREE.CylinderGeometry(0.068, 0.068, 0.022, 16), copperMat);
                copperBand.position.set(a.x, a.y + 0.035, a.z);
                this.droneGroup.add(copperBand);

                const led = new THREE.Mesh(new THREE.SphereGeometry(0.026, 10, 10), new THREE.MeshBasicMaterial({ color: a.led }));
                led.position.set(a.x, a.y - 0.025, a.z);
                this.droneGroup.add(led);

                const ledGlow = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: a.led,
                        transparent: true,
                        opacity: 0.78,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                ledGlow.position.set(a.x, a.y - 0.03, a.z);
                ledGlow.scale.set(0.36, 0.36, 1);
                this.droneGroup.add(ledGlow);

                const propGroup = new THREE.Group();
                propGroup.position.set(a.x, a.y + 0.105, a.z);
                propGroup.add(new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.032, 0.028, 12), accentMat));

                const bladeA = new THREE.Mesh(new THREE.BoxGeometry(0.49, 0.008, 0.042), bladeMat);
                bladeA.position.y = 0.005;
                propGroup.add(bladeA);

                const blurMatInstance = rotorBlurMat.clone();
                const disc = new THREE.Mesh(new THREE.PlaneGeometry(0.54, 0.54), blurMatInstance);
                disc.rotation.x = -Math.PI / 2;
                disc.position.y = 0.018;
                propGroup.add(disc);

                propGroup.userData.dir = a.dir;
                propGroup.userData.blurMat = blurMatInstance;
                propGroup.userData.bladeMesh = bladeA;
                this.droneGroup.add(propGroup);
                this.rotors.push(propGroup);
            });

            this.scene.add(this.droneGroup);

            this.droneGroundShadow = new THREE.Mesh(
                new THREE.PlaneGeometry(2.6, 2.6),
                new THREE.MeshBasicMaterial({
                    map: this.textures.groundShadow(),
                    transparent: true,
                    opacity: 0.55,
                    depthWrite: false,
                    polygonOffset: true,
                    polygonOffsetFactor: -4,
                    polygonOffsetUnits: -4,
                })
            );
            this.droneGroundShadow.rotation.x = -Math.PI / 2;
            this.droneGroundShadow.position.y = 0.24;
            this.scene.add(this.droneGroundShadow);
        }

        // Dynamic Ground Rotor Downwash Dust & Swirling Air Cushion Effects (visible when ALT < 4.8m!)
        buildRotorWashEffects() {
            const THREE = this.THREE;
            if (this.rotorWashGroup) {
                this.scene.remove(this.rotorWashGroup);
            }
            this.rotorWashGroup = new THREE.Group();

            this.rotorWashRingMat = new THREE.MeshBasicMaterial({
                color: 0xdce8f0,
                transparent: true,
                opacity: 0.0,
                side: THREE.DoubleSide,
                depthWrite: false,
                polygonOffset: true,
                polygonOffsetFactor: -4,
                polygonOffsetUnits: -4,
            });
            this.rotorWashRing = new THREE.Mesh(new THREE.RingGeometry(0.9, 2.2, 28), this.rotorWashRingMat);
            this.rotorWashRing.rotation.x = -Math.PI / 2;
            this.rotorWashRing.position.y = 0.28;
            this.rotorWashGroup.add(this.rotorWashRing);

            const count = 28;
            const pos = new Float32Array(count * 3);
            this.rotorWashAngles = [];
            for (let i = 0; i < count; i++) {
                const ang = (i / count) * Math.PI * 2;
                const phase = (i * 0.37) % 1.0;
                this.rotorWashAngles.push({ ang, phase, speed: 0.85 + (i % 5) * 0.16 });
                pos[i * 3] = Math.cos(ang) * 1.4;
                pos[i * 3 + 1] = 0.32;
                pos[i * 3 + 2] = Math.sin(ang) * 1.4;
            }
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
            const pMat = new THREE.PointsMaterial({
                color: 0xe6decb,
                size: 0.72,
                transparent: true,
                opacity: 0.0,
                map: this.textures.softGlow(),
                depthWrite: false,
            });
            this.rotorWashPts = new THREE.Points(geo, pMat);
            this.rotorWashPts.frustumCulled = false;
            this.rotorWashGroup.add(this.rotorWashPts);
            this.scene.add(this.rotorWashGroup);
        }

        // Soaring Flock of Animated Flapping 3D Birds for Living Outdoor World
        buildLivingBirds() {
            const THREE = this.THREE;
            this.livingBirds = [];
            const birdMat = new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.7, side: THREE.DoubleSide });
            const wingGeo = new THREE.PlaneGeometry(0.85, 0.32);
            wingGeo.translate(0.42, 0, 0);

            for (let i = 0; i < 7; i++) {
                const bird = new THREE.Group();
                const body = new THREE.Mesh(new THREE.ConeGeometry(0.11, 0.52, 5), birdMat);
                body.rotation.x = Math.PI / 2;
                bird.add(body);

                const leftWing = new THREE.Mesh(wingGeo, birdMat);
                leftWing.rotation.x = Math.PI / 2;
                const rightWing = new THREE.Mesh(wingGeo, birdMat);
                rightWing.rotation.x = Math.PI / 2;
                rightWing.rotation.z = Math.PI;
                bird.add(leftWing, rightWing);

                this.worldGroup.add(bird);
                this.livingBirds.push({
                    group: bird,
                    leftWing,
                    rightWing,
                    cx: (i % 2 === 0 ? -24 : 28) + (i - 3) * 14,
                    cz: -36 - i * 16,
                    radius: 26 + (i % 3) * 18,
                    alt: 22 + (i % 4) * 9,
                    speed: 0.24 + (i % 3) * 0.07,
                    phase: i * 1.15,
                    flapFreq: 6.2 + (i % 3) * 1.4,
                });
            }
        }

        // Animated 3D Holographic Beginner Academy Guide Ring + Beam + Floating Arrow
        buildBeginnerBeacon() {
            const THREE = this.THREE;
            this.beginnerBeaconGroup = new THREE.Group();

            const ringMat = new THREE.MeshStandardMaterial({
                color: 0x22d3ee,
                emissive: 0x06b6d4,
                emissiveIntensity: 1.3,
                roughness: 0.25,
                metalness: 0.2,
            });
            this.beginnerBeaconRing = new THREE.Mesh(new THREE.TorusGeometry(3.8, 0.22, 14, 42), ringMat);
            this.beginnerBeaconGroup.add(this.beginnerBeaconRing);

            const innerHalo = new THREE.Mesh(
                new THREE.CircleGeometry(3.6, 36),
                new THREE.MeshBasicMaterial({
                    color: 0x38bdf8,
                    transparent: true,
                    opacity: 0.14,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                })
            );
            this.beginnerBeaconGroup.add(innerHalo);

            // Vertical holographic light beam so beginners NEVER lose sight of the target
            this.beginnerBeaconBeam = new THREE.Mesh(
                new THREE.CylinderGeometry(0.45, 0.9, 55, 14, 1, true),
                new THREE.MeshBasicMaterial({
                    color: 0x22d3ee,
                    transparent: true,
                    opacity: 0.14,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                })
            );
            this.beginnerBeaconBeam.position.y = 22;
            this.beginnerBeaconGroup.add(this.beginnerBeaconBeam);

            // Floating Animated Downward Chevron Arrow above target
            this.beginnerBeaconArrow = new THREE.Mesh(
                new THREE.ConeGeometry(1.1, 2.2, 6),
                new THREE.MeshStandardMaterial({
                    color: 0x4ade80,
                    emissive: 0x22c55e,
                    emissiveIntensity: 1.1,
                })
            );
            this.beginnerBeaconArrow.rotation.x = Math.PI;
            this.beginnerBeaconArrow.position.y = 5.4;
            this.beginnerBeaconGroup.add(this.beginnerBeaconArrow);

            this.beginnerBeaconGroup.position.copy(this.beginnerTargetPos);
            this.worldGroup.add(this.beginnerBeaconGroup);

            // Rising Helipad Landing Guide Halo (glows brightly on Step 7 Landing!)
            this.landingGuideMat = new THREE.MeshBasicMaterial({
                color: 0x4ade80,
                transparent: true,
                opacity: 0.0,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            this.landingGuideRing = new THREE.Mesh(new THREE.RingGeometry(3.8, 4.5, 36), this.landingGuideMat);
            this.landingGuideRing.rotation.x = -Math.PI / 2;
            this.landingGuideRing.position.set(0, 0.5, 0);
            this.worldGroup.add(this.landingGuideRing);
        }

        // =========================================================================
        // SHARED SCENIC PROPS (Mountains, Pine Trees, Palm Trees, Helipads, Cars)
        // =========================================================================

        buildHorizonMountains(heightScale) {
            const THREE = this.THREE;
            const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
            const hScale = heightScale || 1.0;
            const segs = 72;
            const radius = 455;
            const geo = new THREE.CylinderGeometry(radius, radius + 35, 110 * hScale, segs, 2, true);
            const posAttr = geo.attributes.position;
            const rand = mulberry32(319);
            const ridgeProfile = [];
            for (let i = 0; i <= segs; i++) {
                const ang = (i / segs) * Math.PI * 2;
                const ridge =
                    (Math.sin(ang * 5.0) * 18 +
                        Math.cos(ang * 11.0 + 1.2) * 13 +
                        Math.sin(ang * 19.0) * 7 +
                        (rand() - 0.5) * 9) *
                    hScale;
                ridgeProfile.push(ridge);
            }

            for (let i = 0; i < posAttr.count; i++) {
                const y = posAttr.getY(i);
                if (y > 10) {
                    const x = posAttr.getX(i);
                    const z = posAttr.getZ(i);
                    const ang = Math.atan2(z, x);
                    const norm = ((ang + Math.PI) / (Math.PI * 2)) * segs;
                    const idx = Math.min(segs, Math.max(0, Math.round(norm)));
                    posAttr.setY(i, 32 * hScale + ridgeProfile[idx]);
                } else if (y < -10) {
                    posAttr.setY(i, -6);
                }
            }
            geo.computeVertexNormals();

            const mat = new THREE.MeshStandardMaterial({
                color: theme.mountainColor,
                roughness: 0.96,
                metalness: 0.0,
                side: THREE.BackSide,
                flatShading: true,
            });
            this.mountainRing = new THREE.Mesh(geo, mat);
            this.worldGroup.add(this.mountainRing);
        }

        addTree(x, z, scale, baseY) {
            this._pendingTrees.push({ x, y: baseY || 0, z, s: scale || 1.0 });
        }

        addPalmTree(x, z, scale, baseY) {
            this._pendingPalms.push({
                x,
                y: baseY || 0,
                z,
                s: scale || 1.0,
                rotY: (x * 0.37 + z * 0.21) % (Math.PI * 2),
            });
        }

        commitInstancedFoliage() {
            const THREE = this.THREE;
            const dummy = new THREE.Object3D();

            // 1. All Pine Trees batched into ONLY 3 GPU InstancedMesh draw calls
            const trees = this._pendingTrees;
            if (trees.length > 0) {
                const trunkGeo = new THREE.CylinderGeometry(0.28, 0.42, 2.8, 6);
                const crown1Geo = new THREE.ConeGeometry(2.3, 4.4, 7);
                const crown2Geo = new THREE.ConeGeometry(1.7, 3.6, 7);

                const trunkMat = new THREE.MeshStandardMaterial({ color: 0x5c422c, roughness: 0.92, userData: { pbrKind: 'wood' } });
                const foliageMat = new THREE.MeshStandardMaterial({ color: 0x2b5930, roughness: 0.82, flatShading: true, userData: { isFoliage: true, pbrKind: 'grass' } });
                const foliageTopMat = new THREE.MeshStandardMaterial({ color: 0x3b763f, roughness: 0.78, flatShading: true, userData: { isFoliage: true, pbrKind: 'grass' } });

                const trunkInst = new THREE.InstancedMesh(trunkGeo, trunkMat, trees.length);
                const crown1Inst = new THREE.InstancedMesh(crown1Geo, foliageMat, trees.length);
                const crown2Inst = new THREE.InstancedMesh(crown2Geo, foliageTopMat, trees.length);
                if (this.quality === 'ultra') {
                    crown1Inst.castShadow = true;
                }

                for (let i = 0; i < trees.length; i++) {
                    const t = trees[i];
                    dummy.rotation.set(0, (t.x * 0.17 + t.z * 0.23) % (Math.PI * 2), 0);
                    dummy.scale.set(t.s, t.s, t.s);

                    dummy.position.set(t.x, t.y + 1.4 * t.s, t.z);
                    dummy.updateMatrix();
                    trunkInst.setMatrixAt(i, dummy.matrix);

                    dummy.position.set(t.x, t.y + 4.2 * t.s, t.z);
                    dummy.updateMatrix();
                    crown1Inst.setMatrixAt(i, dummy.matrix);

                    dummy.position.set(t.x, t.y + 6.3 * t.s, t.z);
                    dummy.updateMatrix();
                    crown2Inst.setMatrixAt(i, dummy.matrix);
                }

                trunkInst.instanceMatrix.needsUpdate = true;
                crown1Inst.instanceMatrix.needsUpdate = true;
                crown2Inst.instanceMatrix.needsUpdate = true;
                this.worldGroup.add(trunkInst, crown1Inst, crown2Inst);
            }

            // 2. All Palm Trees batched into ONLY 3 GPU InstancedMesh draw calls
            const palms = this._pendingPalms;
            if (palms.length > 0) {
                const seg1Geo = new THREE.CylinderGeometry(0.24, 0.34, 3.4, 7);
                const seg2Geo = new THREE.CylinderGeometry(0.18, 0.24, 3.6, 7);
                const frondGeo = new THREE.BoxGeometry(0.72, 0.08, 3.3);

                const trunkMat = new THREE.MeshStandardMaterial({ color: 0x826344, roughness: 0.9, userData: { pbrKind: 'wood' } });
                const frondMat = new THREE.MeshStandardMaterial({ color: 0x3f7f38, roughness: 0.74, userData: { isFoliage: true, pbrKind: 'grass' } });

                const seg1Inst = new THREE.InstancedMesh(seg1Geo, trunkMat, palms.length);
                const seg2Inst = new THREE.InstancedMesh(seg2Geo, trunkMat, palms.length);
                const frondInst = new THREE.InstancedMesh(frondGeo, frondMat, palms.length * 6);
                if (this.quality === 'ultra') {
                    frondInst.castShadow = true;
                }

                const parentObj = new THREE.Object3D();
                const childObj = new THREE.Object3D();
                parentObj.add(childObj);

                let fIdx = 0;
                for (let i = 0; i < palms.length; i++) {
                    const p = palms[i];
                    parentObj.position.set(p.x, p.y, p.z);
                    parentObj.rotation.set(0, p.rotY, 0);
                    parentObj.scale.set(p.s, p.s, p.s);
                    parentObj.updateMatrixWorld(true);

                    childObj.position.set(0, 1.65, 0);
                    childObj.rotation.set(0, 0, 0.08);
                    childObj.scale.set(1, 1, 1);
                    childObj.updateMatrixWorld(true);
                    seg1Inst.setMatrixAt(i, childObj.matrixWorld);

                    childObj.position.set(-0.32, 4.8, 0);
                    childObj.rotation.set(0, 0, 0.14);
                    childObj.updateMatrixWorld(true);
                    seg2Inst.setMatrixAt(i, childObj.matrixWorld);

                    for (let k = 0; k < 6; k++) {
                        const ang = (k / 6) * Math.PI * 2;
                        childObj.position.set(-0.56 + Math.sin(ang) * 1.45, 6.25, Math.cos(ang) * 1.45);
                        childObj.rotation.set(0.34, ang, 0, 'YXZ');
                        childObj.updateMatrixWorld(true);
                        frondInst.setMatrixAt(fIdx++, childObj.matrixWorld);
                    }
                }

                seg1Inst.instanceMatrix.needsUpdate = true;
                seg2Inst.instanceMatrix.needsUpdate = true;
                frondInst.instanceMatrix.needsUpdate = true;
                this.worldGroup.add(seg1Inst, seg2Inst, frondInst);
            }
        }

        addHill(x, z, radius, height, colorHex, withRock) {
            const THREE = this.THREE;
            const mat = withRock
                ? new THREE.MeshStandardMaterial({
                      map: this.textures.rockCliff(),
                      color: colorHex || 0x8a9299,
                      roughness: 0.92,
                      flatShading: true,
                  })
                : new THREE.MeshStandardMaterial({
                      color: colorHex || 0x3b6637,
                      roughness: 0.94,
                      flatShading: true,
                  });
            const geo = new THREE.ConeGeometry(radius, height, 9, 2);
            // Slightly organic peak modulation
            const posAttr = geo.attributes.position;
            const rand = mulberry32(Math.abs(Math.round(x * 13 + z * 29)) + 7);
            for (let i = 0; i < posAttr.count; i++) {
                const py = posAttr.getY(i);
                if (py > -height * 0.45 && py < height * 0.45) {
                    posAttr.setX(i, posAttr.getX(i) * (0.85 + rand() * 0.3));
                    posAttr.setZ(i, posAttr.getZ(i) * (0.85 + rand() * 0.3));
                }
            }
            geo.computeVertexNormals();
            const mesh = new THREE.Mesh(geo, mat);
            mesh.position.set(x, height * 0.48, z);
            mesh.castShadow = radius < 36;
            mesh.receiveShadow = true;
            this.worldGroup.add(mesh);

            // Optional snow cap on tall alpine peaks
            if (withRock && height >= 68) {
                const snow = new THREE.Mesh(
                    new THREE.ConeGeometry(radius * 0.34, height * 0.34, 9),
                    new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.72, flatShading: true })
                );
                snow.position.set(x, height * 0.81, z);
                this.worldGroup.add(snow);
            }
            return mesh;
        }

        buildHelipadComplex(x, y, z, label, isElevated) {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();
            const px = x || 0;
            const py = y || 0;
            const pz = z || 0;

            const apron = new THREE.Mesh(
                new THREE.CylinderGeometry(5.6, 6.0, 0.14, 32),
                new THREE.MeshStandardMaterial({ color: 0x2c3440, roughness: 0.85 })
            );
            apron.position.set(px, py + 0.07, pz);
            apron.receiveShadow = true;
            this.worldGroup.add(apron);

            const padTop = new THREE.Mesh(
                new THREE.CylinderGeometry(4.2, 4.35, 0.16, 40),
                [
                    new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.78 }),
                    new THREE.MeshStandardMaterial({ map: this.textures.helipad(label || 'PAD 01'), roughness: 0.72, metalness: 0.08 }),
                    new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.9 }),
                ]
            );
            padTop.position.set(px, py + 0.14, pz);
            padTop.receiveShadow = true;
            this.worldGroup.add(padTop);

            for (let i = 0; i < 8; i++) {
                const ang = (i / 8) * Math.PI * 2 + Math.PI / 8;
                const lx = px + Math.cos(ang) * 4.55;
                const lz = pz + Math.sin(ang) * 4.55;

                const housing = new THREE.Mesh(
                    new THREE.CylinderGeometry(0.14, 0.18, 0.14, 8),
                    new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.5, metalness: 0.5 })
                );
                housing.position.set(lx, py + 0.18, lz);
                this.worldGroup.add(housing);

                const sprite = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: i % 2 === 0 ? 0xf59e0b : 0x22c55e,
                        transparent: true,
                        opacity: 0.85,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                sprite.position.set(lx, py + 0.36, lz);
                sprite.scale.set(0.85, 0.85, 1);
                this.worldGroup.add(sprite);
                this.padBeacons.push({ sprite, phase: i * 0.75 });
            }

            if (isElevated) {
                this.landingPads.push({
                    x: px,
                    y: py + 0.22,
                    z: pz,
                    radius: 4.5,
                    label: label || 'HELIPAD',
                });
            }
        }

        addAnimatedWaterSurface(x, y, z, width, length, variant, rx, ry, speedX, speedY) {
            const THREE = this.THREE;
            if (this.planarWater) {
                const mesh = this.planarWater.createWaterMesh(
                    x,
                    y,
                    z,
                    width,
                    length,
                    variant,
                    rx,
                    ry,
                    speedX || 0.06,
                    speedY || 0.04,
                    this.skyUniforms
                );
                this.worldGroup.add(mesh);
                return mesh;
            }

            const baseTex = this.textures.water(variant, rx, ry);
            const tex = baseTex.clone();
            tex.needsUpdate = true;
            tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
            tex.repeat.set(rx, ry);

            const mat = new THREE.MeshStandardMaterial({
                map: tex,
                roughness: 0.14,
                metalness: 0.42,
                color: variant === 'ocean' ? 0x9be2ff : 0xb2ecf7,
                polygonOffset: true,
                polygonOffsetFactor: -2,
                polygonOffsetUnits: -2,
            });
            const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, length), mat);
            mesh.rotation.x = -Math.PI / 2;
            mesh.position.set(x, y, z);
            mesh.receiveShadow = true;
            this.worldGroup.add(mesh);

            this.waterTextures.push({ tex, sx: speedX || 0.08, sy: speedY || 0.04 });
            return mesh;
        }

        addFountain(x, z) {
            const THREE = this.THREE;
            const basin = new THREE.Mesh(
                new THREE.CylinderGeometry(4.4, 4.8, 0.85, 24),
                new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.65 })
            );
            basin.position.set(x, 0.45, z);
            basin.castShadow = true;
            basin.receiveShadow = true;
            this.worldGroup.add(basin);

            const pool = new THREE.Mesh(
                new THREE.CircleGeometry(4.0, 24),
                new THREE.MeshStandardMaterial({ color: 0x38bdf8, roughness: 0.12, metalness: 0.45 })
            );
            pool.rotation.x = -Math.PI / 2;
            pool.position.set(x, 0.89, z);
            this.worldGroup.add(pool);

            const nozzle = new THREE.Mesh(
                new THREE.CylinderGeometry(0.45, 0.8, 1.1, 12),
                new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.5 })
            );
            nozzle.position.set(x, 1.0, z);
            this.worldGroup.add(nozzle);

            // Animated water jet droplets
            const count = 36;
            const positions = new Float32Array(count * 3);
            const phases = [];
            for (let i = 0; i < count; i++) {
                phases.push({
                    t: i / count,
                    ang: (i / count) * Math.PI * 2 * 3,
                    spread: 1.0 + (i % 4) * 0.45,
                });
                positions[i * 3] = x;
                positions[i * 3 + 1] = 1.6;
                positions[i * 3 + 2] = z;
            }
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
            const mat = new THREE.PointsMaterial({
                color: 0xe0f2fe,
                size: 0.55,
                transparent: true,
                opacity: 0.85,
                map: this.textures.softGlow(),
                depthWrite: false,
            });
            const pts = new THREE.Points(geo, mat);
            this.worldGroup.add(pts);
            this.fountains.push({ x, z, pts, phases });
        }

        buildDetailedCar(colorHex) {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();
            const car = new THREE.Group();

            const paintMat = new THREE.MeshStandardMaterial({ color: colorHex, roughness: 0.22, metalness: 0.65 });
            const glassMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.12, metalness: 0.85 });
            const tireMat = new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.9 });

            const chassis = new THREE.Mesh(new THREE.BoxGeometry(2.05, 0.68, 4.45), paintMat);
            chassis.position.y = 0.56;
            chassis.castShadow = true;
            chassis.receiveShadow = true;
            car.add(chassis);

            const cabin = new THREE.Mesh(new THREE.BoxGeometry(1.72, 0.58, 2.25), glassMat);
            cabin.position.set(0, 1.12, -0.15);
            cabin.castShadow = true;
            car.add(cabin);

            const roof = new THREE.Mesh(new THREE.BoxGeometry(1.66, 0.08, 1.85), paintMat);
            roof.position.set(0, 1.43, -0.15);
            car.add(roof);

            [
                [-1.02, 0.34, 1.32],
                [1.02, 0.34, 1.32],
                [-1.02, 0.34, -1.32],
                [1.02, 0.34, -1.32],
            ].forEach(([wx, wy, wz]) => {
                const wheel = new THREE.Mesh(new THREE.CylinderGeometry(0.34, 0.34, 0.26, 12), tireMat);
                wheel.rotation.z = Math.PI / 2;
                wheel.position.set(wx, wy, wz);
                car.add(wheel);
            });

            [-0.68, 0.68].forEach((lx) => {
                const hl = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.16, 0.08), new THREE.MeshBasicMaterial({ color: 0xfff8dc }));
                hl.position.set(lx, 0.62, 2.24);
                car.add(hl);

                const tl = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.16, 0.08), new THREE.MeshBasicMaterial({ color: 0xef4444 }));
                tl.position.set(lx, 0.64, -2.24);
                car.add(tl);

                const hlGlow = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: 0xfff3c4,
                        transparent: true,
                        opacity: 0.45,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                hlGlow.position.set(lx, 0.62, 2.42);
                hlGlow.scale.set(1.2, 0.9, 1);
                car.add(hlGlow);
                this.lampSprites.push(hlGlow);
            });

            return car;
        }

        buildDetailedBoat(isCargo) {
            const THREE = this.THREE;
            const boat = new THREE.Group();
            const hullMat = new THREE.MeshStandardMaterial({
                color: isCargo ? 0x991b1b : 0xf8fafc,
                roughness: 0.42,
                metalness: 0.3,
            });
            const deckMat = new THREE.MeshStandardMaterial({ color: isCargo ? 0x334155 : 0x0284c7, roughness: 0.65 });
            const whiteMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.38 });
            const glassMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.1, metalness: 0.9 });

            if (isCargo) {
                const hull = new THREE.Mesh(new THREE.BoxGeometry(8.5, 3.2, 28), hullMat);
                hull.position.y = 1.2;
                hull.castShadow = true;
                boat.add(hull);

                const bow = new THREE.Mesh(new THREE.ConeGeometry(5.6, 7.5, 4), hullMat);
                bow.rotation.x = Math.PI / 2;
                bow.rotation.y = Math.PI / 4;
                bow.scale.set(1.0, 1.0, 0.48);
                bow.position.set(0, 1.4, 17.5);
                boat.add(bow);

                // Ship superstructure bridge at rear
                const bridge = new THREE.Mesh(new THREE.BoxGeometry(7.2, 6.2, 5.2), whiteMat);
                bridge.position.set(0, 5.5, -9.2);
                bridge.castShadow = true;
                boat.add(bridge);

                const bridgeGlass = new THREE.Mesh(new THREE.BoxGeometry(6.8, 1.2, 5.4), glassMat);
                bridgeGlass.position.set(0, 7.4, -9.2);
                boat.add(bridgeGlass);

                // Stacked colorful cargo containers on deck
                const contCols = [0xef4444, 0x2563eb, 0xf59e0b, 0x10b981];
                for (let row = 0; row < 3; row++) {
                    for (let side = -1; side <= 1; side += 2) {
                        const cMat = new THREE.MeshStandardMaterial({
                            map: this.textures.container(contCols[(row + (side > 0 ? 1 : 0)) % contCols.length]),
                            roughness: 0.55,
                            metalness: 0.35,
                        });
                        const box = new THREE.Mesh(new THREE.BoxGeometry(2.9, 2.6, 5.6), cMat);
                        box.position.set(side * 1.8, 4.1, -2.5 + row * 6.2);
                        box.castShadow = true;
                        boat.add(box);
                    }
                }
            } else {
                const hull = new THREE.Mesh(new THREE.BoxGeometry(2.6, 1.0, 8.2), hullMat);
                hull.position.y = 0.45;
                hull.castShadow = true;
                boat.add(hull);

                const stripe = new THREE.Mesh(new THREE.BoxGeometry(2.68, 0.25, 8.22), deckMat);
                stripe.position.y = 0.72;
                boat.add(stripe);

                const cabin = new THREE.Mesh(new THREE.BoxGeometry(1.9, 1.35, 3.0), whiteMat);
                cabin.position.set(0, 1.5, -0.6);
                cabin.castShadow = true;
                boat.add(cabin);

                const wind = new THREE.Mesh(new THREE.BoxGeometry(1.94, 0.55, 2.2), glassMat);
                wind.position.set(0, 1.72, -0.35);
                boat.add(wind);
            }

            // White foam wake behind vessel
            const wake = new THREE.Mesh(
                new THREE.PlaneGeometry(isCargo ? 7.2 : 2.2, isCargo ? 18 : 9),
                new THREE.MeshBasicMaterial({
                    color: 0xe0f2fe,
                    transparent: true,
                    opacity: 0.42,
                    depthWrite: false,
                })
            );
            wake.rotation.x = -Math.PI / 2;
            wake.position.set(0, 0.08, isCargo ? -23 : -8.5);
            boat.add(wake);

            return boat;
        }

        addGate(x, y, z, rotY, index, radius) {
            const THREE = this.THREE;
            const r = radius || 4.8;
            const gGroup = new THREE.Group();
            gGroup.position.set(x, y, z);
            gGroup.rotation.y = rotY;

            const frameMat = new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.35, metalness: 0.72 });
            const outerFrame = new THREE.Mesh(new THREE.TorusGeometry(r + 0.32, 0.24, 14, 42), frameMat);
            outerFrame.castShadow = true;
            gGroup.add(outerFrame);

            const ringMat = new THREE.MeshStandardMaterial({
                color: 0x38bdf8,
                emissive: 0x0284c7,
                emissiveIntensity: 0.75,
                roughness: 0.22,
                metalness: 0.15,
            });
            const torus = new THREE.Mesh(new THREE.TorusGeometry(r - 0.05, 0.16, 14, 42), ringMat);
            gGroup.add(torus);

            const innerHaloMat = new THREE.MeshBasicMaterial({
                color: 0x38bdf8,
                transparent: true,
                opacity: 0.08,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            gGroup.add(new THREE.Mesh(new THREE.RingGeometry(r - 0.85, r - 0.18, 36), innerHaloMat));

            const signMat = new THREE.MeshStandardMaterial({
                map: this.textures.gateSign(index + 1),
                roughness: 0.35,
                metalness: 0.2,
                emissive: 0x1e293b,
                emissiveIntensity: 0.35,
            });
            const signBoard = new THREE.Mesh(new THREE.BoxGeometry(3.2, 1.15, 0.26), signMat);
            signBoard.position.set(0, r + 1.05, 0);
            signBoard.castShadow = true;
            gGroup.add(signBoard);

            const legH = Math.max(0.5, y - r);
            if (legH > 0.5 && legH < 28) {
                const legMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.5, metalness: 0.6 });
                const baseMat = new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.85 });
                [-1, 1].forEach((side) => {
                    const lx = side * r * 0.72;
                    const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.26, legH, 10), legMat);
                    leg.position.set(lx, -r - legH / 2 + 0.5, 0);
                    leg.castShadow = true;
                    gGroup.add(leg);

                    const base = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.45, 1.1), baseMat);
                    base.position.set(lx, -y + 0.22, 0);
                    gGroup.add(base);
                });
            }

            this.worldGroup.add(gGroup);
            this.gates.push({
                index,
                pos: new THREE.Vector3(x, y, z),
                radius: r,
                mesh: torus,
                mat: ringMat,
                haloMat: innerHaloMat,
                passed: false,
            });
        }

        spawnGateBurst(pos) {
            const THREE = this.THREE;
            const count = 30;
            const positions = new Float32Array(count * 3);
            const velocities = [];
            for (let i = 0; i < count; i++) {
                positions[i * 3] = pos.x;
                positions[i * 3 + 1] = pos.y;
                positions[i * 3 + 2] = pos.z;
                const ang = (i / count) * Math.PI * 2 + Math.random() * 0.3;
                const spd = 6 + Math.random() * 11;
                velocities.push(new THREE.Vector3(Math.cos(ang) * spd, (Math.random() - 0.35) * 10, Math.sin(ang) * spd));
            }
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
            const mat = new THREE.PointsMaterial({
                color: 0x4ade80,
                size: 0.9,
                transparent: true,
                opacity: 1.0,
                map: this.textures.softGlow(),
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            });
            const points = new THREE.Points(geo, mat);
            this.worldGroup.add(points);
            this.burstParticles.push({ points, velocities, life: 0, maxLife: 0.9 });
        }

        addObstacleBox(x, y, z, w, h, d, color, emissive, customMat, skipCollider) {
            const THREE = this.THREE;
            const mat =
                customMat ||
                new THREE.MeshStandardMaterial({
                    color,
                    emissive: emissive || 0x000000,
                    emissiveIntensity: emissive ? 0.25 : 0,
                    roughness: 0.62,
                    metalness: 0.2,
                });
            const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat);
            mesh.position.set(x, y, z);
            mesh.castShadow = true;
            mesh.receiveShadow = true;
            this.worldGroup.add(mesh);

            if (!skipCollider) {
                this.colliders.push({
                    minX: x - w / 2 - 0.5,
                    maxX: x + w / 2 + 0.5,
                    minY: y - h / 2 - 0.4,
                    maxY: y + h / 2 + 0.4,
                    minZ: z - d / 2 - 0.5,
                    maxZ: z + d / 2 + 0.5,
                });
            }
            return mesh;
        }

        // =========================================================================
        // ARENA / LEVEL BUILDER DISPATCH
        // =========================================================================

        buildArena(arenaName) {
            const validKeys = LEVELS.map((l) => l.key);
            this.arena = validKeys.includes(arenaName) ? arenaName : 'training';
            this.simMode = this.arena === 'combat' ? 'combat' : this.arena === 'beginner' ? 'beginner' : 'training';
            if (this.simMode === 'training') {
                this.lastTrainingArena = this.arena;
            }

            if (this.worldGroup) {
                this.scene.remove(this.worldGroup);
            }
            this.worldGroup = new this.THREE.Group();
            this.gates = [];
            this.colliders = [];
            this.landingPads = [];
            this.movingCars = [];
            this.movingBoats = [];
            this.windTurbines = [];
            this.lighthouseBeams = [];
            this.waterTextures = [];
            this.waterStreams = [];
            if (this.planarWater) {
                this.planarWater.clear();
            }
            this.fountains = [];
            this.combatTargets = [];
            this.explosions = [];
            this.smokePuffs = [];
            this.droppedBombs = [];
            this.livingBirds = [];
            this.beginnerBeaconGroup = null;
            this.landingGuideRing = null;
            this.windsockPivot = null;
            this.buildingMaterials = [];
            this.lampSprites = [];
            this.aviationLights = [];
            this.padBeacons = [];
            this.burstParticles = [];
            this.beaconMesh = null;
            this._pendingTrees = [];
            this._pendingPalms = [];
            this._lastShadowSnapX = 99999;
            this._lastShadowSnapZ = 99999;
            this._shadowFrameSkip = 0;

            if (this.arena === 'beginner') {
                this.buildBeginnerAcademyArena();
            } else if (this.arena === 'training') {
                this.buildTrainingCourse();
            } else if (this.arena === 'city') {
                this.buildCityMonasArena();
            } else if (this.arena === 'coastal') {
                this.buildCoastalLighthouseArena();
            } else if (this.arena === 'gegana') {
                this.buildMakoGeganaArena();
            } else if (this.arena === 'combat') {
                this.buildCombatArena();
            } else {
                this.buildMountainValleyArena();
            }

            if (this.arena !== 'combat') {
                this.buildLivingBirds();
            }

            this.commitInstancedFoliage();
            if (window.DroneSimCinematicFx && this.pbrLib && this.quality === 'ultra') {
                window.DroneSimCinematicFx.enhanceGroupWithPbr(this.worldGroup, this.pbrLib, this.sssUniforms);
            }
            this.scene.add(this.worldGroup);
            if (this.renderer && this.renderer.shadowMap) {
                this.renderer.shadowMap.needsUpdate = true;
            }
            this.applyAtmosphere(this.timeOfDay);
        }

        // =========================================================================
        // MODE PEMULA: AKADEMI PILOT DASAR (7 TAHAP INTERAKTIF + 3 GERBANG LEBAR)
        // =========================================================================
        buildBeginnerAcademyArena() {
            const THREE = this.THREE;
            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(960, 960),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('training'), roughness: 0.94 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains(1.05);
            this.buildHelipadComplex(0, 0, 0, 'ACADEMY H', false);

            // Access road & animated windsock for wind visual reference
            const accessRoad = new THREE.Mesh(
                new THREE.PlaneGeometry(9.5, 130),
                new THREE.MeshStandardMaterial({
                    map: this.textures.asphalt(11),
                    roughness: 0.84,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            accessRoad.rotation.x = -Math.PI / 2;
            accessRoad.position.set(0, 0.08, 70);
            accessRoad.receiveShadow = true;
            this.worldGroup.add(accessRoad);

            const sockPole = new THREE.Mesh(
                new THREE.CylinderGeometry(0.08, 0.11, 5.5, 8),
                new THREE.MeshStandardMaterial({ color: 0xe2e8f0, metalness: 0.6, roughness: 0.4 })
            );
            sockPole.position.set(-11, 2.75, -5);
            sockPole.castShadow = true;
            this.worldGroup.add(sockPole);
            this.windsockPivot = new THREE.Group();
            this.windsockPivot.position.set(-11, 5.3, -5);
            const sockCone = new THREE.Mesh(
                new THREE.CylinderGeometry(0.14, 0.34, 2.4, 12, 1, true),
                new THREE.MeshStandardMaterial({ map: this.textures.lighthouseStripe(), roughness: 0.7, side: THREE.DoubleSide })
            );
            sockCone.rotation.z = -Math.PI / 2;
            sockCone.position.set(1.25, 0, 0);
            this.windsockPivot.add(sockCone);
            this.worldGroup.add(this.windsockPivot);

            // Scenic Academy Hangar & Pond (well clear of beginner flight zone!)
            const hangarWall = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.65, metalness: 0.35 });
            this.addObstacleBox(34, 3.2, 16, 14, 6.4, 18, 0x334155, 0, hangarWall);

            const shore = new THREE.Mesh(
                new THREE.CircleGeometry(20, 32),
                new THREE.MeshStandardMaterial({
                    map: this.textures.sand(3),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            shore.rotation.x = -Math.PI / 2;
            shore.position.set(-62, 0.06, -18);
            this.worldGroup.add(shore);
            const pond = this.addAnimatedWaterSurface(-62, 0.14, -18, 34, 34, 'lake', 4, 4, 0.04, 0.03);
            pond.geometry.dispose();
            pond.geometry = new THREE.CircleGeometry(17.5, 32);

            // 3 Friendly Wide Beginner Gates (used in Step 6: Manuver Gabungan!)
            const beginnerGates = [
                [0, 6.2, -32, 0, 6.6],
                [16, 7.2, -56, -0.45, 6.6],
                [-4, 6.5, -80, 0.35, 6.6],
            ];
            beginnerGates.forEach((g, idx) => this.addGate(g[0], g[1], g[2], g[3], idx, g[4]));

            // Lush perimeter pine trees framing the open Academy lawn
            const rand = mulberry32(3141);
            for (let i = 0; i < 64; i++) {
                const tx = (rand() - 0.5) * 260;
                const tz = -150 + rand() * 230;
                if (Math.hypot(tx, tz) < 42 || (Math.abs(tx) < 34 && tz < 10 && tz > -96)) continue;
                if (Math.hypot(tx + 62, tz + 18) < 24) continue;
                this.addTree(tx, tz, 0.9 + rand() * 0.9);
            }

            this.buildBeginnerBeacon();
            this.updateGateVisuals();
        }

        // =========================================================================
        // LEVEL 1: SIRKUIT TAMAN, DANAU KECIL, HANGGAR & WINDSOCK
        // =========================================================================
        buildTrainingCourse() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(960, 960),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('training'), roughness: 0.94 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains(1.0);
            this.buildHelipadComplex(0, 0, 0, 'PAD 01', false);

            // Access road behind Helipad
            const accessRoad = new THREE.Mesh(
                new THREE.PlaneGeometry(9.5, 145),
                new THREE.MeshStandardMaterial({
                    map: this.textures.asphalt(12),
                    roughness: 0.84,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            accessRoad.rotation.x = -Math.PI / 2;
            accessRoad.position.set(0, 0.08, 78);
            accessRoad.receiveShadow = true;
            this.worldGroup.add(accessRoad);

            // Animated Windsock Pole near Helipad
            const sockPole = new THREE.Mesh(
                new THREE.CylinderGeometry(0.08, 0.11, 5.5, 8),
                new THREE.MeshStandardMaterial({ color: 0xe2e8f0, metalness: 0.6, roughness: 0.4 })
            );
            sockPole.position.set(-10.5, 2.75, -5.5);
            sockPole.castShadow = true;
            this.worldGroup.add(sockPole);

            this.windsockPivot = new THREE.Group();
            this.windsockPivot.position.set(-10.5, 5.3, -5.5);
            const sockMat = new THREE.MeshStandardMaterial({
                map: this.textures.lighthouseStripe(),
                roughness: 0.7,
                side: THREE.DoubleSide,
            });
            const sockCone = new THREE.Mesh(new THREE.CylinderGeometry(0.14, 0.34, 2.4, 12, 1, true), sockMat);
            sockCone.rotation.z = -Math.PI / 2;
            sockCone.position.set(1.25, 0, 0);
            this.windsockPivot.add(sockCone);
            this.worldGroup.add(this.windsockPivot);

            // Drone Command Hangar + Radar Dome on East Apron
            const hangarWall = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.65, metalness: 0.35 });
            const hangarRoof = new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.45, metalness: 0.55 });
            this.addObstacleBox(26, 3.2, 14, 14, 6.4, 18, 0x334155, 0, hangarWall);
            const roofArch = new THREE.Mesh(new THREE.CylinderGeometry(7.1, 7.1, 18.2, 16, 1, false, 0, Math.PI), hangarRoof);
            roofArch.rotation.z = Math.PI / 2;
            roofArch.rotation.y = Math.PI / 2;
            roofArch.position.set(26, 6.3, 14);
            roofArch.castShadow = true;
            this.worldGroup.add(roofArch);

            const hangarDoor = new THREE.Mesh(
                new THREE.PlaneGeometry(9.5, 5.2),
                new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.9 })
            );
            hangarDoor.position.set(26, 2.7, 4.95);
            hangarDoor.rotation.y = Math.PI;
            this.worldGroup.add(hangarDoor);

            // Geodesic Radar Dome next to Hangar
            this.addObstacleBox(40, 4, 16, 4.8, 8, 4.8, 0x64748b);
            const radarDome = new THREE.Mesh(
                new THREE.IcosahedronGeometry(3.2, 1),
                new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.35, metalness: 0.1 })
            );
            radarDome.position.set(40, 10.2, 16);
            radarDome.castShadow = true;
            this.worldGroup.add(radarDome);

            // Scenic Training Pond with sandy shore & wooden jetty on the West side
            const shore = new THREE.Mesh(
                new THREE.CircleGeometry(21.5, 32),
                new THREE.MeshStandardMaterial({
                    map: this.textures.sand(3),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            shore.rotation.x = -Math.PI / 2;
            shore.position.set(-64, 0.06, -16);
            this.worldGroup.add(shore);

            const pond = this.addAnimatedWaterSurface(-64, 0.14, -16, 36, 36, 'lake', 4, 4, 0.04, 0.03);
            pond.geometry.dispose();
            pond.geometry = new THREE.CircleGeometry(18.5, 32);

            const jetty = new THREE.Mesh(
                new THREE.BoxGeometry(3.4, 0.25, 11),
                new THREE.MeshStandardMaterial({ map: this.textures.woodDeck(1, 4), roughness: 0.88 })
            );
            jetty.position.set(-49, 0.35, -16);
            jetty.rotation.y = Math.PI / 2;
            jetty.castShadow = true;
            this.worldGroup.add(jetty);

            // 10-Gate Progressive Loop
            const layout = [
                [0, 6.5, -26, 0, 5.4],
                [12, 9.0, -56, -0.35, 5.2],
                [38, 12.5, -78, -0.95, 5.0],
                [66, 8.5, -62, -1.65, 5.0],
                [72, 16.0, -24, Math.PI, 4.8],
                [54, 11.0, 18, Math.PI + 0.5, 4.8],
                [24, 7.5, 44, Math.PI + 1.15, 5.0],
                [-16, 13.5, 46, Math.PI + 1.65, 5.0],
                [-44, 9.5, 16, Math.PI + 2.55, 5.0],
                [-26, 6.5, -12, -0.65, 5.4],
            ];
            layout.forEach((g, idx) => this.addGate(g[0], g[1], g[2], g[3], idx, g[4]));

            // Slalom pylons
            for (let i = 0; i < 6; i++) {
                const px = -18 - i * 11;
                const pz = -42 - (i % 2) * 14;
                this.addObstacleBox(px, 8, pz, 1.4, 16, 1.4, i % 2 === 0 ? 0xf59e0b : 0xe2e8f0);
                const cap = new THREE.Mesh(new THREE.SphereGeometry(0.45, 10, 10), new THREE.MeshBasicMaterial({ color: 0xf43f5e }));
                cap.position.set(px, 16.4, pz);
                this.worldGroup.add(cap);
            }

            // Glass Observation Towers
            [
                { x: 36, z: -22, w: 7, h: 28, d: 7, v: 0 },
                { x: -36, z: -54, w: 9, h: 22, d: 9, v: 1 },
            ].forEach((ts) => {
                const fac = this.textures.buildingFacade(ts.v);
                const mat = new THREE.MeshStandardMaterial({
                    map: fac.map,
                    emissiveMap: fac.emissiveMap,
                    emissive: 0xffffff,
                    emissiveIntensity: 0.15,
                    roughness: 0.32,
                    metalness: 0.48,
                });
                this.buildingMaterials.push(mat);
                this.addObstacleBox(ts.x, ts.h / 2, ts.z, ts.w, ts.h, ts.d, 0xffffff, 0, mat);

                const mast = new THREE.Mesh(
                    new THREE.CylinderGeometry(0.12, 0.2, 6, 8),
                    new THREE.MeshStandardMaterial({ color: 0x94a3b8, metalness: 0.8, roughness: 0.3 })
                );
                mast.position.set(ts.x, ts.h + 3, ts.z);
                this.worldGroup.add(mast);

                const avLight = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: 0xf43f5e,
                        transparent: true,
                        opacity: 0.9,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                avLight.position.set(ts.x, ts.h + 6.2, ts.z);
                avLight.scale.set(2.2, 2.2, 1);
                this.worldGroup.add(avLight);
                this.aviationLights.push({ sprite: avLight, phase: ts.x * 0.1 });
            });

            // Rolling outer scenic green hills + perimeter pine grove
            const hillCoords = [
                [-145, -135, 58, 28],
                [145, -140, 66, 34],
                [168, 25, 54, 24],
                [-160, 48, 60, 26],
                [0, -185, 72, 32],
            ];
            hillCoords.forEach(([hx, hz, hr, hh]) => this.addHill(hx, hz, hr, hh, 0x3b6938, false));

            const rand = mulberry32(2048);
            for (let i = 0; i < 68; i++) {
                const ang = (i / 68) * Math.PI * 2 + (rand() - 0.5) * 0.18;
                const rad = 104 + rand() * 92;
                const tx = Math.cos(ang) * rad;
                const tz = Math.sin(ang) * rad - 10;
                if (Math.abs(tx) < 12 && tz > 8 && tz < 145) continue;
                this.addTree(tx, tz, 0.9 + rand() * 1.15);
            }

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.38, 0.65, 85, 16, 1, true),
                new THREE.MeshBasicMaterial({
                    color: 0x22c55e,
                    transparent: true,
                    opacity: 0.16,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                    blending: THREE.AdditiveBlending,
                })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        // =========================================================================
        // LEVEL 2: PATROLI KOTA MONAS, SUNGAI + JEMBATAN, AIR MANCUR & HELIPAD ATAP
        // =========================================================================
        buildCityMonasArena() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(960, 960),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('city'), roughness: 0.94 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains(0.85);
            this.buildHelipadComplex(0, 0, 0, 'CITY PAD', false);

            // Shimmering Urban River / Canal running East-West at z = -22
            this.addAnimatedWaterSurface(0, 0.05, -22, 520, 22, 'river', 28, 2, 0.16, 0.02);

            // River concrete embankments
            const bankMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.8 });
            [-11.6, 11.6].forEach((dz) => {
                const wall = new THREE.Mesh(new THREE.BoxGeometry(520, 0.9, 1.4), bankMat);
                wall.position.set(0, 0.42, -22 + dz);
                wall.receiveShadow = true;
                this.worldGroup.add(wall);
            });

            // Main North-South Boulevard + East-West Avenue
            const roadNS = new THREE.Mesh(
                new THREE.PlaneGeometry(20, 440),
                new THREE.MeshStandardMaterial({
                    map: this.textures.asphalt(24),
                    roughness: 0.82,
                    polygonOffset: true,
                    polygonOffsetFactor: -2,
                    polygonOffsetUnits: -2,
                })
            );
            roadNS.rotation.x = -Math.PI / 2;
            roadNS.position.set(0, 0.12, -80);
            roadNS.receiveShadow = true;

            const roadEW = new THREE.Mesh(
                new THREE.PlaneGeometry(20, 440),
                new THREE.MeshStandardMaterial({
                    map: this.textures.asphalt(24),
                    roughness: 0.82,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            roadEW.rotation.x = -Math.PI / 2;
            roadEW.rotation.z = Math.PI / 2;
            roadEW.position.set(0, 0.08, -80);
            roadEW.receiveShadow = true;
            this.worldGroup.add(roadNS, roadEW);

            // Reflective tactical drainage basin / rainwater pond for planar reflection in Combat Zone
            this.addAnimatedWaterSurface(-42, 0.14, -46, 32, 24, 'lake', 4, 4, 0.03, 0.02);

            // Iconic Arched City Bridge spanning the river at (0, 0, -22)
            const bridgeDeck = new THREE.Mesh(
                new THREE.BoxGeometry(22.4, 0.65, 25),
                new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.75 })
            );
            bridgeDeck.position.set(0, 0.45, -22);
            bridgeDeck.castShadow = true;
            bridgeDeck.receiveShadow = true;
            this.worldGroup.add(bridgeDeck);

            const archMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.3, metalness: 0.65 });
            [-10.4, 10.4].forEach((ax) => {
                const arch = new THREE.Mesh(new THREE.TorusGeometry(11.8, 0.48, 12, 28, Math.PI), archMat);
                arch.rotation.y = Math.PI / 2;
                arch.position.set(ax, 0.6, -22);
                arch.castShadow = true;
                this.worldGroup.add(arch);

                // Vertical bridge hanger cables
                for (let dz = -8; dz <= 8; dz += 4) {
                    const cableH = Math.sqrt(Math.max(1, 11.8 * 11.8 - dz * dz));
                    const hanger = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, cableH, 6), archMat);
                    hanger.position.set(ax, 0.6 + cableH / 2, -22 + dz);
                    this.worldGroup.add(hanger);
                }
            });

            // Monas Grand Landscaped Park Plaza + 4 Animated Fountains
            const parkOuter = new THREE.Mesh(
                new THREE.CircleGeometry(33, 40),
                new THREE.MeshStandardMaterial({
                    color: 0x4b7444,
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -3,
                    polygonOffsetUnits: -3,
                })
            );
            parkOuter.rotation.x = -Math.PI / 2;
            parkOuter.position.set(0, 0.16, -80);
            parkOuter.receiveShadow = true;
            this.worldGroup.add(parkOuter);

            const plaza = new THREE.Mesh(
                new THREE.BoxGeometry(36, 0.28, 36),
                new THREE.MeshStandardMaterial({ color: 0xa1a8b3, roughness: 0.78 })
            );
            plaza.position.set(0, 0.14, -80);
            plaza.receiveShadow = true;
            this.worldGroup.add(plaza);

            [
                [-14, -66],
                [14, -66],
                [-14, -94],
                [14, -94],
            ].forEach(([fx, fz]) => this.addFountain(fx, fz));

            // Detailed Multi-Part Tugu Monas
            const marbleMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.35, metalness: 0.12 });
            const graniteMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.58, metalness: 0.18 });
            this.addObstacleBox(0, 2.2, -80, 20, 4.4, 20, 0x64748b, 0, graniteMat);

            const cawan = new THREE.Mesh(new THREE.CylinderGeometry(8.8, 5.2, 4.5, 4), marbleMat);
            cawan.rotation.y = Math.PI / 4;
            cawan.position.set(0, 6.6, -80);
            cawan.castShadow = true;
            this.worldGroup.add(cawan);

            this.addObstacleBox(0, 30, -80, 4.4, 45, 4.4, 0xf8fafc, 0, marbleMat);

            const crown = new THREE.Mesh(new THREE.BoxGeometry(6.6, 1.8, 6.6), graniteMat);
            crown.position.set(0, 52.8, -80);
            crown.castShadow = true;
            this.worldGroup.add(crown);

            const goldMat = new THREE.MeshStandardMaterial({
                color: 0xfbbf24,
                emissive: 0xd97706,
                emissiveIntensity: 0.95,
                roughness: 0.16,
                metalness: 0.92,
            });
            const flameBase = new THREE.Mesh(new THREE.SphereGeometry(2.1, 14, 12), goldMat);
            flameBase.scale.set(1.0, 1.35, 1.0);
            flameBase.position.set(0, 55.2, -80);
            this.worldGroup.add(flameBase);

            const flameTip = new THREE.Mesh(new THREE.ConeGeometry(2.05, 6.6, 12), goldMat);
            flameTip.position.set(0, 58.6, -80);
            this.worldGroup.add(flameTip);

            const flameGlow = new THREE.Sprite(
                new THREE.SpriteMaterial({
                    map: glowTex,
                    color: 0xfbbf24,
                    transparent: true,
                    opacity: 0.65,
                    blending: THREE.AdditiveBlending,
                    depthWrite: false,
                })
            );
            flameGlow.position.set(0, 57.5, -80);
            flameGlow.scale.set(14, 14, 1);
            this.worldGroup.add(flameGlow);

            // Architectural Skyscrapers (Stepped Towers, Rooftop Helipad, & LED Billboards)
            const buildings = [
                { x: -46, z: -48, w: 22, h: 42, d: 22, stepped: true, billboard: 0 },
                { x: 46, z: -48, w: 24, h: 44, d: 22, rooftopHelipad: true, billboard: 1 },
                { x: -52, z: -118, w: 26, h: 66, d: 24, stepped: true },
                { x: 52, z: -118, w: 22, h: 50, d: 26 },
                { x: -95, z: -78, w: 28, h: 38, d: 28, stepped: true },
                { x: 95, z: -78, w: 28, h: 60, d: 26 },
                { x: -48, z: 26, w: 24, h: 34, d: 20 },
                { x: 50, z: 28, w: 22, h: 40, d: 22, stepped: true },
                { x: 0, z: -156, w: 36, h: 48, d: 20 },
                { x: -95, z: -145, w: 24, h: 56, d: 24 },
                { x: 95, z: -145, w: 26, h: 44, d: 24 },
            ];

            const roofMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.85, metalness: 0.15 });
            buildings.forEach((b, i) => {
                const fac = this.textures.buildingFacade(i % 3);
                const wallMat = new THREE.MeshStandardMaterial({
                    map: fac.map,
                    emissiveMap: fac.emissiveMap,
                    emissive: 0xffffff,
                    emissiveIntensity: 0.1,
                    roughness: 0.24,
                    metalness: 0.62,
                });
                this.buildingMaterials.push(wallMat);

                this.addObstacleBox(b.x, b.h / 2, b.z, b.w, b.h, b.d, 0xffffff, 0, [
                    wallMat,
                    wallMat,
                    roofMat,
                    roofMat,
                    wallMat,
                    wallMat,
                ]);

                if (b.rooftopHelipad) {
                    // Elevated Rooftop Helipad H (you can literally land on it!)
                    this.buildHelipadComplex(b.x, b.h, b.z, 'ROOF H', true);
                } else if (b.stepped) {
                    // Stepped upper tower crown
                    const uh = 14;
                    this.addObstacleBox(b.x, b.h + uh / 2, b.z, b.w * 0.62, uh, b.d * 0.62, 0xffffff, 0, [
                        wallMat,
                        wallMat,
                        roofMat,
                        roofMat,
                        wallMat,
                        wallMat,
                    ]);
                    const spire = new THREE.Mesh(
                        new THREE.CylinderGeometry(0.14, 0.26, 9, 8),
                        new THREE.MeshStandardMaterial({ color: 0x94a3b8, metalness: 0.8, roughness: 0.3 })
                    );
                    spire.position.set(b.x, b.h + uh + 4.5, b.z);
                    this.worldGroup.add(spire);
                } else {
                    const penthouse = new THREE.Mesh(new THREE.BoxGeometry(b.w * 0.42, 3.2, b.d * 0.42), roofMat);
                    penthouse.position.set(b.x, b.h + 1.6, b.z);
                    this.worldGroup.add(penthouse);
                }

                // Glowing LED Videotron Billboard facing avenue
                if (typeof b.billboard === 'number') {
                    const bbMat = new THREE.MeshStandardMaterial({
                        map: this.textures.billboard(b.billboard),
                        emissiveMap: this.textures.billboard(b.billboard),
                        emissive: 0xffffff,
                        emissiveIntensity: 0.65,
                        roughness: 0.2,
                    });
                    const sideSign = b.x < 0 ? 1 : -1;
                    const bb = new THREE.Mesh(new THREE.PlaneGeometry(14, 7), bbMat);
                    bb.position.set(b.x + sideSign * (b.w / 2 + 0.25), b.h * 0.56, b.z);
                    bb.rotation.y = sideSign > 0 ? Math.PI / 2 : -Math.PI / 2;
                    this.worldGroup.add(bb);
                }

                const topY = b.rooftopHelipad ? b.h + 1 : b.stepped ? b.h + 23.2 : b.h + 5.0;
                const avLight = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: 0xf43f5e,
                        transparent: true,
                        opacity: 0.92,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                avLight.position.set(b.x, topY, b.z);
                avLight.scale.set(2.6, 2.6, 1);
                this.worldGroup.add(avLight);
                this.aviationLights.push({ sprite: avLight, phase: i * 0.85 });
            });

            // Tall Red-White City Telecom Tower at (-92, 0, 12)
            const telecomMat = new THREE.MeshStandardMaterial({
                map: this.textures.lighthouseStripe(),
                roughness: 0.45,
                metalness: 0.5,
            });
            const telecom = new THREE.Mesh(new THREE.CylinderGeometry(0.6, 3.2, 66, 8), telecomMat);
            telecom.position.set(-92, 33, 12);
            telecom.castShadow = true;
            this.worldGroup.add(telecom);
            this.colliders.push({ minX: -95.5, maxX: -88.5, minY: 0, maxY: 67, minZ: 8.5, maxZ: 15.5 });

            // Boulevard Street Lamps & Palm Trees
            const poleMat = new THREE.MeshStandardMaterial({ color: 0x475569, metalness: 0.7, roughness: 0.35 });
            for (let z = -140; z <= 32; z += 28) {
                if (Math.abs(z + 80) < 24 || Math.abs(z + 22) < 15) continue;
                [-12.2, 12.2].forEach((lx) => {
                    const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.18, 7.5, 8), poleMat);
                    pole.position.set(lx, 3.75, z);
                    this.worldGroup.add(pole);

                    const glow = new THREE.Sprite(
                        new THREE.SpriteMaterial({
                            map: glowTex,
                            color: 0xffd28a,
                            transparent: true,
                            opacity: 0.5,
                            blending: THREE.AdditiveBlending,
                            depthWrite: false,
                        })
                    );
                    glow.position.set(lx - Math.sign(lx) * 0.7, 7.3, z);
                    glow.scale.set(3.2, 3.2, 1);
                    this.worldGroup.add(glow);
                    this.lampSprites.push(glow);
                });
                this.addPalmTree(-18.5, z + 10, 1.05);
                this.addPalmTree(18.5, z + 10, 1.05);
            }

            // Riverfront park palms
            for (let x = -110; x <= 110; x += 24) {
                if (Math.abs(x) < 18) continue;
                this.addPalmTree(x, -8.2, 1.0);
                this.addPalmTree(x, -36.5, 1.0);
            }

            // 8 Scenic City Patrol Gates (Bridge -> Monas Orbit -> Rooftop -> Boulevard)
            this.addGate(0, 11.5, -22, 0, 0, 5.5);
            this.addGate(26, 20, -64, -Math.PI / 3, 1, 5.5);
            this.addGate(32, 28, -96, -Math.PI / 2, 2, 5.5);
            this.addGate(0, 36, -124, Math.PI, 3, 5.5);
            this.addGate(-32, 26, -96, Math.PI / 2, 4, 5.5);
            this.addGate(-28, 18, -56, Math.PI / 2.6, 5, 5.5);
            this.addGate(-28, 12, -4, -0.7, 6, 5.5);
            this.addGate(28, 14, -4, 0.7, 7, 5.5);

            // 8 Multi-Part Moving Vehicles
            const carColors = [0x38bdf8, 0xf59e0b, 0xef4444, 0x22c55e, 0xe2e8f0, 0xa855f7, 0xf97316, 0x14b8a6];
            for (let i = 0; i < 8; i++) {
                const car = this.buildDetailedCar(carColors[i]);
                this.worldGroup.add(car);
                this.movingCars.push({
                    mesh: car,
                    axis: i % 2 === 0 ? 'z' : 'x',
                    lane: i % 2 === 0 ? (i < 4 ? 4.5 : -4.5) : i < 4 ? -75.5 : -84.5,
                    pos: -145 + i * 38,
                    y: 0.08,
                    speed: (i % 3 === 0 ? 12 : 16) * (i < 4 ? 1 : -1),
                });
            }

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.42, 0.72, 95, 16, 1, true),
                new THREE.MeshBasicMaterial({
                    color: 0xf59e0b,
                    transparent: true,
                    opacity: 0.16,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                    blending: THREE.AdditiveBlending,
                })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        // =========================================================================
        // LEVEL 3: TELUK PANTAI, DERMAGA, KONTAINER + CRANE & MERCUSUAR 360°
        // =========================================================================
        buildCoastalLighthouseArena() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            // Vast Animated Sparkling Ocean covering the bay & horizon
            this.addAnimatedWaterSurface(0, 0.0, -80, 1050, 1050, 'ocean', 44, 44, 0.07, 0.04);

            // Golden Sandy Coastal Beach & Tropical South Mainland
            const beachShore = new THREE.Mesh(
                new THREE.BoxGeometry(520, 0.55, 220),
                new THREE.MeshStandardMaterial({ map: this.textures.sand(18), roughness: 0.9 })
            );
            beachShore.position.set(0, 0.08, 102);
            beachShore.receiveShadow = true;
            this.worldGroup.add(beachShore);

            const inlandGrass = new THREE.Mesh(
                new THREE.BoxGeometry(520, 0.8, 175),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('training'), roughness: 0.94 })
            );
            inlandGrass.position.set(0, 0.12, 128);
            inlandGrass.receiveShadow = true;
            this.worldGroup.add(inlandGrass);

            // Coastal Concrete Helipad Quay at (0, 0, 0)
            const quay = new THREE.Mesh(
                new THREE.BoxGeometry(24, 0.9, 24),
                new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.8 })
            );
            quay.position.set(0, -0.35, 2);
            quay.receiveShadow = true;
            this.worldGroup.add(quay);
            this.buildHelipadComplex(0, 0, 0, 'BAY PAD', false);

            // Wooden Pier / Dermaga extending into the turquoise bay
            const pierDeck = new THREE.Mesh(
                new THREE.BoxGeometry(6.8, 0.42, 48),
                new THREE.MeshStandardMaterial({ map: this.textures.woodDeck(1, 10), roughness: 0.85 })
            );
            pierDeck.position.set(20, 1.35, -18);
            pierDeck.castShadow = true;
            pierDeck.receiveShadow = true;
            this.worldGroup.add(pierDeck);

            const pilingMat = new THREE.MeshStandardMaterial({ color: 0x4a3525, roughness: 0.92 });
            for (let z = -38; z <= 4; z += 7) {
                [-2.8, 2.8].forEach((dx) => {
                    const post = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.3, 3.6, 8), pilingMat);
                    post.position.set(20 + dx, 0.2, z);
                    this.worldGroup.add(post);
                });
            }

            // Container Port Wharf + Stacked Shipping Containers + Giant Gantry Crane (East Bay)
            const wharf = new THREE.Mesh(
                new THREE.BoxGeometry(66, 2.4, 46),
                new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.82 })
            );
            wharf.position.set(78, 0.6, -4);
            wharf.receiveShadow = true;
            this.worldGroup.add(wharf);

            const contCols = [0xdc2626, 0x2563eb, 0xf59e0b, 0x059669, 0x0284c7];
            for (let row = 0; row < 4; row++) {
                for (let col = 0; col < 2; col++) {
                    const levels = 1 + ((row + col) % 3);
                    for (let lv = 0; lv < levels; lv++) {
                        const cMat = new THREE.MeshStandardMaterial({
                            map: this.textures.container(contCols[(row * 2 + col + lv) % contCols.length]),
                            roughness: 0.52,
                            metalness: 0.35,
                        });
                        this.addObstacleBox(62 + row * 9.5, 3.1 + lv * 2.7, -14 + col * 11, 8.2, 2.6, 3.2, 0xffffff, 0, cMat);
                    }
                }
            }

            // Iconic Red-White Port Gantry Crane
            const craneMat = new THREE.MeshStandardMaterial({ color: 0xdc2626, roughness: 0.38, metalness: 0.58 });
            const craneWhite = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.4, metalness: 0.45 });
            this.addObstacleBox(52, 13.5, -24, 2.2, 25, 2.2, 0xdc2626, 0, craneMat);
            this.addObstacleBox(64, 13.5, -24, 2.2, 25, 2.2, 0xdc2626, 0, craneMat);
            this.addObstacleBox(52, 13.5, -14, 2.2, 25, 2.2, 0xdc2626, 0, craneMat);
            this.addObstacleBox(64, 13.5, -14, 2.2, 25, 2.2, 0xdc2626, 0, craneMat);
            // Crane overhead boom extending over sea
            this.addObstacleBox(50, 24.5, -19, 44, 2.2, 3.4, 0xf8fafc, 0, craneWhite);

            // ICONIC ROCKY ISLAND & STRIPED LIGHTHOUSE (MERCUSUAR) WITH 360° ROTATING BEAM
            const islandBase = new THREE.Mesh(
                new THREE.CylinderGeometry(18, 26, 6.5, 14),
                new THREE.MeshStandardMaterial({ map: this.textures.rockCliff(), roughness: 0.92, flatShading: true })
            );
            islandBase.position.set(-56, 2.5, -72);
            islandBase.castShadow = true;
            islandBase.receiveShadow = true;
            this.worldGroup.add(islandBase);

            const islandTop = new THREE.Mesh(
                new THREE.CircleGeometry(17.5, 16),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('training'), roughness: 0.94 })
            );
            islandTop.rotation.x = -Math.PI / 2;
            islandTop.position.set(-56, 5.78, -72);
            this.worldGroup.add(islandTop);

            // Lighthouse Keeper Cottage
            this.addObstacleBox(-64, 7.8, -68, 7.5, 4.2, 6, 0xf1f5f9);
            const cottageRoof = new THREE.Mesh(
                new THREE.ConeGeometry(5.6, 2.6, 4),
                new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.72 })
            );
            cottageRoof.rotation.y = Math.PI / 4;
            cottageRoof.position.set(-64, 11.2, -68);
            this.worldGroup.add(cottageRoof);

            // Striped Lighthouse Tower
            const lhTower = new THREE.Mesh(
                new THREE.CylinderGeometry(2.6, 4.4, 34, 20),
                new THREE.MeshStandardMaterial({ map: this.textures.lighthouseStripe(), roughness: 0.45 })
            );
            lhTower.position.set(-56, 22.5, -72);
            lhTower.castShadow = true;
            lhTower.receiveShadow = true;
            this.worldGroup.add(lhTower);
            this.colliders.push({ minX: -60.5, maxX: -51.5, minY: 0, maxY: 44, minZ: -76.5, maxZ: -67.5 });

            // Gallery deck + glass lantern + dome cap
            const gallery = new THREE.Mesh(
                new THREE.CylinderGeometry(3.8, 3.4, 1.0, 20),
                new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.4, metalness: 0.6 })
            );
            gallery.position.set(-56, 39.6, -72);
            this.worldGroup.add(gallery);

            const lantern = new THREE.Mesh(
                new THREE.CylinderGeometry(2.3, 2.3, 4.2, 16),
                new THREE.MeshStandardMaterial({
                    color: 0xfef3c7,
                    emissive: 0xf59e0b,
                    emissiveIntensity: 1.4,
                    roughness: 0.15,
                })
            );
            lantern.position.set(-56, 42.0, -72);
            this.worldGroup.add(lantern);

            const lhCap = new THREE.Mesh(
                new THREE.ConeGeometry(2.9, 3.2, 16),
                new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.4 })
            );
            lhCap.position.set(-56, 45.6, -72);
            this.worldGroup.add(lhCap);

            // 360° Rotating Lighthouse Searchlight Cones (dual opposite beams)
            const beamPivot = new THREE.Group();
            beamPivot.position.set(-56, 42.0, -72);
            const beamMat = new THREE.MeshBasicMaterial({
                color: 0xfef08a,
                transparent: true,
                opacity: 0.14,
                side: THREE.DoubleSide,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
            });
            [-1, 1].forEach((dir) => {
                const cone = new THREE.Mesh(new THREE.ConeGeometry(13, 86, 18, 1, true), beamMat);
                cone.rotation.z = dir * (Math.PI / 2);
                cone.position.x = dir * 43;
                beamPivot.add(cone);
            });
            this.worldGroup.add(beamPivot);
            this.lighthouseBeams.push({ pivot: beamPivot, beamMat });

            const lhGlow = new THREE.Sprite(
                new THREE.SpriteMaterial({
                    map: glowTex,
                    color: 0xfde047,
                    transparent: true,
                    opacity: 0.9,
                    blending: THREE.AdditiveBlending,
                    depthWrite: false,
                })
            );
            lhGlow.position.set(-56, 42.0, -72);
            lhGlow.scale.set(16, 16, 1);
            this.worldGroup.add(lhGlow);

            // Offshore Floating Helipad Platform in middle of the Bay (Landable!)
            const rigMat = new THREE.MeshStandardMaterial({ color: 0xeab308, roughness: 0.45, metalness: 0.55 });
            [
                [-4.2, -4.2],
                [4.2, -4.2],
                [-4.2, 4.2],
                [4.2, 4.2],
            ].forEach(([lx, lz]) => {
                const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.65, 0.8, 5.2, 10), rigMat);
                leg.position.set(18 + lx, 2.2, -88 + lz);
                leg.castShadow = true;
                this.worldGroup.add(leg);
            });
            const rigDeck = new THREE.Mesh(
                new THREE.BoxGeometry(12.5, 0.8, 12.5),
                new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.65, metalness: 0.45 })
            );
            rigDeck.position.set(18, 4.6, -88);
            rigDeck.castShadow = true;
            rigDeck.receiveShadow = true;
            this.worldGroup.add(rigDeck);
            this.buildHelipadComplex(18, 5.0, -88, 'SEA PAD', true);

            // Tropical Rocky Islets + Coconut Palms
            const islets = [
                { x: 64, z: -102, r: 22, h: 16 },
                { x: -104, z: -124, r: 28, h: 24 },
                { x: 6, z: -148, r: 24, h: 18 },
            ];
            islets.forEach((is) => {
                this.addHill(is.x, is.z, is.r, is.h, 0x7b838a, true);
                this.addPalmTree(is.x + is.r * 0.42, is.z + is.r * 0.28, 1.15, 2.5);
                this.addPalmTree(is.x - is.r * 0.38, is.z + is.r * 0.35, 1.0, 2.2);
            });

            // Beachfront Palm Grove
            for (let x = -96; x <= 96; x += 16) {
                if (Math.abs(x) < 15 || (x > 42 && x < 105)) continue;
                this.addPalmTree(x, 12 + (Math.abs(x) % 7), 1.05 + (Math.abs(x) % 3) * 0.12);
                this.addPalmTree(x + 6, 26 + (Math.abs(x) % 5), 1.15);
            }
            this.addPalmTree(-46, -66, 1.1, 5.7);
            this.addPalmTree(-51, -80, 1.0, 5.7);

            // Animated Maritime Vessels (1 Cargo Ship + 3 Patrol/Fishing Boats)
            const cargo = this.buildDetailedBoat(true);
            this.worldGroup.add(cargo);
            this.movingBoats.push({ mesh: cargo, axis: 'x', lane: -122, pos: -80, speed: 4.5, min: -165, max: 165 });

            const boatSpecs = [
                { axis: 'x', lane: -54, pos: -20, speed: 9.5, min: -150, max: 150 },
                { axis: 'x', lane: -98, pos: 90, speed: -8.5, min: -155, max: 155 },
                { axis: 'z', lane: -20, pos: -130, speed: 7.5, min: -160, max: -22 },
            ];
            boatSpecs.forEach((bs) => {
                const b = this.buildDetailedBoat(false);
                this.worldGroup.add(b);
                this.movingBoats.push({ mesh: b, ...bs });
            });

            // 8 Coastal Bay Gates (Pier -> Sea Helipad -> Lighthouse Orbit -> Crane Flyby)
            this.addGate(20, 8.5, -34, 0, 0, 5.5);
            this.addGate(18, 12.5, -72, -0.25, 1, 5.5);
            this.addGate(-8, 16.0, -106, -1.1, 2, 5.4);
            this.addGate(-42, 26.0, -96, -2.0, 3, 5.4);
            this.addGate(-78, 22.0, -68, Math.PI, 4, 5.4);
            this.addGate(-40, 11.0, -40, 2.35, 5, 5.4);
            this.addGate(6, 14.0, -48, 1.35, 6, 5.5);
            this.addGate(38, 18.0, -24, 0.75, 7, 5.5);

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.42, 0.72, 95, 16, 1, true),
                new THREE.MeshBasicMaterial({
                    color: 0x38bdf8,
                    transparent: true,
                    opacity: 0.16,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                    blending: THREE.AdditiveBlending,
                })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        // =========================================================================
        // LEVEL 4: LEMBAH PEGUNUNGAN, DANAU + AIR TERJUN, JEMBATAN GANTUNG & TURBIN
        // =========================================================================
        buildMountainValleyArena() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(1020, 1020),
                new THREE.MeshStandardMaterial({ map: this.textures.grass('mountain'), roughness: 0.95 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains(1.65);
            this.buildHelipadComplex(0, 0, 0, 'ALPINE H', false);

            // Crystal-Clear Alpine Valley Lake spanning the central gorge
            const lakeShore = new THREE.Mesh(
                new THREE.PlaneGeometry(178, 126),
                new THREE.MeshStandardMaterial({
                    map: this.textures.sand(10),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            lakeShore.rotation.x = -Math.PI / 2;
            lakeShore.position.set(0, 0.06, -84);
            this.worldGroup.add(lakeShore);

            this.addAnimatedWaterSurface(0, 0.14, -84, 164, 112, 'lake', 14, 10, 0.05, 0.03);

            // ICONIC RED SUSPENSION BRIDGE (JEMBATAN GANTUNG) OVER THE ALPINE LAKE (z = -74, deck y = 15m)
            const redSteel = new THREE.MeshStandardMaterial({ color: 0xc81e1e, roughness: 0.34, metalness: 0.62 });
            const deckRoadMat = new THREE.MeshStandardMaterial({ map: this.textures.asphalt(12), roughness: 0.8 });
            const deckSideMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 });
            const cableMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.35, metalness: 0.78 });

            // Bridge deck spans x = -86..86 at y = 15.0 (clear 14.5m height underneath for thrilling under-bridge flight!)
            const bridgeDeck = new THREE.Mesh(new THREE.BoxGeometry(176, 1.4, 12), [
                deckSideMat,
                deckSideMat,
                deckRoadMat,
                deckSideMat,
                deckSideMat,
                deckSideMat,
            ]);
            bridgeDeck.position.set(0, 15.0, -74);
            bridgeDeck.castShadow = true;
            bridgeDeck.receiveShadow = true;
            this.worldGroup.add(bridgeDeck);
            this.colliders.push({ minX: -88, maxX: 88, minY: 13.8, maxY: 16.0, minZ: -80.4, maxZ: -67.6 });

            // Twin Giant Red Suspension Towers at x = -42 & x = +42
            [-42, 42].forEach((tx) => {
                [-6.2, 6.2].forEach((tz) => {
                    const col = new THREE.Mesh(new THREE.BoxGeometry(2.6, 44, 2.6), redSteel);
                    col.position.set(tx, 22, -74 + tz);
                    col.castShadow = true;
                    this.worldGroup.add(col);
                    this.colliders.push({
                        minX: tx - 1.6,
                        maxX: tx + 1.6,
                        minY: 0,
                        maxY: 44.5,
                        minZ: -74 + tz - 1.6,
                        maxZ: -74 + tz + 1.6,
                    });
                });
                // Cross-bracing beams between twin tower legs
                [26, 36, 43].forEach((by) => {
                    const beam = new THREE.Mesh(new THREE.BoxGeometry(2.2, 1.8, 12.8), redSteel);
                    beam.position.set(tx, by, -74);
                    beam.castShadow = true;
                    this.worldGroup.add(beam);
                });

                const avLight = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: 0xf43f5e,
                        transparent: true,
                        opacity: 0.92,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                avLight.position.set(tx, 45.2, -74);
                avLight.scale.set(2.8, 2.8, 1);
                this.worldGroup.add(avLight);
                this.aviationLights.push({ sprite: avLight, phase: tx * 0.05 });
            });

            // Sweeping Parabolic Main Suspension Cables + Vertical Suspender Wires
            [-6.1, 6.1].forEach((cz) => {
                const curvePts = [];
                for (let x = -86; x <= 86; x += 4) {
                    let cy;
                    if (Math.abs(x) <= 42) {
                        const u = x / 42;
                        cy = 18.0 + u * u * 25.0; // graceful parabolic dip between towers
                    } else {
                        const u = (Math.abs(x) - 42) / 44;
                        cy = 43.0 - u * 27.5;
                    }
                    curvePts.push(new THREE.Vector3(x, cy, -74 + cz));

                    if (x % 8 === 0 && Math.abs(x) !== 42 && Math.abs(x) < 82) {
                        const wireH = Math.max(0.5, cy - 15.6);
                        const wire = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, wireH, 6), cableMat);
                        wire.position.set(x, 15.6 + wireH / 2, -74 + cz);
                        this.worldGroup.add(wire);
                    }
                }
                const curve = new THREE.CatmullRomCurve3(curvePts);
                const cableGeo = new THREE.TubeGeometry(curve, 48, 0.36, 8, false);
                const cableMesh = new THREE.Mesh(cableGeo, redSteel);
                cableMesh.castShadow = true;
                this.worldGroup.add(cableMesh);
            });

            // Bridge road vehicles cruising along the suspension bridge!
            [0x38bdf8, 0xf59e0b, 0xef4444].forEach((col, i) => {
                const car = this.buildDetailedCar(col);
                this.worldGroup.add(car);
                this.movingCars.push({
                    mesh: car,
                    axis: 'x',
                    lane: i % 2 === 0 ? -71.5 : -76.5,
                    pos: -60 + i * 52,
                    y: 15.72,
                    speed: i % 2 === 0 ? 11 : -12,
                });
            });

            // MAJESTIC CLIFF WATERFALL AT NORTH EDGE OF LAKE (-42, 0, -144)
            this.addHill(-42, -162, 48, 76, 0x6b727a, true);
            const wfTex = this.textures.water('lake', 1, 5).clone();
            wfTex.needsUpdate = true;
            wfTex.wrapS = wfTex.wrapT = THREE.RepeatWrapping;
            const wfMesh = new THREE.Mesh(
                new THREE.PlaneGeometry(11.5, 42),
                new THREE.MeshStandardMaterial({
                    map: wfTex,
                    color: 0xe0f2fe,
                    emissive: 0x38bdf8,
                    emissiveIntensity: 0.22,
                    roughness: 0.15,
                    transparent: true,
                    opacity: 0.9,
                })
            );
            wfMesh.position.set(-42, 20.5, -137.5);
            wfMesh.rotation.x = -0.18;
            this.worldGroup.add(wfMesh);
            this.waterTextures.push({ tex: wfTex, sx: 0.0, sy: 0.95 });
            this.addFountain(-42, -133); // Animated splash mist pool at waterfall base!

            // SCULPTED ALPINE MOUNTAIN PEAKS FRAMING THE VALLEY
            const peaks = [
                [46, -168, 56, 86, true],
                [122, -148, 62, 92, true],
                [-128, -142, 64, 96, true],
                [-144, -56, 58, 74, true],
                [146, -54, 58, 78, true],
                [-134, 48, 54, 58, false],
                [136, 54, 56, 62, false],
                [0, -198, 68, 102, true],
            ];
            peaks.forEach(([px, pz, pr, ph, rocky]) => this.addHill(px, pz, pr, ph, rocky ? 0x737c85 : 0x365e34, rocky));

            // 4 GIANT ANIMATED WIND TURBINES (PLTB) ON THE VALLEY RIDGES
            const turbineMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.28, metalness: 0.25 });
            const turbineSpots = [
                [-86, -24, 0.45],
                [88, -28, -0.45],
                [-96, -112, 0.65],
                [96, -114, -0.65],
            ];
            turbineSpots.forEach(([tx, tz, rotY], idx) => {
                const baseHill = this.addHill(tx, tz, 24, 14, 0x3d6b38, false);
                baseHill.position.y = 6.5;

                const tGroup = new THREE.Group();
                tGroup.position.set(tx, 12.5, tz);
                tGroup.rotation.y = rotY;

                const tower = new THREE.Mesh(new THREE.CylinderGeometry(0.75, 1.75, 36, 14), turbineMat);
                tower.position.y = 18;
                tower.castShadow = true;
                tGroup.add(tower);

                const nacelle = new THREE.Mesh(new THREE.BoxGeometry(2.2, 2.2, 5.4), turbineMat);
                nacelle.position.set(0, 36.2, -0.4);
                nacelle.castShadow = true;
                tGroup.add(nacelle);

                // Spinning 3-blade rotor hub
                const hub = new THREE.Group();
                hub.position.set(0, 36.2, 2.4);
                const nose = new THREE.Mesh(new THREE.ConeGeometry(1.05, 2.2, 12), turbineMat);
                nose.rotation.x = Math.PI / 2;
                hub.add(nose);

                for (let b = 0; b < 3; b++) {
                    const bladePivot = new THREE.Group();
                    bladePivot.rotation.z = (b / 3) * Math.PI * 2;
                    const blade = new THREE.Mesh(new THREE.BoxGeometry(0.95, 16.5, 0.28), turbineMat);
                    blade.position.y = 8.4;
                    blade.castShadow = true;
                    bladePivot.add(blade);
                    // Red safety tip stripe
                    const tip = new THREE.Mesh(
                        new THREE.BoxGeometry(0.82, 2.6, 0.3),
                        new THREE.MeshStandardMaterial({ color: 0xdc2626, roughness: 0.4 })
                    );
                    tip.position.y = 15.4;
                    bladePivot.add(tip);
                    hub.add(bladePivot);
                }
                tGroup.add(hub);
                this.worldGroup.add(tGroup);
                this.windTurbines.push({ hub, phase: idx * 1.3 });
                this.colliders.push({ minX: tx - 2.2, maxX: tx + 2.2, minY: 0, maxY: 50, minZ: tz - 2.2, maxZ: tz + 2.2 });
            });

            // Alpine Wooden Ranger Cabins near South Meadow
            [
                [-26, 12],
                [28, 10],
            ].forEach(([cx, cz]) => {
                this.addObstacleBox(cx, 2.6, cz, 9, 5.2, 7.5, 0x785032);
                const roof = new THREE.Mesh(
                    new THREE.ConeGeometry(7.2, 3.8, 4),
                    new THREE.MeshStandardMaterial({ color: 0x374151, roughness: 0.78 })
                );
                roof.rotation.y = Math.PI / 4;
                roof.position.set(cx, 7.1, cz);
                roof.castShadow = true;
                this.worldGroup.add(roof);
            });

            // Lush Alpine Pine Forest carpeting valley borders
            const rand = mulberry32(4409);
            for (let i = 0; i < 82; i++) {
                const tx = (rand() - 0.5) * 240;
                const tz = -155 + rand() * 215;
                // Keep lake, bridge corridor, and helipad clear
                if (Math.abs(tx) < 92 && tz < -22 && tz > -145) continue;
                if (Math.hypot(tx, tz) < 16) continue;
                this.addTree(tx, tz, 1.0 + rand() * 1.25);
            }

            // 8 Scenic Mountain, Bridge & Wind-Turbine Gates
            this.addGate(0, 9.0, -34, 0, 0, 5.5);
            this.addGate(0, 8.2, -74, 0, 1, 5.6); // Swoop cleanly UNDER the Red Suspension Bridge!
            this.addGate(-26, 18.0, -116, -0.75, 2, 5.5); // Fly right past the Waterfall!
            this.addGate(18, 28.0, -118, -1.6, 3, 5.5);
            this.addGate(62, 30.0, -74, Math.PI, 4, 5.4); // Bank alongside East Bridge Tower & Turbine!
            this.addGate(52, 22.0, -28, Math.PI + 0.75, 5, 5.4);
            this.addGate(-52, 22.0, -26, Math.PI - 0.75, 6, 5.4);
            this.addGate(-18, 12.0, -12, -0.45, 7, 5.5);

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.42, 0.72, 105, 16, 1, true),
                new THREE.MeshBasicMaterial({
                    color: 0x34d399,
                    transparent: true,
                    opacity: 0.16,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                    blending: THREE.AdditiveBlending,
                })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        // =========================================================================
        // MODE TEMPUR: MEDAN OPERASI FPV KAMIKAZE & TACTICAL DROP
        // =========================================================================
        buildTankMesh() {
            const THREE = this.THREE;
            const g = new THREE.Group();
            const armorMat = new THREE.MeshStandardMaterial({ color: 0x4b5742, roughness: 0.72, metalness: 0.3 });
            const trackMat = new THREE.MeshStandardMaterial({ color: 0x1f2421, roughness: 0.9 });
            const barrelMat = new THREE.MeshStandardMaterial({ color: 0x394233, roughness: 0.55, metalness: 0.45 });

            // Lower armored hull + twin track pods
            const hull = new THREE.Mesh(new THREE.BoxGeometry(3.6, 1.35, 6.8), armorMat);
            hull.position.y = 1.05;
            hull.castShadow = true;
            hull.receiveShadow = true;
            g.add(hull);

            [-1.75, 1.75].forEach((tx) => {
                const track = new THREE.Mesh(new THREE.BoxGeometry(0.75, 1.05, 7.1), trackMat);
                track.position.set(tx, 0.55, 0);
                g.add(track);
            });

            // Rotating turret + long cannon barrel
            const turret = new THREE.Group();
            turret.position.set(0, 2.05, -0.2);
            const tBody = new THREE.Mesh(new THREE.BoxGeometry(2.7, 1.05, 3.4), armorMat);
            tBody.castShadow = true;
            turret.add(tBody);

            const barrel = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.2, 5.4, 8), barrelMat);
            barrel.rotation.x = Math.PI / 2;
            barrel.position.set(0, 0.08, 3.6);
            barrel.castShadow = true;
            turret.add(barrel);

            g.add(turret);
            return { group: g, turret };
        }

        buildRadarTruckMesh() {
            const THREE = this.THREE;
            const g = new THREE.Group();
            const oliveMat = new THREE.MeshStandardMaterial({ color: 0x525e46, roughness: 0.75, metalness: 0.22 });
            const cabMat = new THREE.MeshStandardMaterial({ color: 0x3f4a37, roughness: 0.7 });
            const tireMat = new THREE.MeshStandardMaterial({ color: 0x181c20, roughness: 0.92 });
            const dishMat = new THREE.MeshStandardMaterial({ color: 0xcbd5e1, roughness: 0.35, metalness: 0.55, side: THREE.DoubleSide });

            const chassis = new THREE.Mesh(new THREE.BoxGeometry(2.6, 0.75, 7.6), cabMat);
            chassis.position.y = 1.0;
            g.add(chassis);

            const cab = new THREE.Mesh(new THREE.BoxGeometry(2.5, 1.85, 2.3), oliveMat);
            cab.position.set(0, 2.1, 2.5);
            cab.castShadow = true;
            g.add(cab);

            const shelter = new THREE.Mesh(new THREE.BoxGeometry(2.6, 2.1, 4.6), oliveMat);
            shelter.position.set(0, 2.35, -1.2);
            shelter.castShadow = true;
            g.add(shelter);

            [-2.4, 0, 2.4].forEach((wz) => {
                [-1.35, 1.35].forEach((wx) => {
                    const wheel = new THREE.Mesh(new THREE.CylinderGeometry(0.58, 0.58, 0.38, 10), tireMat);
                    wheel.rotation.z = Math.PI / 2;
                    wheel.position.set(wx, 0.58, wz);
                    g.add(wheel);
                });
            });

            // Spinning EW Radar Dish on top
            const dishPivot = new THREE.Group();
            dishPivot.position.set(0, 3.9, -1.2);
            const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.24, 1.2, 8), cabMat);
            dishPivot.add(mast);
            const dish = new THREE.Mesh(new THREE.BoxGeometry(3.2, 1.4, 0.24), dishMat);
            dish.position.set(0, 0.9, 0);
            dish.castShadow = true;
            dishPivot.add(dish);

            const glow = new THREE.Sprite(
                new THREE.SpriteMaterial({
                    map: this.textures.softGlow(),
                    color: 0xf43f5e,
                    transparent: true,
                    opacity: 0.85,
                    blending: THREE.AdditiveBlending,
                    depthWrite: false,
                })
            );
            glow.position.set(0, 1.75, 0);
            glow.scale.set(2.4, 2.4, 1);
            dishPivot.add(glow);

            g.add(dishPivot);
            return { group: g, radarDish: dishPivot };
        }

        buildSamLauncherMesh() {
            const THREE = this.THREE;
            const g = new THREE.Group();
            const oliveMat = new THREE.MeshStandardMaterial({ color: 0x4d5a42, roughness: 0.72, metalness: 0.28 });
            const podMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.5, metalness: 0.5 });

            const base = new THREE.Mesh(new THREE.BoxGeometry(3.2, 1.5, 6.8), oliveMat);
            base.position.y = 1.05;
            base.castShadow = true;
            g.add(base);

            const podGroup = new THREE.Group();
            podGroup.position.set(0, 2.7, -0.5);
            podGroup.rotation.x = -0.58;
            [-0.75, 0.75].forEach((px) => {
                [-0.45, 0.45].forEach((py) => {
                    const tube = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.34, 4.8, 10), podMat);
                    tube.rotation.x = Math.PI / 2;
                    tube.position.set(px, py, 0);
                    tube.castShadow = true;
                    podGroup.add(tube);
                });
            });
            g.add(podGroup);
            return { group: g };
        }

        buildConvoyTruckMesh() {
            const THREE = this.THREE;
            const g = new THREE.Group();
            const cabMat = new THREE.MeshStandardMaterial({ color: 0x4b5540, roughness: 0.72 });
            const tarpMat = new THREE.MeshStandardMaterial({ color: 0x6e6a50, roughness: 0.88 });
            const tireMat = new THREE.MeshStandardMaterial({ color: 0x161a1d, roughness: 0.92 });

            const cab = new THREE.Mesh(new THREE.BoxGeometry(2.3, 1.8, 2.2), cabMat);
            cab.position.set(0, 1.55, 2.1);
            cab.castShadow = true;
            g.add(cab);

            const cargo = new THREE.Mesh(new THREE.BoxGeometry(2.45, 2.15, 4.6), tarpMat);
            cargo.position.set(0, 1.9, -1.4);
            cargo.castShadow = true;
            g.add(cargo);

            [-2.4, 1.8].forEach((wz) => {
                [-1.25, 1.25].forEach((wx) => {
                    const w = new THREE.Mesh(new THREE.CylinderGeometry(0.54, 0.54, 0.36, 10), tireMat);
                    w.rotation.z = Math.PI / 2;
                    w.position.set(wx, 0.54, wz);
                    g.add(w);
                });
            });

            return { group: g };
        }

        buildBunkerMesh() {
            const THREE = this.THREE;
            const g = new THREE.Group();
            const concMat = new THREE.MeshStandardMaterial({ color: 0x6b7280, roughness: 0.88 });
            const darkMat = new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.95 });
            const crateMat = new THREE.MeshStandardMaterial({ color: 0x3f6212, roughness: 0.78 });

            const main = new THREE.Mesh(new THREE.BoxGeometry(11.5, 4.4, 8.5), concMat);
            main.position.y = 2.2;
            main.castShadow = true;
            main.receiveShadow = true;
            g.add(main);

            const slit = new THREE.Mesh(new THREE.BoxGeometry(6.8, 0.85, 0.4), darkMat);
            slit.position.set(0, 2.9, 4.15);
            g.add(slit);

            // Ammo depot crates right next to bunker
            for (let i = 0; i < 4; i++) {
                const crate = new THREE.Mesh(new THREE.BoxGeometry(1.7, 1.35, 1.7), crateMat);
                crate.position.set(7.4 + (i % 2) * 1.9, 0.68 + Math.floor(i / 2) * 1.35, 1.2);
                crate.castShadow = true;
                g.add(crate);
            }

            return { group: g };
        }

        buildRuinedApartmentBlock(x, z, width, floors, depth, rotY, variant) {
            const THREE = this.THREE;
            const height = floors * 3.4;
            const g = new THREE.Group();
            g.position.set(x, 0, z);
            g.rotation.y = rotY || 0;

            const wallTex = this.textures.weatheredApartment(variant);
            const wallMat = new THREE.MeshStandardMaterial({
                map: wallTex,
                roughness: 0.92,
                metalness: 0.04,
            });
            const slabMat = new THREE.MeshStandardMaterial({ color: 0x6f6c64, roughness: 0.94 });
            const darkMat = new THREE.MeshStandardMaterial({ color: 0x1e2022, roughness: 0.95 });
            const rubbleMat = new THREE.MeshStandardMaterial({ color: 0x7a766d, roughness: 0.96 });

            // Left & right wings with open fly-through central archway on ground floor!
            const archW = 6.2;
            const wingW = Math.max(4.5, (width - archW) / 2);
            const archH = 4.2;

            const leftWing = new THREE.Mesh(new THREE.BoxGeometry(wingW, height, depth), wallMat);
            leftWing.position.set(-(archW / 2 + wingW / 2), height / 2, 0);
            leftWing.castShadow = true;
            leftWing.receiveShadow = true;
            g.add(leftWing);

            const rightWing = new THREE.Mesh(new THREE.BoxGeometry(wingW, height, depth), wallMat);
            rightWing.position.set(archW / 2 + wingW / 2, height / 2, 0);
            rightWing.castShadow = true;
            rightWing.receiveShadow = true;
            g.add(rightWing);

            // Upper floors bridging above the open ground fly-through archway
            const upperH = Math.max(3.4, height - archH);
            const bridge = new THREE.Mesh(new THREE.BoxGeometry(archW + 0.4, upperH, depth), wallMat);
            bridge.position.set(0, archH + upperH / 2, 0);
            bridge.castShadow = true;
            bridge.receiveShadow = true;
            g.add(bridge);

            // Roof parapet rim & elevator stairwell penthouse
            const roofSlab = new THREE.Mesh(new THREE.BoxGeometry(width + 0.5, 0.5, depth + 0.5), slabMat);
            roofSlab.position.set(0, height + 0.25, 0);
            roofSlab.receiveShadow = true;
            g.add(roofSlab);

            const roofHut = new THREE.Mesh(new THREE.BoxGeometry(4.6, 2.8, 4.2), slabMat);
            roofHut.position.set(-width * 0.22, height + 1.6, 0);
            roofHut.castShadow = true;
            g.add(roofHut);

            // Protruding weathered concrete balconies on front facade
            for (let fl = 1; fl < floors; fl++) {
                [-width * 0.3, width * 0.3].forEach((bx) => {
                    const balc = new THREE.Mesh(new THREE.BoxGeometry(4.2, 1.1, 1.5), slabMat);
                    balc.position.set(bx, fl * 3.4 + 0.55, depth / 2 + 0.72);
                    balc.castShadow = true;
                    balc.receiveShadow = true;
                    g.add(balc);
                });
            }

            // Ground concrete rubble & debris chunks near corners
            const rand = mulberry32(Math.abs(Math.round(x * 17 + z * 31)) + 9);
            for (let i = 0; i < 6; i++) {
                const rx = (rand() > 0.5 ? 1 : -1) * (archW * 0.65 + rand() * (width * 0.38));
                const rz = (rand() > 0.5 ? 1 : -1) * (depth / 2 + 0.8 + rand() * 2.4);
                const rb = new THREE.Mesh(
                    new THREE.DodecahedronGeometry(0.55 + rand() * 0.8, 0),
                    rand() > 0.4 ? rubbleMat : darkMat
                );
                rb.position.set(rx, 0.38, rz);
                rb.scale.set(1.3, 0.65, 1.1);
                rb.castShadow = true;
                g.add(rb);
            }

            this.worldGroup.add(g);

            // Add bounding colliders for left & right wings (leaving archway clear for FPV fly-through!)
            const isRot90 = Math.abs(Math.sin(rotY || 0)) > 0.7;
            if (!isRot90) {
                this.colliders.push({
                    minX: x - width / 2,
                    maxX: x - archW / 2,
                    minY: 0,
                    maxY: height + 0.5,
                    minZ: z - depth / 2,
                    maxZ: z + depth / 2,
                });
                this.colliders.push({
                    minX: x + archW / 2,
                    maxX: x + width / 2,
                    minY: 0,
                    maxY: height + 0.5,
                    minZ: z - depth / 2,
                    maxZ: z + depth / 2,
                });
                this.colliders.push({
                    minX: x - archW / 2,
                    maxX: x + archW / 2,
                    minY: archH,
                    maxY: height + 0.5,
                    minZ: z - depth / 2,
                    maxZ: z + depth / 2,
                });
            } else {
                this.colliders.push({
                    minX: x - depth / 2,
                    maxX: x + depth / 2,
                    minY: 0,
                    maxY: height + 0.5,
                    minZ: z - width / 2,
                    maxZ: z - archW / 2,
                });
                this.colliders.push({
                    minX: x - depth / 2,
                    maxX: x + depth / 2,
                    minY: 0,
                    maxY: height + 0.5,
                    minZ: z + archW / 2,
                    maxZ: z + width / 2,
                });
                this.colliders.push({
                    minX: x - depth / 2,
                    maxX: x + depth / 2,
                    minY: archH,
                    maxY: height + 0.5,
                    minZ: z - archW / 2,
                    maxZ: z + archW / 2,
                });
            }
            return { height };
        }

        // =========================================================================
        // LEVEL 5: MAKO BRIMOB KELAPA DUA — SATBANTEK PASUKAN GEGANA (REAL SITE MAP)
        // Coordinates: -6.3480, 106.8514 (Jl. Komp. Brimob, Kelapa Dua, Depok)
        // Orientation: -Z = Utara, +Z = Selatan, +X = Timur, -X = Barat
        // =========================================================================
        buildMakoGeganaArena() {
            const THREE = this.THREE;
            const rand = mulberry32(63480);

            // 1. Base Depok Compound Ground
            const baseGround = new THREE.Mesh(
                new THREE.PlaneGeometry(1020, 1020),
                new THREE.MeshStandardMaterial({
                    map: this.textures.grass('training'),
                    roughness: 0.94,
                    userData: { pbrKind: 'grass' },
                })
            );
            baseGround.rotation.x = -Math.PI / 2;
            baseGround.receiveShadow = true;
            this.worldGroup.add(baseGround);

            this.buildHorizonMountains(0.65);

            // 2. Lapangan Rumput Utama Satbantek Pasukan Gegana (74m x 82m centered around x=6, z=-4)
            const mainLawn = new THREE.Mesh(
                new THREE.PlaneGeometry(74, 82),
                new THREE.MeshStandardMaterial({
                    color: 0x4f7f3f,
                    map: this.textures.grass('training'),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                    userData: { pbrKind: 'grass' },
                })
            );
            mainLawn.rotation.x = -Math.PI / 2;
            mainLawn.position.set(6, 0.04, -4);
            mainLawn.receiveShadow = true;
            this.worldGroup.add(mainLawn);

            // 3. Real-Site Reddish-Terracotta Helipad H with Crisp Yellow Circle & H at Origin (0, 0, 0)
            const helipadCanvas = document.createElement('canvas');
            helipadCanvas.width = 512;
            helipadCanvas.height = 512;
            const hctx = helipadCanvas.getContext('2d');
            hctx.clearRect(0, 0, 512, 512);
            hctx.fillStyle = '#8b5748';
            hctx.beginPath();
            hctx.arc(256, 256, 244, 0, Math.PI * 2);
            hctx.fill();
            hctx.strokeStyle = '#facc15';
            hctx.lineWidth = 14;
            hctx.beginPath();
            hctx.arc(256, 256, 226, 0, Math.PI * 2);
            hctx.stroke();
            hctx.fillStyle = '#facc15';
            hctx.fillRect(168, 128, 34, 256);
            hctx.fillRect(310, 128, 34, 256);
            hctx.fillRect(168, 238, 176, 36);
            const helipadTex = new THREE.CanvasTexture(helipadCanvas);
            helipadTex.colorSpace = THREE.SRGBColorSpace;

            const realHelipad = new THREE.Mesh(
                new THREE.CircleGeometry(11.5, 40),
                new THREE.MeshStandardMaterial({
                    map: helipadTex,
                    roughness: 0.78,
                    metalness: 0.05,
                    transparent: true,
                    polygonOffset: true,
                    polygonOffsetFactor: -3,
                    polygonOffsetUnits: -3,
                    userData: { pbrKind: 'asphalt' },
                })
            );
            realHelipad.rotation.x = -Math.PI / 2;
            realHelipad.position.set(0, 0.09, 0);
            realHelipad.receiveShadow = true;
            this.worldGroup.add(realHelipad);

            this.landingPads.push({
                x: 0,
                y: 0.12,
                z: 0,
                radius: 11.2,
                label: 'HELIPAD H GEGANA',
            });

            // 4. Asphalt Roads (Jl. Komp. Brimob North-South + Field Perimeter Loop + Jl. Rumbut East)
            const makeRoad = (x, z, w, d, rotY, rep) => {
                const rMesh = new THREE.Mesh(
                    new THREE.PlaneGeometry(w, d),
                    new THREE.MeshStandardMaterial({
                        map: this.textures.asphalt(rep || 12),
                        roughness: 0.86,
                        polygonOffset: true,
                        polygonOffsetFactor: -2,
                        polygonOffsetUnits: -2,
                        userData: { pbrKind: 'asphalt' },
                    })
                );
                rMesh.rotation.x = -Math.PI / 2;
                if (rotY) rMesh.rotation.z = rotY;
                rMesh.position.set(x, 0.06, z);
                rMesh.receiveShadow = true;
                this.worldGroup.add(rMesh);
            };
            makeRoad(-35, -35, 9.5, 340, 0.08, 24);
            makeRoad(10, 40, 96, 8.5, 0, 10);
            makeRoad(16, -44, 102, 7.5, 0, 10);
            makeRoad(45, -2, 6.5, 88, 0, 9);
            makeRoad(96, -24, 8.0, 320, 0.06, 22);

            // Black-and-white striped perimeter kerb (kanstin) bordering main lawn
            const kerbMatW = new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.72 });
            const kerbMatB = new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.8 });
            for (let i = 0; i < 24; i++) {
                const kMat = i % 2 === 0 ? kerbMatW : kerbMatB;
                const kx = -30 + i * 3.1;
                const kS = new THREE.Mesh(new THREE.BoxGeometry(3.0, 0.28, 0.45), kMat);
                kS.position.set(kx, 0.14, 36.2);
                const kN = new THREE.Mesh(new THREE.BoxGeometry(3.0, 0.28, 0.45), kMat);
                kN.position.set(kx, 0.14, -40.2);
                this.worldGroup.add(kS, kN);
            }

            // 5. Panggung Backdrop "BRIMOB CHALLENGE" on West/North-West Edge of Field (exact match to live photo)
            const stageMat = new THREE.MeshStandardMaterial({ color: 0x1e3a5f, roughness: 0.65, metalness: 0.15 });
            this.addObstacleBox(-23, 2.2, -16, 4.2, 4.4, 14, 0x1e3a5f, 0x0f172a, stageMat);
            const stageHeader = new THREE.Mesh(
                new THREE.BoxGeometry(4.6, 0.7, 14.6),
                new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.45, metalness: 0.3 })
            );
            stageHeader.position.set(-23, 4.65, -16);
            this.worldGroup.add(stageHeader);

            // 6. GEDUNG SATYA HAPRABU KORPS BRIMOB POLRI (Selatan Lapangan: x=8, z=62)
            const satyaGroup = new THREE.Group();
            const wallWhite = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.72, userData: { pbrKind: 'concrete' } });
            const stripeRed = new THREE.MeshStandardMaterial({ color: 0xb91c1c, roughness: 0.62, userData: { pbrKind: 'concrete' } });
            const roofSilver = new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.44, metalness: 0.48, userData: { pbrKind: 'metal' } });

            const hallBody = new THREE.Mesh(new THREE.BoxGeometry(54, 10.5, 32), wallWhite);
            hallBody.position.set(8, 5.25, 62);
            hallBody.castShadow = true;
            hallBody.receiveShadow = true;
            satyaGroup.add(hallBody);

            const redBand = new THREE.Mesh(new THREE.BoxGeometry(54.4, 2.4, 32.4), stripeRed);
            redBand.position.set(8, 7.6, 62);
            satyaGroup.add(redBand);

            const archRoof = new THREE.Mesh(
                new THREE.CylinderGeometry(16.5, 16.5, 55.6, 18, 1, false, 0, Math.PI),
                roofSilver
            );
            archRoof.rotation.z = Math.PI / 2;
            archRoof.scale.set(1, 1, 0.36);
            archRoof.position.set(8, 10.4, 62);
            archRoof.castShadow = true;
            archRoof.receiveShadow = true;
            satyaGroup.add(archRoof);

            const portico = new THREE.Mesh(new THREE.BoxGeometry(18, 4.2, 5.5), wallWhite);
            portico.position.set(8, 2.1, 43.8);
            portico.castShadow = true;
            satyaGroup.add(portico);
            this.worldGroup.add(satyaGroup);
            this.colliders.push({ minX: -19.5, maxX: 35.5, minY: 0, maxY: 16.5, minZ: 45.5, maxZ: 78.5 });

            // 7. GEDUNG OKTAGONAL / MASJID SEGI-8 ATAP GENTENG MERAH (Utara Lapangan: x=2, z=-61)
            const octaWallMat = new THREE.MeshStandardMaterial({ color: 0xf1ece1, roughness: 0.78, userData: { pbrKind: 'concrete' } });
            const octaRoofMat = new THREE.MeshStandardMaterial({ color: 0xb94a36, roughness: 0.72, userData: { pbrKind: 'concrete' } });
            const octaBase = new THREE.Mesh(new THREE.CylinderGeometry(13.8, 14.2, 7.5, 8), octaWallMat);
            octaBase.position.set(2, 3.75, -61);
            octaBase.castShadow = true;
            octaBase.receiveShadow = true;
            const octaRoof1 = new THREE.Mesh(new THREE.CylinderGeometry(4.2, 16.2, 4.8, 8), octaRoofMat);
            octaRoof1.position.set(2, 9.8, -61);
            octaRoof1.castShadow = true;
            octaRoof1.receiveShadow = true;
            const octaRoof2 = new THREE.Mesh(new THREE.CylinderGeometry(0.5, 6.2, 3.2, 8), octaRoofMat);
            octaRoof2.position.set(2, 13.6, -61);
            octaRoof2.castShadow = true;
            const octaFinial = new THREE.Mesh(
                new THREE.CylinderGeometry(0.12, 0.35, 2.2, 8),
                new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.25, metalness: 0.85 })
            );
            octaFinial.position.set(2, 16.0, -61);
            this.worldGroup.add(octaBase, octaRoof1, octaRoof2, octaFinial);
            this.colliders.push({ minX: -13.5, maxX: 17.5, minY: 0, maxY: 17, minZ: -76.5, maxZ: -45.5 });

            // 8. GEDUNG MAKO SATUAN BANTUAN TEKNIS PASUKAN GEGANA (Timur Lapangan: x=61, z=-2)
            const makoWall = new THREE.MeshStandardMaterial({ color: 0xe5e7eb, roughness: 0.7, userData: { pbrKind: 'concrete' } });
            const makoRoofDark = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.62, metalness: 0.25 });
            const makoMaroonRoof = new THREE.MeshStandardMaterial({ color: 0x7c2d36, roughness: 0.74 });
            this.addObstacleBox(61, 5.2, 4, 20, 10.4, 42, 0xe5e7eb, 0, makoWall);
            const makoTop = new THREE.Mesh(new THREE.BoxGeometry(21.4, 1.2, 43.4), makoRoofDark);
            makoTop.position.set(61, 10.8, 4);
            makoTop.castShadow = true;
            this.worldGroup.add(makoTop);

            this.addObstacleBox(57, 4.2, -25, 11, 8.4, 14, 0xe5e7eb, 0, makoWall);
            const pav1Roof = new THREE.Mesh(new THREE.ConeGeometry(8.6, 3.8, 4), makoMaroonRoof);
            pav1Roof.rotation.y = Math.PI / 4;
            pav1Roof.position.set(57, 10.3, -25);
            pav1Roof.castShadow = true;
            this.addObstacleBox(69, 4.2, -25, 11, 8.4, 14, 0xe5e7eb, 0, makoWall);
            const pav2Roof = new THREE.Mesh(new THREE.ConeGeometry(8.6, 3.8, 4), makoMaroonRoof);
            pav2Roof.rotation.y = Math.PI / 4;
            pav2Roof.position.set(69, 10.3, -25);
            pav2Roof.castShadow = true;
            this.worldGroup.add(pav1Roof, pav2Roof);

            // Flagpole & Windsock
            const flagPole = new THREE.Mesh(
                new THREE.CylinderGeometry(0.08, 0.14, 13, 8),
                new THREE.MeshStandardMaterial({ color: 0xe2e8f0, metalness: 0.8, roughness: 0.25 })
            );
            flagPole.position.set(38, 6.5, -4);
            const flagRed = new THREE.Mesh(
                new THREE.BoxGeometry(2.4, 0.72, 0.06),
                new THREE.MeshStandardMaterial({ color: 0xdc2626, roughness: 0.6 })
            );
            flagRed.position.set(39.2, 12.4, -4);
            const flagWhite = new THREE.Mesh(
                new THREE.BoxGeometry(2.4, 0.72, 0.06),
                new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.6 })
            );
            flagWhite.position.set(39.2, 11.68, -4);
            this.worldGroup.add(flagPole, flagRed, flagWhite);

            // Animated Windsock Pole at NE corner of field
            const sockPole = new THREE.Mesh(
                new THREE.CylinderGeometry(0.08, 0.11, 5.5, 8),
                new THREE.MeshStandardMaterial({ color: 0xe2e8f0, metalness: 0.6, roughness: 0.4 })
            );
            sockPole.position.set(34, 2.75, -34);
            sockPole.castShadow = true;
            this.worldGroup.add(sockPole);

            this.windsockPivot = new THREE.Group();
            this.windsockPivot.position.set(34, 5.3, -34);
            const sockMat = new THREE.MeshStandardMaterial({
                map: this.textures.lighthouseStripe(),
                roughness: 0.7,
                side: THREE.DoubleSide,
            });
            const sockCone = new THREE.Mesh(new THREE.CylinderGeometry(0.14, 0.34, 2.4, 12, 1, true), sockMat);
            sockCone.rotation.z = -Math.PI / 2;
            sockCone.position.set(1.25, 0, 0);
            this.windsockPivot.add(sockCone);
            this.worldGroup.add(this.windsockPivot);

            // 9. HANGGAR PANJANG BERATAP LENGKUNG PERAK (Utara sepanjang Jl. Komp. Brimob: x=13, z=-138)
            const hangarGroup = new THREE.Group();
            const hWalls = new THREE.Mesh(new THREE.BoxGeometry(22, 8.0, 68), wallWhite);
            hWalls.position.set(0, 4.0, 0);
            hWalls.castShadow = true;
            hWalls.receiveShadow = true;
            const hRoof = new THREE.Mesh(
                new THREE.CylinderGeometry(11.4, 11.4, 70, 18, 1, false, 0, Math.PI),
                roofSilver
            );
            hRoof.rotation.x = Math.PI / 2;
            hRoof.scale.set(1, 1, 0.45);
            hRoof.position.set(0, 7.9, 0);
            hRoof.castShadow = true;
            hangarGroup.add(hWalls, hRoof);
            hangarGroup.position.set(13, 0, -138);
            hangarGroup.rotation.y = -0.14;
            this.worldGroup.add(hangarGroup);
            this.colliders.push({ minX: -1, maxX: 28, minY: 0, maxY: 13.5, minZ: -174, maxZ: -102 });

            this.addObstacleBox(5, 4.2, -91, 14, 8.4, 24, 0xcbd5e1, 0, roofSilver);
            this.addObstacleBox(24, 3.8, -88, 18, 7.6, 18, 0x94a3b8, 0, roofSilver);

            // 10. KORIDOR LAPANGAN TEMBAK BRIMOB / KELAPA DUA SHOOTING RANGE (Barat: x=-76, z=-170..+106)
            const rangeLawn = new THREE.Mesh(
                new THREE.PlaneGeometry(52, 276),
                new THREE.MeshStandardMaterial({
                    color: 0x5c7f42,
                    map: this.textures.grass('training'),
                    roughness: 0.95,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                    userData: { pbrKind: 'grass' },
                })
            );
            rangeLawn.rotation.x = -Math.PI / 2;
            rangeLawn.position.set(-76, 0.03, -32);
            rangeLawn.receiveShadow = true;
            this.worldGroup.add(rangeLawn);

            const bermMat = new THREE.MeshStandardMaterial({ color: 0x6b5b47, roughness: 0.95, userData: { pbrKind: 'sand' } });
            const targetMat = new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.7 });
            [-148, -68, 12].forEach((bz) => {
                const berm = new THREE.Mesh(new THREE.BoxGeometry(44, 4.2, 6.5), bermMat);
                berm.position.set(-76, 2.1, bz);
                berm.castShadow = true;
                berm.receiveShadow = true;
                this.worldGroup.add(berm);
                this.colliders.push({ minX: -98, maxX: -54, minY: 0, maxY: 4.5, minZ: bz - 3.5, maxZ: bz + 3.5 });

                for (let t = -16; t <= 16; t += 8) {
                    const board = new THREE.Mesh(new THREE.BoxGeometry(1.1, 1.8, 0.2), targetMat);
                    board.position.set(-76 + t, 1.1, bz + 4.4);
                    this.worldGroup.add(board);
                }
            });

            this.addObstacleBox(-76, 3.2, 94, 34, 6.4, 14, 0x334155, 0, makoRoofDark);

            // Reflective basin at north edge of Shooting Range (Planar Reflection)
            this.addAnimatedWaterSurface(-76, 0.12, -162, 34, 18, 'lake', 4, 3, 0.03, 0.02);

            // Dense Iconic Tree Corridor lining West, East (Jl. Komp. Brimob), and North of Shooting Range
            for (let tz = -170; tz <= 84; tz += 11) {
                this.addTree(-105 + (rand() - 0.5) * 4, tz, 1.15 + rand() * 0.45, 0);
                this.addTree(-112 + (rand() - 0.5) * 4, tz + 5, 1.05 + rand() * 0.4, 0);
                this.addTree(-46 + (rand() - 0.5) * 3, tz, 1.05 + rand() * 0.42, 0);
            }
            for (let tx = -104; tx <= -44; tx += 9) {
                this.addTree(tx, -176 + (rand() - 0.5) * 3, 1.2 + rand() * 0.45, 0);
            }
            [
                [-18, -48], [22, -48], [28, -68], [-22, 46], [42, 46],
                [42, -38], [42, 24], [82, 26], [82, -18], [-26, 26],
            ].forEach(([tx, tz]) => {
                this.addTree(tx, tz, 0.95 + rand() * 0.35, 0);
            });
            this.addPalmTree(-26, -34, 1.05, 0);
            this.addPalmTree(38, -32, 1.0, 0);
            this.addPalmTree(38, 30, 1.05, 0);

            // 11. Barak & Perumahan Beratap Genteng Terakota (Timur menuju Jl. Rumbut & Barat Kompleks)
            const houseWallMat = new THREE.MeshStandardMaterial({ color: 0xe7e5e4, roughness: 0.82, userData: { pbrKind: 'concrete' } });
            const tileRoofMat = new THREE.MeshStandardMaterial({ color: 0xb4532a, roughness: 0.78, userData: { pbrKind: 'concrete' } });
            const addBarak = (bx, bz, bw, bd, bh) => {
                const body = new THREE.Mesh(new THREE.BoxGeometry(bw, bh, bd), houseWallMat);
                body.position.set(bx, bh / 2, bz);
                body.castShadow = true;
                body.receiveShadow = true;
                const roof = new THREE.Mesh(new THREE.ConeGeometry(Math.max(bw, bd) * 0.72, 2.8, 4), tileRoofMat);
                roof.rotation.y = Math.PI / 4;
                roof.scale.set(bw / Math.max(bw, bd), 1, bd / Math.max(bw, bd));
                roof.position.set(bx, bh + 1.4, bz);
                roof.castShadow = true;
                this.worldGroup.add(body, roof);
            };

            for (let rz = -164; rz <= -86; rz += 18) {
                addBarak(56, rz, 30, 10, 4.6);
                addBarak(114, rz + 4, 24, 11, 4.4);
            }
            for (let rz = -62; rz <= 96; rz += 22) {
                addBarak(118, rz, 18, 13, 4.4);
                addBarak(142, rz + 8, 16, 12, 4.2);
            }
            for (let rx = -24; rx <= 72; rx += 22) {
                addBarak(rx, 98, 15, 13, 4.6);
            }
            for (let rz = -140; rz <= 70; rz += 28) {
                addBarak(-136, rz, 24, 18, 6.2);
            }

            // Moving tactical patrol vehicles along Jl. Komp. Brimob & Jl. Rumbut
            const patrolSpecs = [
                { lane: -33.5, pos: -120, speed: 9.0, color: 0x1e293b },
                { lane: -36.5, pos: 60, speed: -8.5, color: 0x334155 },
                { lane: 94.5, pos: -80, speed: 10.0, color: 0xf8fafc },
                { lane: 97.5, pos: 50, speed: -9.5, color: 0x38bdf8 },
            ];
            patrolSpecs.forEach((ps) => {
                const car = this.buildDetailedCar(ps.color);
                this.worldGroup.add(car);
                this.movingCars.push({
                    mesh: car,
                    axis: 'z',
                    lane: ps.lane,
                    pos: ps.pos,
                    y: 0.08,
                    speed: ps.speed,
                });
            });

            // 12. 10-GATE TACTICAL FLIGHT CIRCUIT AROUND MAKO GEGANA KELAPA DUA
            const gateConfigs = [
                { x: 0, y: 7, z: -26, ry: 0 },
                { x: 24, y: 10, z: -48, ry: -0.35 },
                { x: 10, y: 12, z: -104, ry: 0.14 },
                { x: -32, y: 14, z: -154, ry: Math.PI / 2 },
                { x: -76, y: 9, z: -112, ry: Math.PI },
                { x: -76, y: 7, z: -40, ry: Math.PI },
                { x: -76, y: 8, z: 36, ry: Math.PI },
                { x: -24, y: 13, z: 74, ry: -Math.PI / 2 },
                { x: 34, y: 12, z: 24, ry: 0 },
                { x: 0, y: 6, z: 18, ry: 0 },
            ];
            gateConfigs.forEach((g, idx) => this.addGate(g.x, g.y, g.z, g.ry, idx, 5.5));
        }

        buildCombatArena() {
            const THREE = this.THREE;
            const waveSpeedBoost = 1 + (this.combatWave - 1) * 0.16;

            // Warzone Arid Valley Ground
            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(1020, 1020),
                new THREE.MeshStandardMaterial({ map: this.textures.dirtField(), roughness: 0.96 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains(1.25);
            this.buildHelipadComplex(0, 0, 0, 'FPV LAUNCH', false);

            // Dirt Supply Highways (Cross + Perimeter Road for Moving Convoys & Tanks)
            const roadNS = new THREE.Mesh(
                new THREE.PlaneGeometry(15, 360),
                new THREE.MeshStandardMaterial({
                    map: this.textures.dirtRoad(22),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -1,
                    polygonOffsetUnits: -1,
                })
            );
            roadNS.rotation.x = -Math.PI / 2;
            roadNS.position.set(0, 0.08, -100);
            roadNS.receiveShadow = true;

            const roadEW = new THREE.Mesh(
                new THREE.PlaneGeometry(15, 360),
                new THREE.MeshStandardMaterial({
                    map: this.textures.dirtRoad(22),
                    roughness: 0.92,
                    polygonOffset: true,
                    polygonOffsetFactor: -2,
                    polygonOffsetUnits: -2,
                })
            );
            roadEW.rotation.x = -Math.PI / 2;
            roadEW.rotation.z = Math.PI / 2;
            roadEW.position.set(0, 0.12, -105);
            roadEW.receiveShadow = true;
            this.worldGroup.add(roadNS, roadEW);

            // Reflective tactical drainage basin / rainwater pond for planar reflection in Combat Zone
            this.addAnimatedWaterSurface(-42, 0.14, -46, 32, 24, 'lake', 4, 4, 0.03, 0.02);

            // Blast craters & defensive concrete barricades along trenches
            const craterMat = new THREE.MeshStandardMaterial({
                color: 0x292520,
                roughness: 0.98,
                polygonOffset: true,
                polygonOffsetFactor: -3,
                polygonOffsetUnits: -3,
            });
            const barrierMat = new THREE.MeshStandardMaterial({ color: 0x78716c, roughness: 0.88 });
            const rand = mulberry32(7711);
            for (let i = 0; i < 18; i++) {
                const cx = (rand() - 0.5) * 210;
                const cz = -28 - rand() * 170;
                const crater = new THREE.Mesh(new THREE.CircleGeometry(2.5 + rand() * 3.8, 12), craterMat);
                crater.rotation.x = -Math.PI / 2;
                crater.position.set(cx, 0.16, cz);
                this.worldGroup.add(crater);
            }
            for (let i = -3; i <= 3; i++) {
                if (i === 0) continue;
                const bar = new THREE.Mesh(new THREE.BoxGeometry(5.5, 1.4, 1.1), barrierMat);
                bar.position.set(i * 14, 0.7, -58);
                bar.castShadow = true;
                this.worldGroup.add(bar);
            }

            // Surrounding Rocky Ridge Hills + Sparse Pines
            const hills = [
                [-128, -90, 52, 42],
                [132, -96, 56, 48],
                [-95, -185, 62, 54],
                [95, -188, 60, 52],
                [0, -215, 68, 58],
                [-145, 25, 48, 32],
                [145, 25, 48, 32],
            ];
            hills.forEach(([hx, hz, hr, hh]) => this.addHill(hx, hz, hr, hh, 0x6e6859, true));

            for (let i = 0; i < 52; i++) {
                const tx = (rand() - 0.5) * 240;
                const tz = -180 + rand() * 210;
                if (Math.abs(tx) < 16 || Math.abs(tz + 105) < 16 || Math.hypot(tx, tz) < 20) continue;
                this.addTree(tx, tz, 0.85 + rand() * 0.95);
            }

            // SPAWN 12 MECHANICAL 3D COMBAT TARGETS
            let tid = 1;
            const addTarget = (cfg) => {
                this.worldGroup.add(cfg.mesh);
                this.combatTargets.push({
                    id: tid++,
                    destroyed: false,
                    smokeTimer: 0,
                    ...cfg,
                });
            };

            // 1) 3 Main Battle Tanks (2 patrolling EW highway, 1 defending North Ridge)
            const tankSpecs = [
                { x: -35, z: -101, moving: true, axis: 'x', lane: -101, min: -125, max: 125, speed: 6.5 * waveSpeedBoost },
                { x: 45, z: -109, moving: true, axis: 'x', lane: -109, min: -125, max: 125, speed: -6.2 * waveSpeedBoost },
                { x: 0, z: -145, moving: false },
            ];
            tankSpecs.forEach((ts) => {
                const built = this.buildTankMesh();
                built.group.position.set(ts.x, 0, ts.z);
                addTarget({
                    type: 'tank',
                    label: 'TANK MBT',
                    points: 250,
                    pos: new THREE.Vector3(ts.x, 1.5, ts.z),
                    hitRadius: 5.5,
                    mesh: built.group,
                    turret: built.turret,
                    moving: Boolean(ts.moving),
                    axis: ts.axis,
                    lane: ts.lane,
                    min: ts.min,
                    max: ts.max,
                    speed: ts.speed || 0,
                    posVal: ts.x,
                    isJammer: false,
                });
            });

            // 2) 2 EW Radar Jammer Trucks (Emit FPV static jamming until destroyed!)
            [
                [-68, -74],
                [72, -138],
            ].forEach(([rx, rz]) => {
                const built = this.buildRadarTruckMesh();
                built.group.position.set(rx, 0, rz);
                built.group.rotation.y = rx < 0 ? 0.5 : -0.6;
                addTarget({
                    type: 'radar',
                    label: 'RADAR EW',
                    points: 300,
                    pos: new THREE.Vector3(rx, 2.4, rz),
                    hitRadius: 5.8,
                    mesh: built.group,
                    radarDish: built.radarDish,
                    moving: false,
                    isJammer: true,
                });
            });

            // 3) 2 SAM Rocket Launchers on Flanking Positions
            [
                [-64, -142],
                [68, -72],
            ].forEach(([sx, sz]) => {
                const built = this.buildSamLauncherMesh();
                built.group.position.set(sx, 0, sz);
                built.group.rotation.y = sx < 0 ? 0.4 : -0.4;
                addTarget({
                    type: 'sam',
                    label: 'SAM ROCKET',
                    points: 250,
                    pos: new THREE.Vector3(sx, 1.8, sz),
                    hitRadius: 5.5,
                    mesh: built.group,
                    moving: false,
                    isJammer: false,
                });
            });

            // 4) 3 Moving Logistics Convoy Trucks cruising North-South & East-West
            const convoySpecs = [
                { axis: 'z', lane: 3.8, posVal: -155, min: -175, max: -24, speed: 10.5 * waveSpeedBoost },
                { axis: 'z', lane: -3.8, posVal: -65, min: -175, max: -24, speed: -9.8 * waveSpeedBoost },
                { axis: 'x', lane: -105, posVal: -95, min: -135, max: 135, speed: 11.2 * waveSpeedBoost },
            ];
            convoySpecs.forEach((cs) => {
                const built = this.buildConvoyTruckMesh();
                const sx = cs.axis === 'x' ? cs.posVal : cs.lane;
                const sz = cs.axis === 'z' ? cs.posVal : cs.lane;
                built.group.position.set(sx, 0, sz);
                addTarget({
                    type: 'convoy',
                    label: 'KONVOI',
                    points: 200,
                    pos: new THREE.Vector3(sx, 1.6, sz),
                    hitRadius: 5.4,
                    mesh: built.group,
                    moving: true,
                    axis: cs.axis,
                    lane: cs.lane,
                    min: cs.min,
                    max: cs.max,
                    speed: cs.speed,
                    posVal: cs.posVal,
                    isJammer: false,
                });
            });

            // 5) 2 Fortified Command Bunkers & Ammo Depots
            [
                [-34, -162],
                [36, -162],
            ].forEach(([bx, bz]) => {
                const built = this.buildBunkerMesh();
                built.group.position.set(bx, 0, bz);
                addTarget({
                    type: 'bunker',
                    label: 'BUNKER HQ',
                    points: 350,
                    pos: new THREE.Vector3(bx, 2.4, bz),
                    hitRadius: 7.4,
                    mesh: built.group,
                    moving: false,
                    isJammer: false,
                    bigBlast: true,
                });
            });

            // 6) Urban Ruined Multi-Story Apartment District (FPV Urban Fly-Through & Courtyard Targets!)
            const aptSpecs = [
                { x: -34, z: -48, w: 22, fl: 4, d: 11, rot: 0, v: 0 },
                { x: 34, z: -48, w: 22, fl: 5, d: 11, rot: 0, v: 1 },
                { x: -46, z: -82, w: 24, fl: 4, d: 11, rot: Math.PI / 2, v: 2 },
                { x: 46, z: -82, w: 24, fl: 5, d: 11, rot: Math.PI / 2, v: 3 },
            ];
            aptSpecs.forEach((a) => {
                this.buildRuinedApartmentBlock(a.x, a.z, a.w, a.fl, a.d, a.rot, a.v);
            });

            // 2 Tactical Targets inside the Urban Apartment Courtyard & Rooftop OP
            const urbanPost = this.buildBunkerMesh();
            urbanPost.group.scale.set(0.75, 0.75, 0.75);
            urbanPost.group.position.set(-22, 0, -76);
            addTarget({
                type: 'bunker',
                label: 'POS APARTEMEN',
                points: 300,
                pos: new THREE.Vector3(-22, 2.0, -76),
                hitRadius: 6.2,
                mesh: urbanPost.group,
                moving: false,
                isJammer: false,
            });

            const rooftopRadar = this.buildRadarTruckMesh();
            rooftopRadar.group.scale.set(0.72, 0.72, 0.72);
            rooftopRadar.group.position.set(34, 17.5, -48);
            addTarget({
                type: 'radar',
                label: 'POS ATAP',
                points: 350,
                pos: new THREE.Vector3(34, 19.3, -48),
                hitRadius: 5.8,
                mesh: rooftopRadar.group,
                radarDish: rooftopRadar.radarDish,
                moving: false,
                isJammer: false,
            });

            this.totalCombatTargets = this.combatTargets.length;
            this.targetsDestroyed = 0;
            this.missionStatus = 'active';
        }

        spawnExplosion(pos, big) {
            const THREE = this.THREE;
            playExplosionAudio(this.sound.enabled, big);

            // 1. Expanding Fireball Sphere
            const fbMat = new THREE.MeshBasicMaterial({
                color: 0xff7b1c,
                transparent: true,
                opacity: 0.95,
            });
            const fb = new THREE.Mesh(new THREE.SphereGeometry(big ? 2.4 : 1.6, 12, 10), fbMat);
            fb.position.copy(pos);
            this.worldGroup.add(fb);

            // 2. Ground Shockwave Ring
            const ringMat = new THREE.MeshBasicMaterial({
                color: 0xfde047,
                transparent: true,
                opacity: 0.85,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            const ring = new THREE.Mesh(new THREE.RingGeometry(0.8, 2.2, 24), ringMat);
            ring.rotation.x = -Math.PI / 2;
            ring.position.set(pos.x, Math.max(0.2, pos.y * 0.25), pos.z);
            this.worldGroup.add(ring);

            this.explosions.push({
                fb,
                fbMat,
                ring,
                ringMat,
                life: 0,
                maxLife: big ? 1.15 : 0.85,
                maxScale: big ? 9.5 : 6.2,
            });

            // 3. Fiery Debris Spark Burst
            const count = big ? 38 : 24;
            const positions = new Float32Array(count * 3);
            const velocities = [];
            for (let i = 0; i < count; i++) {
                positions[i * 3] = pos.x;
                positions[i * 3 + 1] = pos.y + 0.5;
                positions[i * 3 + 2] = pos.z;
                const ang = Math.random() * Math.PI * 2;
                const spd = (big ? 10 : 7) + Math.random() * (big ? 18 : 13);
                velocities.push(new THREE.Vector3(Math.cos(ang) * spd, 7 + Math.random() * 14, Math.sin(ang) * spd));
            }
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
            const mat = new THREE.PointsMaterial({
                color: 0xfb923c,
                size: big ? 1.3 : 0.95,
                transparent: true,
                opacity: 1.0,
                map: this.textures.softGlow(),
                blending: THREE.AdditiveBlending,
                depthWrite: false,
            });
            const points = new THREE.Points(geo, mat);
            this.worldGroup.add(points);
            this.burstParticles.push({ points, velocities, life: 0, maxLife: big ? 1.25 : 0.95 });
        }

        charTargetWreck(target) {
            const THREE = this.THREE;
            target.destroyed = true;
            target.moving = false;

            const charMat = new THREE.MeshStandardMaterial({ color: 0x1c1c1e, roughness: 0.96, metalness: 0.1 });
            target.mesh.traverse((child) => {
                if (child.isMesh) {
                    child.material = charMat;
                } else if (child.isSprite) {
                    child.visible = false;
                }
            });

            // Attach 3 lightweight cycling dark smoke sprites rising from the wreck
            const cloudTex = this.textures.cloudPuff();
            for (let i = 0; i < 3; i++) {
                const smMat = new THREE.SpriteMaterial({
                    map: cloudTex,
                    color: 0x1f242b,
                    transparent: true,
                    opacity: 0.65,
                    depthWrite: false,
                });
                const sp = new THREE.Sprite(smMat);
                sp.position.set(target.pos.x, target.pos.y + 1.5, target.pos.z);
                sp.scale.set(5, 5, 1);
                this.worldGroup.add(sp);
                this.smokePuffs.push({
                    sprite: sp,
                    mat: smMat,
                    originX: target.pos.x,
                    originY: target.pos.y + 1.0,
                    originZ: target.pos.z,
                    phase: i / 3,
                });
            }
        }

        applyBlastDamage(originPos, blastRadius, isKamikaze) {
            let hitCount = 0;
            const hitNames = [];
            for (let i = 0; i < this.combatTargets.length; i++) {
                const t = this.combatTargets[i];
                if (t.destroyed) continue;
                const d = originPos.distanceTo(t.pos);
                if (d <= blastRadius + t.hitRadius * 0.55) {
                    this.charTargetWreck(t);
                    this.targetsDestroyed += 1;
                    this.combatScore += t.points;
                    hitCount += 1;
                    hitNames.push(t.label);
                    if (t.bigBlast) {
                        this.spawnExplosion(t.pos, true);
                    }
                }
            }

            if (hitCount > 0) {
                this.lastKillFeed = `HANCUR: ${hitNames.join(' + ')} (+${hitCount > 1 ? 'MULTI-KILL!' : 'HIT'})`;
                this.lastKillFeedTimer = 3.5;
                if (this.targetsDestroyed >= this.totalCombatTargets && !isKamikaze) {
                    this.missionStatus = 'victory';
                    playChime([660, 880, 1100, 1320], 0.1);
                }
                this.pushTelemetry(true);
            }
            return { hitCount, hitNames };
        }

        triggerKamikazeDetonate(reason) {
            if (this.simMode !== 'combat' || this.signalLostTimer > 0 || this.missionStatus !== 'active') return;
            const blastPos = this.pos.clone();
            this.spawnExplosion(blastPos, true);
            const res = this.applyBlastDamage(blastPos, 11.5, true);

            this.dronesRemaining = Math.max(0, this.dronesRemaining - 1);
            this.vel.set(0, 0, 0);
            this.airborne = false;
            this.signalLostTimer = 1.65;
            this.signalLostMessage =
                res.hitCount > 0
                    ? `TARGET HANCUR: ${res.hitNames.join(', ')}!`
                    : reason || 'DETONASI KAMIKAZE — MELUNCURKAN DRONE BARU...';
            this.pushTelemetry(true);
        }

        dropMunition() {
            if (this.simMode !== 'combat' || this.signalLostTimer > 0 || this.missionStatus !== 'active') return;
            if (!this.airborne || this.dropCooldown > 0) return;

            const THREE = this.THREE;
            this.dropCooldown = 1.05;

            const bomb = new THREE.Group();
            const body = new THREE.Mesh(
                new THREE.CylinderGeometry(0.11, 0.14, 0.62, 8),
                new THREE.MeshStandardMaterial({ color: 0x365314, roughness: 0.55, metalness: 0.4 })
            );
            bomb.add(body);
            const tip = new THREE.Mesh(
                new THREE.ConeGeometry(0.14, 0.24, 8),
                new THREE.MeshBasicMaterial({ color: 0xf59e0b })
            );
            tip.rotation.x = Math.PI;
            tip.position.y = -0.42;
            bomb.add(tip);

            bomb.position.set(this.pos.x, this.pos.y - 0.35, this.pos.z);
            this.worldGroup.add(bomb);
            this.droppedBombs.push({
                mesh: bomb,
                vel: new THREE.Vector3(this.vel.x * 0.72, Math.min(-1.5, this.vel.y - 1.5), this.vel.z * 0.72),
            });
            playChime([520, 340], 0.06);
        }

        setSimMode(mode) {
            if (mode === 'combat') {
                this.combatWave = 1;
                this.combatScore = 0;
                this.dronesRemaining = 10;
                this.armed = true;
                this.signalLostTimer = 0;
                this.signalLostMessage = '';
                this.missionStatus = 'active';
                this.lastKillFeed = '';
                this.buildArena('combat');
                this.deployFreshDrone();
            } else if (mode === 'beginner') {
                this.signalLostTimer = 0;
                this.signalLostMessage = '';
                this.ewJamStrength = 0;
                this.flightMode = 'mavic_gps';
                this.mavicSpeedTier = 'normal';
                this.windLevel = 0;
                this.cameraView = 'chase';
                this.buildArena('beginner');
                this.restartBeginner();
            } else {
                this.signalLostTimer = 0;
                this.signalLostMessage = '';
                this.ewJamStrength = 0;
                this.buildArena(this.lastTrainingArena || 'training');
                this.resetDrone();
            }
        }

        restartBeginner() {
            this.beginnerStepIndex = 0;
            this.beginnerProgress = 0;
            this.beginnerCompleted = false;
            this.beginnerToast = 'Selamat datang! Ikuti Tahap 1 untuk Lepas Landas.';
            this.beginnerToastTimer = 4.0;
            this._resetBeginnerStepCounters();
            this.resetDrone();
            this._syncBeginnerBeaconTarget();
            this.pushTelemetry(true);
        }

        skipBeginnerStep() {
            if (this.simMode !== 'beginner' || this.beginnerCompleted) return;
            this._completeCurrentBeginnerStep(true);
        }

        _resetBeginnerStepCounters() {
            this._begHoverTimer = 0;
            this._begStrafeLeftDone = false;
            this._begYawAccum = 0;
            this._begLastYaw = this.yawRad;
            this._begGimbalDone = false;
            this._begCamSwitched = false;
            this._begGatesStart = this.gatesPassed;
            this.beginnerProgress = 0;
        }

        _syncBeginnerBeaconTarget() {
            const step = BEGINNER_STEPS[this.beginnerStepIndex];
            if (!step) return;
            if (step.id === 'takeoff_hover') {
                this.beginnerTargetPos.set(0, 4.6, 0);
            } else if (step.id === 'pitch_forward') {
                this.beginnerTargetPos.set(0, 5.2, -18);
            } else if (step.id === 'roll_strafe') {
                this.beginnerTargetPos.set(this._begStrafeLeftDone ? 14 : -14, 5.2, -18);
            } else if (step.id === 'yaw_360' || step.id === 'gimbal_camera') {
                this.beginnerTargetPos.set(this.pos.x, Math.max(4.5, this.pos.y), this.pos.z);
            } else if (step.id === 'gates_combo') {
                const g = this.gates[Math.min(this.nextGateIndex, Math.max(0, this.gates.length - 1))];
                if (g) this.beginnerTargetPos.copy(g.pos);
            } else if (step.id === 'precision_landing') {
                this.beginnerTargetPos.set(0, 2.2, 0);
            }
            if (this.beginnerBeaconGroup) {
                this.beginnerBeaconGroup.visible =
                    !this.beginnerCompleted && step.id !== 'yaw_360' && step.id !== 'gimbal_camera' && step.id !== 'gates_combo';
                this.beginnerBeaconGroup.position.copy(this.beginnerTargetPos);
            }
        }

        _completeCurrentBeginnerStep(skipped) {
            const cur = BEGINNER_STEPS[this.beginnerStepIndex];
            if (!skipped && cur) {
                this.spawnGateBurst(this.pos.clone().add(new this.THREE.Vector3(0, 0.5, 0)));
                this.sound.playStepCompleteChime();
                this.beginnerToast = `✓ Tahap ${cur.number} Selesai: ${cur.title}!`;
                this.beginnerToastTimer = 3.2;
            }
            if (this.beginnerStepIndex + 1 >= BEGINNER_STEPS.length) {
                this.beginnerCompleted = true;
                this.beginnerProgress = 100;
                this.beginnerToast = 'LULUS AKADEMI PILOT PEMULA! Siap lanjut ke Latihan Gate & FPV!';
                this.beginnerToastTimer = 6.0;
                if (this.beginnerBeaconGroup) this.beginnerBeaconGroup.visible = false;
                this.spawnGateBurst(new this.THREE.Vector3(0, 4.5, 0));
                this.spawnGateBurst(new this.THREE.Vector3(-4, 5.2, -3));
                this.spawnGateBurst(new this.THREE.Vector3(4, 5.2, -3));
                this.sound.playVictoryFanfare();
            } else {
                this.beginnerStepIndex += 1;
                if (BEGINNER_STEPS[this.beginnerStepIndex].id === 'gates_combo') {
                    this.nextGateIndex = 0;
                    this.gates.forEach((g) => {
                        g.passed = false;
                    });
                    this.updateGateVisuals();
                }
                this._resetBeginnerStepCounters();
                this._syncBeginnerBeaconTarget();
            }
            this.pushTelemetry(true);
        }

        stepBeginnerTutorial(dt) {
            if (this.beginnerToastTimer > 0) {
                this.beginnerToastTimer = Math.max(0, this.beginnerToastTimer - dt);
                if (this.beginnerToastTimer === 0 && !this.beginnerCompleted) {
                    this.beginnerToast = '';
                }
            }
            if (this.beginnerCompleted) return;
            const step = BEGINNER_STEPS[this.beginnerStepIndex];
            if (!step) return;

            const alt = Math.max(0, this.pos.y - 0.45);
            if (step.id === 'takeoff_hover') {
                if (this.airborne && alt >= 3.0) {
                    this._begHoverTimer += dt;
                    this.beginnerProgress = Math.min(100, 40 + Math.round((this._begHoverTimer / 1.8) * 60));
                    if (this._begHoverTimer >= 1.8) {
                        this._completeCurrentBeginnerStep(false);
                    }
                } else {
                    const climbPct = Math.min(40, Math.round((alt / 3.0) * 40));
                    this.beginnerProgress = Math.max(climbPct, this.beginnerProgress > 40 ? 40 : climbPct);
                }
            } else if (step.id === 'pitch_forward') {
                const dist = this.pos.distanceTo(this.beginnerTargetPos);
                this.beginnerProgress = Math.min(99, Math.max(0, Math.round((1 - dist / 20) * 100)));
                if (dist <= 4.8) {
                    this._completeCurrentBeginnerStep(false);
                }
            } else if (step.id === 'roll_strafe') {
                const dist = this.pos.distanceTo(this.beginnerTargetPos);
                if (!this._begStrafeLeftDone) {
                    this.beginnerProgress = Math.min(49, Math.max(0, Math.round((1 - dist / 18) * 50)));
                    if (dist <= 5.0) {
                        this._begStrafeLeftDone = true;
                        this.spawnGateBurst(this.beginnerTargetPos.clone());
                        this.sound.playStepCompleteChime();
                        this.beginnerToast = 'Bagus! Sekarang geser ke cincin kanan dengan [→]';
                        this.beginnerToastTimer = 3.2;
                        this._syncBeginnerBeaconTarget();
                        this.pushTelemetry(true);
                    }
                } else {
                    this.beginnerProgress = Math.min(99, 50 + Math.max(0, Math.round((1 - dist / 28) * 50)));
                    if (dist <= 5.2) {
                        this._completeCurrentBeginnerStep(false);
                    }
                }
            } else if (step.id === 'yaw_360') {
                let dy = this.yawRad - this._begLastYaw;
                while (dy > Math.PI) dy -= Math.PI * 2;
                while (dy < -Math.PI) dy += Math.PI * 2;
                this._begLastYaw = this.yawRad;
                if (this.airborne) {
                    this._begYawAccum += Math.abs(dy);
                }
                const targetRad = (320 * Math.PI) / 180;
                this.beginnerProgress = Math.min(100, Math.round((this._begYawAccum / targetRad) * 100));
                if (this._begYawAccum >= targetRad) {
                    this._completeCurrentBeginnerStep(false);
                }
            } else if (step.id === 'gimbal_camera') {
                if (this.gimbalPitchDeg <= -30) this._begGimbalDone = true;
                const p1 = this._begGimbalDone ? 50 : Math.min(48, Math.round((Math.max(0, -this.gimbalPitchDeg - 8) / 22) * 50));
                const p2 = this._begCamSwitched ? 50 : 0;
                this.beginnerProgress = p1 + p2;
                if (this._begGimbalDone && this._begCamSwitched) {
                    this._completeCurrentBeginnerStep(false);
                }
            } else if (step.id === 'gates_combo') {
                const done = Math.max(0, this.gatesPassed - this._begGatesStart);
                this.beginnerProgress = Math.min(100, Math.round((done / Math.max(1, this.gates.length)) * 100));
                this._syncBeginnerBeaconTarget();
                if (done >= this.gates.length) {
                    this._completeCurrentBeginnerStep(false);
                }
            } else if (step.id === 'precision_landing') {
                const hDist = Math.hypot(this.pos.x, this.pos.z);
                if (!this.airborne && hDist <= 5.4) {
                    this._completeCurrentBeginnerStep(false);
                } else {
                    const horizScore = clamp(1 - hDist / 35, 0, 1) * 60;
                    const altScore = hDist <= 6.5 ? clamp(1 - alt / 8, 0, 1) * 38 : 0;
                    this.beginnerProgress = Math.min(98, Math.round(horizScore + altScore));
                }
            }
        }

        toggleArmed() {
            this.armed = !this.armed;
            if (this.armed && this.sound && this.sound.enabled) {
                this.sound.playArmChime();
            } else {
                playChime(this.armed ? [740, 1080] : [480, 320], 0.06);
            }
            this.pushTelemetry(true);
        }

        nextCombatWave() {
            this.combatWave += 1;
            this.dronesRemaining = 10;
            this.armed = true;
            this.signalLostTimer = 0;
            this.signalLostMessage = '';
            this.missionStatus = 'active';
            this.buildArena('combat');
            this.deployFreshDrone();
        }

        restartCombatMission() {
            this.combatWave = 1;
            this.combatScore = 0;
            this.dronesRemaining = 10;
            this.armed = true;
            this.signalLostTimer = 0;
            this.signalLostMessage = '';
            this.missionStatus = 'active';
            this.lastKillFeed = '';
            this.buildArena('combat');
            this.deployFreshDrone();
        }

        deployFreshDrone() {
            this.pos.set(0, 0.45, 0);
            this.vel.set(0, 0, 0);
            this.quat.identity();
            this.fpvSmoothQuat.identity();
            this.yawRad = 0;
            this.pitchRad = 0;
            this.rollRad = 0;
            this.gimbalPitchDeg = this.flightMode === 'mavic_gps' ? -10 : 0;
            this.smoothGimbalPitchDeg = this.gimbalPitchDeg;
            this.smoothSticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.batteryPct = 100;
            this.airborne = false;
            this.crashed = false;
            this.crashMessage = '';
            this.landedScore = '';
            this.ewJamStrength = 0;
            this.cameraSnapPending = true;
            this.syncDroneTransform(0.016);
            this.pushTelemetry(true);
        }

        // =========================================================================
        // GAMEPLAY, STATE, PHYSICS & CAMERA
        // =========================================================================

        updateGateVisuals() {
            this.gates.forEach((g, idx) => {
                if (idx === this.nextGateIndex) {
                    g.mat.color.setHex(0x22c55e);
                    g.mat.emissive.setHex(0x16a34a);
                    g.mat.emissiveIntensity = 1.1;
                    g.haloMat.color.setHex(0x4ade80);
                    g.haloMat.opacity = 0.16;
                    if (this.beaconMesh) {
                        this.beaconMesh.position.set(g.pos.x, 45, g.pos.z);
                    }
                } else if (g.passed) {
                    g.mat.color.setHex(0x64748b);
                    g.mat.emissive.setHex(0x0f172a);
                    g.mat.emissiveIntensity = 0.15;
                    g.haloMat.opacity = 0.02;
                } else {
                    g.mat.color.setHex(0x38bdf8);
                    g.mat.emissive.setHex(0x0284c7);
                    g.mat.emissiveIntensity = 0.65;
                    g.haloMat.color.setHex(0x38bdf8);
                    g.haloMat.opacity = 0.07;
                }
            });
        }

        resetDrone() {
            this.pos.set(0, 0.45, 0);
            this.vel.set(0, 0, 0);
            this.quat.identity();
            this.fpvSmoothQuat.identity();
            this.yawRad = 0;
            this.pitchRad = 0;
            this.rollRad = 0;
            this.gimbalPitchDeg = this.flightMode === 'mavic_gps' ? -10 : 0;
            this.smoothGimbalPitchDeg = this.gimbalPitchDeg;
            this.smoothSticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.batteryPct = 100;
            this.airborne = false;
            this.crashed = false;
            this.crashMessage = '';
            this.landedScore = '';
            this.nextGateIndex = 0;
            this.gatesPassed = 0;
            this.lapStartedAt = null;
            this.lapElapsedSec = 0;
            this.levelCompleted = false;
            this.completedLapTime = null;
            this.cameraSnapPending = true;
            this.gates.forEach((g) => {
                g.passed = false;
            });
            this.updateGateVisuals();
            this.syncDroneTransform(0.016);
            this.pushTelemetry(true);
        }

        setFlightMode(mode) {
            this.flightMode = mode;
            if (mode === 'mavic_gps') {
                const euler = new this.THREE.Euler().setFromQuaternion(this.quat, 'YXZ');
                this.yawRad = euler.y;
                this.pitchRad = 0;
                this.rollRad = 0;
                this.quat.setFromEuler(new this.THREE.Euler(0, this.yawRad, 0, 'YXZ'));
            }
            this.pushTelemetry(true);
        }

        setArena(arenaName) {
            this.bestLapSec = null;
            this.buildArena(arenaName);
            this.resetDrone();
        }

        nextLevel() {
            const meta = getLevelMeta(this.arena);
            if (meta.nextKey) {
                this.setArena(meta.nextKey);
            } else {
                this.setArena(LEVELS[0].key);
            }
        }

        dismissLevelBanner() {
            this.levelCompleted = false;
            this.pushTelemetry(true);
        }

        setCameraView(view) {
            this.cameraView = view;
            this.cameraSnapPending = true;
            if (this.simMode === 'beginner') {
                this._begCamSwitched = true;
            }
            this.pushTelemetry(true);
        }

        setMavicSpeedTier(tier) {
            this.mavicSpeedTier = tier;
            this.pushTelemetry(true);
        }

        setWindLevel(mps) {
            this.windLevel = Number(mps) || 0;
            this.pushTelemetry(true);
        }

        setFpvUptilt(deg) {
            this.fpvUptiltDeg = clamp(Number(deg) || 20, 0, 45);
            this.pushTelemetry(true);
        }

        setQuality(qualityKey) {
            if (!QUALITY_PRESETS[qualityKey] || qualityKey === this.quality) return;
            const prevQuality = this.quality;
            this.quality = qualityKey;
            const preset = QUALITY_PRESETS[qualityKey];
            saveGfxPrefs({
                quality: this.quality,
                timeOfDay: this.timeOfDay,
                colorGrade: this.colorGrade,
                motionBlur: this.motionBlurEnabled,
            });

            this._adaptiveScale = this.isSoftwareGpu ? 0.65 : 1.0;
            this._lowFpsStreak = 0;
            this._highFpsStreak = 0;
            if (this.camera) {
                this.camera.far = this.quality === 'ultra' ? 1200 : 780;
                this.camera.updateProjectionMatrix();
            }
            if (this.renderer) {
                const baseDpr = Math.min(window.devicePixelRatio || 1, preset.maxDpr);
                this.renderer.setPixelRatio(Math.max(0.5, baseDpr * this._adaptiveScale));
                this.renderer.shadowMap.enabled = preset.shadows !== false && !this.isSoftwareGpu;
                this.renderer.shadowMap.type = this.quality === 'ultra' ? this.THREE.PCFSoftShadowMap : this.THREE.PCFShadowMap;
                this.renderer.shadowMap.autoUpdate = this.quality === 'ultra';
                this.renderer.shadowMap.needsUpdate = true;
            }
            if (this.textures && this.renderer) {
                const maxAniso = Math.min(preset.anisotropy, this.renderer.capabilities.getMaxAnisotropy() || 4);
                this.textures.setAnisotropy(maxAniso);
                if (this.pbrLib) this.pbrLib.setAnisotropy(maxAniso);
            }
            if (this.planarWater) {
                this.planarWater.setQuality(this.quality);
            }
            if (this.postFx && this.containerEl) {
                this.postFx.setQuality(
                    this.quality,
                    Math.max(1, this.containerEl.clientWidth),
                    Math.max(1, this.containerEl.clientHeight)
                );
            }
            if (this.sunLight) {
                this.sunLight.castShadow = preset.shadows !== false;
                this.sunLight.shadow.mapSize.set(preset.shadowMapSize, preset.shadowMapSize);
                this.sunLight.shadow.radius = preset.shadowRadius || 2.6;
                const d = preset.shadowFrustum;
                this.sunLight.shadow.camera.left = -d;
                this.sunLight.shadow.camera.right = d;
                this.sunLight.shadow.camera.top = d;
                this.sunLight.shadow.camera.bottom = -d;
                this.sunLight.shadow.camera.updateProjectionMatrix();
                if (this.sunLight.shadow.map) {
                    this.sunLight.shadow.map.dispose();
                    this.sunLight.shadow.map = null;
                }
            }
            this.rebuildClouds();
            this.buildAirParticles();
            if ((prevQuality === 'ultra') !== (this.quality === 'ultra')) {
                this.buildArena(this.arena);
            } else {
                this.applyAtmosphere(this.timeOfDay);
            }
            this.pushTelemetry(true);
        }

        setTimeOfDay(tod) {
            if (!ATMOSPHERE_THEMES[tod]) return;
            this.timeOfDay = tod;
            saveGfxPrefs({
                quality: this.quality,
                timeOfDay: this.timeOfDay,
                colorGrade: this.colorGrade,
                motionBlur: this.motionBlurEnabled,
            });
            this.applyAtmosphere(tod);
            this.pushTelemetry(true);
        }

        setColorGrade(grade) {
            const valid = ['cinematic', 'tactical', 'natural', 'dramatic'];
            if (!valid.includes(grade)) return;
            this.colorGrade = grade;
            saveGfxPrefs({
                quality: this.quality,
                timeOfDay: this.timeOfDay,
                colorGrade: this.colorGrade,
                motionBlur: this.motionBlurEnabled,
            });
            if (this.postFx) {
                this.postFx.setColorGrade(grade);
            }
            if (this.quality !== 'ultra') {
                this.applyAtmosphere(this.timeOfDay);
            }
            this.pushTelemetry(true);
        }

        setMotionBlur(enabled) {
            this.motionBlurEnabled = Boolean(enabled);
            saveGfxPrefs({
                quality: this.quality,
                timeOfDay: this.timeOfDay,
                colorGrade: this.colorGrade,
                motionBlur: this.motionBlurEnabled,
            });
            if (this.postFx) {
                this.postFx.setMotionBlur(this.motionBlurEnabled);
            }
            this.pushTelemetry(true);
        }

        setRealCamOptics(on) {
            this.setColorGrade(on ? 'cinematic' : 'natural');
            if (!this.renderer) return;
            const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
            this.renderer.toneMapping = on ? this.THREE.ACESFilmicToneMapping : this.THREE.LinearToneMapping;
            this.renderer.toneMappingExposure = (theme.exposure + preset.exposureBoost) * (on ? 0.98 : 1.06);
        }

        setSoundEnabled(on) {
            this.sound.setEnabled(on);
        }

        updateCalibration(partial) {
            this.calibration = { ...this.calibration, ...partial };
            saveCalibration(this.calibration);
            this.pushTelemetry(true);
        }

        resetCalibration() {
            this.calibration = { ...DEFAULT_CALIBRATION };
            saveCalibration(this.calibration);
            this.pushTelemetry(true);
        }

        setSerialRemoteInput(connected, name, axes) {
            this.serialInput = {
                connected: Boolean(connected),
                name: name || 'DJI Remote USB Serial',
                axes: Array.isArray(axes) ? axes : [],
            };
        }

        handleKeyDown(e) {
            const tag = (e.target && e.target.tagName ? e.target.tagName : '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

            this.keys[e.code] = true;
            if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Space'].includes(e.code)) {
                e.preventDefault();
            }
            if (e.repeat) return;
            if (e.code === 'KeyR') {
                if (this.simMode === 'combat') {
                    this.deployFreshDrone();
                } else {
                    this.resetDrone();
                }
            } else if (e.code === 'KeyF' && this.simMode === 'combat') {
                this.toggleArmed();
            } else if (e.code === 'KeyG' && this.simMode === 'combat') {
                this.dropMunition();
            } else if (e.code === 'KeyX' && this.simMode === 'combat') {
                if (this.armed) this.triggerKamikazeDetonate('DETONASI MANUAL!');
            } else if (e.code === 'KeyC') {
                const order = ['fpv', 'chase', 'los'];
                this.setCameraView(order[(order.indexOf(this.cameraView) + 1) % order.length]);
            } else if (e.code === 'KeyM') {
                const modes = ['mavic_gps', 'fpv_angle', 'fpv_acro'];
                this.setFlightMode(modes[(modes.indexOf(this.flightMode) + 1) % modes.length]);
            }
        }

        handleKeyUp(e) {
            this.keys[e.code] = false;
        }

        handleResize() {
            if (!this.renderer || !this.camera || !this.containerEl) return;
            const w = Math.max(1, this.containerEl.clientWidth);
            const h = Math.max(1, this.containerEl.clientHeight);
            this.camera.aspect = w / h;
            this.camera.updateProjectionMatrix();
            this.renderer.setSize(w, h);
            if (this.postFx) {
                this.postFx.resize(w, h);
            }
        }

        readInputs(dt) {
            let thr = (this.keys['KeyW'] ? 1 : 0) - (this.keys['KeyS'] ? 1 : 0);
            let yaw = (this.keys['KeyD'] ? 1 : 0) - (this.keys['KeyA'] ? 1 : 0);
            let pitch = (this.keys['ArrowUp'] ? 1 : 0) - (this.keys['ArrowDown'] ? 1 : 0);
            let roll = (this.keys['ArrowRight'] ? 1 : 0) - (this.keys['ArrowLeft'] ? 1 : 0);

            if (this.keys['KeyE']) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg - 48 * dt, -90, 15);
            if (this.keys['KeyQ']) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg + 48 * dt, -90, 15);

            if (this.keys['Space'] && this.flightMode === 'mavic_gps') {
                this.vel.multiplyScalar(Math.exp(-7 * dt));
            }

            const c = this.calibration;
            const pads = navigator.getGamepads ? navigator.getGamepads() : [];
            let activePad = null;
            for (let i = 0; i < pads.length; i++) {
                if (pads[i] && pads[i].connected) {
                    activePad = pads[i];
                    break;
                }
            }

            if (this.serialInput && this.serialInput.connected) {
                const ax = this.serialInput.axes || [];
                this.rawGamepad = {
                    connected: true,
                    name: this.serialInput.name || 'DJI Remote USB Serial',
                    axes: ax.map((v) => Number((v || 0).toFixed(3))),
                    buttonsCount: 0,
                    source: 'dji_serial',
                };

                const readAxis = (idx, invert) => {
                    const raw = typeof ax[idx] === 'number' ? ax[idx] : 0;
                    return applyDeadzoneAndExpo(invert ? -raw : raw, c.deadzone, c.expo);
                };

                const sThr = readAxis(c.throttleAxis, c.invertThrottle);
                const sYaw = readAxis(c.yawAxis, c.invertYaw);
                const sPitch = readAxis(c.pitchAxis, c.invertPitch);
                const sRoll = readAxis(c.rollAxis, c.invertRoll);

                if (Math.abs(sThr) > 0 || !c.centeredThrottle) thr = sThr;
                if (Math.abs(sYaw) > 0) yaw = sYaw;
                if (Math.abs(sPitch) > 0) pitch = sPitch;
                if (Math.abs(sRoll) > 0) roll = sRoll;

                if (typeof ax[4] === 'number' && Math.abs(ax[4]) > 0.08) {
                    this.gimbalPitchDeg = clamp(this.gimbalPitchDeg + ax[4] * 55 * dt, -90, 15);
                }
            } else if (activePad) {
                const ax = activePad.axes || [];
                this.rawGamepad = {
                    connected: true,
                    name: activePad.id || 'USB Remote Controller',
                    axes: Array.from(ax).map((v) => Number((v || 0).toFixed(3))),
                    buttonsCount: (activePad.buttons || []).length,
                    source: 'gamepad',
                };

                const readAxis = (idx, invert) => {
                    const raw = typeof ax[idx] === 'number' ? ax[idx] : 0;
                    return applyDeadzoneAndExpo(invert ? -raw : raw, c.deadzone, c.expo);
                };

                const gThr = readAxis(c.throttleAxis, c.invertThrottle);
                const gYaw = readAxis(c.yawAxis, c.invertYaw);
                const gPitch = readAxis(c.pitchAxis, c.invertPitch);
                const gRoll = readAxis(c.rollAxis, c.invertRoll);

                if (Math.abs(gThr) > 0 || !c.centeredThrottle) thr = gThr;
                if (Math.abs(gYaw) > 0) yaw = gYaw;
                if (Math.abs(gPitch) > 0) pitch = gPitch;
                if (Math.abs(gRoll) > 0) roll = gRoll;

                if (activePad.buttons[4]?.pressed) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg + 45 * dt, -90, 15);
                if (activePad.buttons[5]?.pressed) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg - 45 * dt, -90, 15);
                if (activePad.buttons[3]?.pressed) this.resetDrone();
            } else {
                this.rawGamepad = { connected: false, name: '', axes: [], buttonsCount: 0, source: 'none' };
            }

            this.sticks = {
                throttle: clamp(thr, -1, 1),
                yaw: clamp(yaw, -1, 1),
                pitch: clamp(pitch, -1, 1),
                roll: clamp(roll, -1, 1),
            };

            const stickSmoothRate =
                this.flightMode === 'mavic_gps'
                    ? this.mavicSpeedTier === 'sport'
                        ? 24.0
                        : 11.5
                    : this.flightMode === 'fpv_angle'
                    ? 19.0
                    : 26.0;
            const alpha = dampFactor(stickSmoothRate, dt);
            this.smoothSticks.throttle = lerp(this.smoothSticks.throttle, this.sticks.throttle, alpha);
            this.smoothSticks.yaw = lerp(this.smoothSticks.yaw, this.sticks.yaw, alpha);
            this.smoothSticks.pitch = lerp(this.smoothSticks.pitch, this.sticks.pitch, alpha);
            this.smoothSticks.roll = lerp(this.smoothSticks.roll, this.sticks.roll, alpha);

            this.smoothGimbalPitchDeg = lerp(this.smoothGimbalPitchDeg, this.gimbalPitchDeg, dampFactor(9.5, dt));
        }

        stepPhysics(dt, nowMs) {
            this.simClockSec += dt;
            if (this.dropCooldown > 0) this.dropCooldown = Math.max(0, this.dropCooldown - dt);
            if (this.lastKillFeedTimer > 0) {
                this.lastKillFeedTimer = Math.max(0, this.lastKillFeedTimer - dt);
                if (this.lastKillFeedTimer === 0) this.lastKillFeed = '';
            }

            // Handle post-kamikaze SIGNAL LOST countdown & auto-redeploy
            if (this.simMode === 'combat' && this.signalLostTimer > 0) {
                this.signalLostTimer = Math.max(0, this.signalLostTimer - dt);
                this.stepCombatEntities(dt);
                if (this.signalLostTimer === 0) {
                    this.signalLostMessage = '';
                    if (this.targetsDestroyed >= this.totalCombatTargets) {
                        this.missionStatus = 'victory';
                        playChime([660, 880, 1100, 1320], 0.1);
                        this.pushTelemetry(true);
                    } else if (this.dronesRemaining > 0) {
                        this.deployFreshDrone();
                    } else {
                        this.missionStatus = 'out_of_drones';
                        this.pushTelemetry(true);
                    }
                }
                return;
            }

            if (this.crashed || (this.simMode === 'combat' && this.missionStatus !== 'active')) {
                this.vel.multiplyScalar(Math.exp(-4.5 * dt));
                if (this.simMode === 'combat') this.stepCombatEntities(dt);
                return;
            }

            const { throttle, yaw, pitch, roll } = this.smoothSticks;

            const windX =
                this.windLevel > 0
                    ? (Math.sin(nowMs * 0.0007) * 0.65 + Math.sin(nowMs * 0.0019) * 0.35) * this.windLevel * 0.45
                    : 0;
            const windZ =
                this.windLevel > 0
                    ? (Math.cos(nowMs * 0.0005) * 0.65 + Math.cos(nowMs * 0.0014) * 0.35) * this.windLevel * 0.38
                    : 0;

            if (this.flightMode === 'mavic_gps') {
                const isSport = this.mavicSpeedTier === 'sport';
                const tierMap = {
                    tripod: { maxHoriz: 7.5, maxVert: 3.6, yawRate: 1.05, tilt: 0.16, accel: 3.8, vertAccel: 5.4, attRate: 8.0 },
                    normal: { maxHoriz: 16.5, maxVert: 6.5, yawRate: 1.85, tilt: 0.32, accel: 4.9, vertAccel: 5.8, attRate: 9.0 },
                    sport: { maxHoriz: 42.0, maxVert: 18.0, yawRate: 3.65, tilt: 0.82, accel: 12.5, vertAccel: 11.5, attRate: 18.5 },
                };
                const t = tierMap[this.mavicSpeedTier] || tierMap.normal;

                this.yawRad -= yaw * t.yawRate * dt;
                const fwdX = -Math.sin(this.yawRad);
                const fwdZ = -Math.cos(this.yawRad);
                const rightX = Math.cos(this.yawRad);
                const rightZ = -Math.sin(this.yawRad);

                const targetVx = (fwdX * pitch + rightX * roll) * t.maxHoriz + windX * (isSport ? 0.16 : 0.25);
                const targetVz = (fwdZ * pitch + rightZ * roll) * t.maxHoriz + windZ * (isSport ? 0.16 : 0.25);
                const targetVy = throttle * t.maxVert;

                const horizBlend = dampFactor(t.accel, dt);
                const vertBlend = dampFactor(t.vertAccel, dt);
                this.vel.x = lerp(this.vel.x, targetVx, horizBlend);
                this.vel.z = lerp(this.vel.z, targetVz, horizBlend);
                this.vel.y = lerp(this.vel.y, targetVy, vertBlend);

                const hoverSwayP = this.airborne && !isSport ? Math.sin(this.simClockSec * 1.9) * 0.007 : 0;
                const hoverSwayR = this.airborne && !isSport ? Math.cos(this.simClockSec * 1.55) * 0.007 : 0;
                const attBlend = dampFactor(t.attRate, dt);
                const yawBankAssist = isSport ? -yaw * 0.18 : 0;
                this.pitchRad = lerp(this.pitchRad, -pitch * t.tilt + hoverSwayP, attBlend);
                this.rollRad = lerp(this.rollRad, -roll * t.tilt + yawBankAssist + hoverSwayR, attBlend);
                this._eTmp1.set(this.pitchRad, this.yawRad, this.rollRad, 'YXZ');
                this.quat.setFromEuler(this._eTmp1);
            } else if (this.flightMode === 'fpv_angle') {
                const maxTilt = 0.84;
                this.yawRad -= yaw * 3.1 * dt;
                const attBlend = dampFactor(11.5, dt);
                this.pitchRad = lerp(this.pitchRad, -pitch * maxTilt, attBlend);
                this.rollRad = lerp(this.rollRad, -roll * maxTilt, attBlend);
                this._eTmp1.set(this.pitchRad, this.yawRad, this.rollRad, 'YXZ');
                this.quat.setFromEuler(this._eTmp1);

                const thr01 = this.calibration.centeredThrottle
                    ? clamp(0.45 + throttle * 0.55, 0, 1)
                    : clamp((throttle + 1) * 0.5, 0, 1);

                const upVec = this._vTmp1.set(0, 1, 0).applyQuaternion(this.quat);
                this.vel.addScaledVector(upVec, thr01 * 24.5 * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.35 * dt;
                this.vel.z += windZ * 0.35 * dt;
                this.vel.multiplyScalar(Math.exp(-0.68 * dt));
            } else {
                const ratePitch = 5.4;
                const rateRoll = 5.8;
                const rateYaw = 4.2;

                this._eTmp1.set(-pitch * ratePitch * dt, -yaw * rateYaw * dt, -roll * rateRoll * dt, 'YXZ');
                this._qTmp1.setFromEuler(this._eTmp1);
                this.quat.multiply(this._qTmp1).normalize();

                const thr01 = this.calibration.centeredThrottle
                    ? clamp(0.44 + throttle * 0.56, 0, 1)
                    : clamp((throttle + 1) * 0.5, 0, 1);

                const upVec = this._vTmp1.set(0, 1, 0).applyQuaternion(this.quat);
                this.vel.addScaledVector(upVec, thr01 * 28.0 * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.45 * dt;
                this.vel.z += windZ * 0.45 * dt;
                this.vel.multiplyScalar(Math.exp(-0.46 * dt));
            }

            this.pos.addScaledVector(this.vel, dt);
            this.pos.x = clamp(this.pos.x, -260, 260);
            this.pos.z = clamp(this.pos.z, -260, 260);
            this.pos.y = clamp(this.pos.y, 0.42, 170);

            // Elevated Rooftop / Offshore Helipad Landing Support
            let onElevatedPad = false;
            for (let i = 0; i < this.landingPads.length; i++) {
                const pad = this.landingPads[i];
                if (
                    Math.hypot(this.pos.x - pad.x, this.pos.z - pad.z) <= pad.radius &&
                    this.pos.y >= pad.y - 0.5 &&
                    this.pos.y <= pad.y + 0.65 &&
                    this.vel.y <= 0.4
                ) {
                    if (this.airborne && Math.abs(this.vel.y) < 5.5) {
                        this.landedScore = 'PENDARATAN PRESISI DI ' + pad.label + '!';
                        playChime([660, 880, 1180], 0.08);
                    }
                    this.pos.y = pad.y + 0.32;
                    if (this.vel.y < 0) this.vel.y = 0;
                    const fric = Math.exp(-9.0 * dt);
                    this.vel.x *= fric;
                    this.vel.z *= fric;
                    this.airborne = false;
                    onElevatedPad = true;
                    break;
                }
            }

            // Ground / Sea Level Contact
            if (!onElevatedPad) {
                if (this.pos.y <= 0.45) {
                    const impactSpeed = Math.abs(this.vel.y);
                    // Kamikaze high-speed ground strike near target when ARMED
                    if (this.simMode === 'combat' && this.armed && this.airborne && (impactSpeed > 5.0 || this.vel.length() > 11)) {
                        const nearTarget = this.combatTargets.some(
                            (t) => !t.destroyed && this.pos.distanceTo(t.pos) <= 13.0
                        );
                        if (nearTarget) {
                            this.triggerKamikazeDetonate('IMPACT DEKAT TARGET!');
                            return;
                        }
                    }
                    if (this.airborne && impactSpeed > 9.5 && this.flightMode !== 'mavic_gps') {
                        if (this.simMode === 'combat' && this.armed) {
                            this.triggerKamikazeDetonate('IMPACT TANAH — DRONE MELEDAK!');
                            return;
                        }
                        this.triggerCrash('HARD IMPACT PERMUKAAN! Tekan R untuk Reset.');
                        return;
                    }
                    if (this.airborne) {
                        this.sound.playTouchdownThump();
                    }
                    if (this.airborne && Math.hypot(this.pos.x, this.pos.z) <= 5.2 && impactSpeed < 5.5) {
                        this.landedScore = 'PENDARATAN PRESISI DI HELIPAD H!';
                        playChime([660, 880, 1100], 0.08);
                    }
                    this.pos.y = 0.45;
                    if (this.vel.y < 0) this.vel.y = 0;
                    const fric = Math.exp(-9.0 * dt);
                    this.vel.x *= fric;
                    this.vel.z *= fric;
                    this.airborne = false;
                } else {
                    this.airborne = true;
                    this.landedScore = '';
                    if (!this.lapStartedAt) {
                        this.lapStartedAt = performance.now();
                    }
                }
            }

            // Beginner Academy 7-Step Evaluation
            if (this.simMode === 'beginner') {
                this.stepBeginnerTutorial(dt);
            }

            // Combat Mode Target Hit Detection, EW Jamming & Dropped Munitions
            if (this.simMode === 'combat') {
                this.stepCombatEntities(dt);
                if (this.signalLostTimer > 0) return;
            }

            // Obstacle Colliders (skip when cleanly perched on rooftop helipad)
            if (!onElevatedPad) {
                for (let i = 0; i < this.colliders.length; i++) {
                    const b = this.colliders[i];
                    if (
                        this.pos.x > b.minX &&
                        this.pos.x < b.maxX &&
                        this.pos.y > b.minY &&
                        this.pos.y < b.maxY &&
                        this.pos.z > b.minZ &&
                        this.pos.z < b.maxZ
                    ) {
                        if (this.vel.length() > 7.5 && this.flightMode !== 'mavic_gps') {
                            this.triggerCrash('TERTABRAK BANGUNAN / RINTANGAN! Tekan R untuk Reset.');
                            return;
                        }
                        this.pos.addScaledVector(this.vel, -dt * 1.8);
                        this.vel.multiplyScalar(-0.35);
                    }
                }
            }

            // Gate Checkpoint + Level Completion Banner (in Beginner Mode, gates only score on Step 6!)
            const gatesEnabled =
                this.simMode !== 'beginner' ||
                (BEGINNER_STEPS[this.beginnerStepIndex] && BEGINNER_STEPS[this.beginnerStepIndex].id === 'gates_combo');
            if (gatesEnabled && this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const g = this.gates[this.nextGateIndex];
                if (this.pos.distanceTo(g.pos) <= g.radius + 0.9) {
                    g.passed = true;
                    this.gatesPassed += 1;
                    this.spawnGateBurst(g.pos);
                    this.nextGateIndex += 1;
                    playChime([880, 1320], 0.07);

                    if (this.simMode === 'training' && this.nextGateIndex >= this.gates.length) {
                        const elapsed = this.lapStartedAt ? (performance.now() - this.lapStartedAt) / 1000 : 0;
                        if (elapsed > 1) {
                            this.completedLapTime = Number(elapsed.toFixed(1));
                            if (this.bestLapSec === null || elapsed < this.bestLapSec) {
                                this.bestLapSec = this.completedLapTime;
                            }
                        }
                        this.levelCompleted = true;
                        playChime([784, 1046, 1318, 1568], 0.1);
                        this.nextGateIndex = 0;
                        this.gates.forEach((gt) => {
                            gt.passed = false;
                        });
                        this.lapStartedAt = performance.now();
                        this.pushTelemetry(true);
                    }
                    this.updateGateVisuals();
                }
            }

            if (this.airborne) {
                const drain = (0.045 + this.vel.length() * 0.0022) * dt;
                this.batteryPct = Math.max(5, this.batteryPct - drain);
            }

            // Moving Vehicles (City Boulevard & Mountain Bridge)
            this.movingCars.forEach((c) => {
                c.pos += c.speed * dt;
                const limit = this.arena === 'mountain' ? 78 : 160;
                if (c.pos > limit) c.pos = -limit;
                if (c.pos < -limit) c.pos = limit;
                const cy = c.y || 0.08;
                if (c.axis === 'z') {
                    c.mesh.position.set(c.lane, cy, c.pos);
                    c.mesh.rotation.y = c.speed >= 0 ? 0 : Math.PI;
                } else {
                    c.mesh.position.set(c.pos, cy, c.lane);
                    c.mesh.rotation.y = c.speed >= 0 ? Math.PI / 2 : -Math.PI / 2;
                }
            });

            // Moving Ships & Patrol Boats (Coastal Level 3)
            this.movingBoats.forEach((b) => {
                b.pos += b.speed * dt;
                if (b.pos > b.max) b.pos = b.min;
                if (b.pos < b.min) b.pos = b.max;
                const bob = Math.sin(this.simClockSec * 2.1 + b.lane) * 0.12;
                if (b.axis === 'x') {
                    b.mesh.position.set(b.pos, bob, b.lane);
                    b.mesh.rotation.y = b.speed >= 0 ? Math.PI / 2 : -Math.PI / 2;
                } else {
                    b.mesh.position.set(b.lane, bob, b.pos);
                    b.mesh.rotation.y = b.speed >= 0 ? 0 : Math.PI;
                }
            });

            if (this.lapStartedAt && this.airborne) {
                this.lapElapsedSec = Number(((performance.now() - this.lapStartedAt) / 1000).toFixed(1));
            }
        }

        stepCombatEntities(dt) {
            let maxJam = 0;

            for (let i = 0; i < this.combatTargets.length; i++) {
                const t = this.combatTargets[i];
                if (t.destroyed) continue;

                // Patrol movement for Tanks & Convoys
                if (t.moving) {
                    t.posVal += t.speed * dt;
                    if (t.posVal > t.max) t.posVal = t.min;
                    if (t.posVal < t.min) t.posVal = t.max;
                    if (t.axis === 'x') {
                        t.mesh.position.set(t.posVal, 0, t.lane);
                        t.mesh.rotation.y = t.speed >= 0 ? Math.PI / 2 : -Math.PI / 2;
                        t.pos.set(t.posVal, 1.6, t.lane);
                    } else {
                        t.mesh.position.set(t.lane, 0, t.posVal);
                        t.mesh.rotation.y = t.speed >= 0 ? 0 : Math.PI;
                        t.pos.set(t.lane, 1.6, t.posVal);
                    }
                }

                // Tank turret slow sweep & Radar dish spin
                if (t.turret) {
                    t.turret.rotation.y = Math.sin(this.simClockSec * 0.55 + t.id) * 0.85;
                }
                if (t.radarDish) {
                    t.radarDish.rotation.y += 2.2 * dt;
                }

                // EW Jamming interference near active Radar Trucks
                const distToDrone = this.pos.distanceTo(t.pos);
                if (t.isJammer && distToDrone < 68) {
                    maxJam = Math.max(maxJam, clamp(1 - distToDrone / 68, 0, 0.92));
                }

                // Direct Kamikaze Impact check!
                if (this.armed && this.signalLostTimer <= 0 && this.missionStatus === 'active' && distToDrone <= t.hitRadius) {
                    this.triggerKamikazeDetonate('DIRECT HIT!');
                    return;
                }
            }

            this.ewJamStrength = lerp(this.ewJamStrength, maxJam, dampFactor(6, dt));

            // Step Dropped Gravity Munitions ([G])
            for (let i = this.droppedBombs.length - 1; i >= 0; i--) {
                const b = this.droppedBombs[i];
                b.vel.y -= 15.0 * dt;
                b.mesh.position.addScaledVector(b.vel, dt);

                let hit = b.mesh.position.y <= 0.45;
                if (!hit) {
                    for (let j = 0; j < this.combatTargets.length; j++) {
                        const t = this.combatTargets[j];
                        if (!t.destroyed && b.mesh.position.distanceTo(t.pos) <= t.hitRadius) {
                            hit = true;
                            break;
                        }
                    }
                }

                if (hit) {
                    const impactPos = b.mesh.position.clone();
                    impactPos.y = Math.max(0.5, impactPos.y);
                    this.worldGroup.remove(b.mesh);
                    this.droppedBombs.splice(i, 1);
                    this.spawnExplosion(impactPos, false);
                    this.applyBlastDamage(impactPos, 10.5, false);
                }
            }
        }

        updateAtmosphereAndEffects(dt) {
            const t = this.simClockSec;

            if (this.skyDome && this.camera) {
                this.skyDome.position.set(this.camera.position.x, 0, this.camera.position.z);
            }
            if (this.skyUniforms && this.skyUniforms.uTime) {
                this.skyUniforms.uTime.value = t;
            }
            if (this.volumetricLights) {
                this.volumetricLights.update(t, this.pos.x, this.pos.z);
            }

            // Texel-snapped directional shadow frustum following drone (updates only when moving >= 8m)
            if (this.sunLight && this.sunLight.castShadow) {
                const snapX = Math.round(this.pos.x / 8) * 8;
                const snapZ = Math.round(this.pos.z / 8) * 8;
                if (snapX !== this._lastShadowSnapX || snapZ !== this._lastShadowSnapZ) {
                    this._lastShadowSnapX = snapX;
                    this._lastShadowSnapZ = snapZ;
                    const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
                    this.sunLight.target.position.set(snapX, 0, snapZ);
                    this.sunLight.target.updateMatrixWorld();
                    const dir = this._vTmp1.set(...theme.sunDir).normalize();
                    this.sunLight.position.set(snapX + dir.x * 165, Math.max(40, dir.y * 165), snapZ + dir.z * 165);
                    if (this.renderer && this.renderer.shadowMap) {
                        this.renderer.shadowMap.needsUpdate = true;
                    }
                } else if (this.quality === 'hd' && this.renderer && this.renderer.shadowMap && !this.renderer.shadowMap.autoUpdate) {
                    this._shadowFrameSkip = (this._shadowFrameSkip + 1) % 3;
                    if (this._shadowFrameSkip === 0) {
                        this.renderer.shadowMap.needsUpdate = true;
                    }
                }
            }

            // Scroll animated water & waterfall UV offsets
            for (let i = 0; i < this.waterTextures.length; i++) {
                const w = this.waterTextures[i];
                w.tex.offset.x = (w.tex.offset.x + w.sx * dt) % 1;
                w.tex.offset.y = (w.tex.offset.y + w.sy * dt) % 1;
            }

            // Animate Windsock in Level 1 according to wind setting
            if (this.windsockPivot) {
                const windNorm = clamp(this.windLevel / 9, 0.12, 1.0);
                const targetDrop = -0.95 * (1 - windNorm);
                const flutter = Math.sin(t * (4 + this.windLevel * 1.1)) * (0.06 + windNorm * 0.1);
                this.windsockPivot.rotation.z = targetDrop + flutter;
                this.windsockPivot.rotation.y = Math.sin(t * 0.7) * 0.18;
            }

            // Rotate 360° Lighthouse Searchlight Beams (Level 3)
            for (let i = 0; i < this.lighthouseBeams.length; i++) {
                this.lighthouseBeams[i].pivot.rotation.y += 0.65 * dt;
            }

            // Spin Giant Wind Turbine Blades (Level 4 — spins faster with wind!)
            const turbineRpm = 0.75 + this.windLevel * 0.24;
            for (let i = 0; i < this.windTurbines.length; i++) {
                this.windTurbines[i].hub.rotation.z -= turbineRpm * dt;
            }

            // Animate Fountain & Waterfall Splash Droplets (Levels 2 & 4)
            for (let i = 0; i < this.fountains.length; i++) {
                const f = this.fountains[i];
                const posAttr = f.pts.geometry.attributes.position;
                for (let j = 0; j < f.phases.length; j++) {
                    const p = f.phases[j];
                    const u = (t * 0.85 + p.t) % 1.0;
                    const r = u * p.spread * 2.1;
                    const py = 1.2 + Math.sin(u * Math.PI) * 4.4;
                    posAttr.setXYZ(j, f.x + Math.cos(p.ang) * r, py, f.z + Math.sin(p.ang) * r);
                }
                posAttr.needsUpdate = true;
            }

            // Gentle cloud drift
            const windBoost = 1 + this.windLevel * 0.25;
            for (let i = 0; i < this.clouds.length; i++) {
                const c = this.clouds[i];
                c.sprite.position.x += c.speed * windBoost * dt;
                if (c.sprite.position.x > 380) c.sprite.position.x = -380;
            }

            // Aviation lights & helipad beacons
            for (let i = 0; i < this.aviationLights.length; i++) {
                const a = this.aviationLights[i];
                a.sprite.material.opacity = 0.25 + 0.75 * Math.pow(Math.max(0, Math.sin(t * 2.6 + a.phase)), 4);
            }
            for (let i = 0; i < this.padBeacons.length; i++) {
                const p = this.padBeacons[i];
                p.sprite.material.opacity = 0.45 + 0.55 * (0.5 + 0.5 * Math.sin(t * 3.0 + p.phase));
            }
            if (this.strobeSprite) {
                this.strobeSprite.material.opacity = (t * 1.4) % 1.0 < 0.1 ? 1.0 : 0.08;
            }

            // Active gate soft breathing pulse
            if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const ag = this.gates[this.nextGateIndex];
                ag.mat.emissiveIntensity = 0.92 + Math.sin(t * 4.2) * 0.35;
                ag.haloMat.opacity = 0.12 + Math.sin(t * 4.2) * 0.05;
            }

            // Gate celebration spark bursts
            for (let i = this.burstParticles.length - 1; i >= 0; i--) {
                const bp = this.burstParticles[i];
                bp.life += dt;
                if (bp.life >= bp.maxLife) {
                    this.worldGroup.remove(bp.points);
                    bp.points.geometry.dispose();
                    bp.points.material.dispose();
                    this.burstParticles.splice(i, 1);
                    continue;
                }
                const posAttr = bp.points.geometry.attributes.position;
                for (let j = 0; j < bp.velocities.length; j++) {
                    const v = bp.velocities[j];
                    v.y -= 9.5 * dt;
                    posAttr.setXYZ(
                        j,
                        posAttr.getX(j) + v.x * dt,
                        posAttr.getY(j) + v.y * dt,
                        posAttr.getZ(j) + v.z * dt
                    );
                }
                posAttr.needsUpdate = true;
                bp.points.material.opacity = 1 - bp.life / bp.maxLife;
            }

            // 3D Fireball & Shockwave Explosions
            for (let i = this.explosions.length - 1; i >= 0; i--) {
                const ex = this.explosions[i];
                ex.life += dt;
                const u = ex.life / ex.maxLife;
                if (u >= 1) {
                    this.worldGroup.remove(ex.fb, ex.ring);
                    ex.fb.geometry.dispose();
                    ex.fbMat.dispose();
                    ex.ring.geometry.dispose();
                    ex.ringMat.dispose();
                    this.explosions.splice(i, 1);
                    continue;
                }
                const s = 1 + Math.pow(u, 0.45) * ex.maxScale;
                ex.fb.scale.set(s, s * 0.85, s);
                ex.fbMat.opacity = Math.max(0, 1 - u * 1.15);
                const rs = 1 + u * ex.maxScale * 1.65;
                ex.ring.scale.set(rs, rs, 1);
                ex.ringMat.opacity = Math.max(0, (1 - u) * 0.85);
            }

            // Wreckage Rising Dark Smoke Plumes
            for (let i = 0; i < this.smokePuffs.length; i++) {
                const sm = this.smokePuffs[i];
                const u = (t * 0.28 + sm.phase) % 1.0;
                sm.sprite.position.set(
                    sm.originX + u * (2.5 + this.windLevel * 0.7),
                    sm.originY + u * 18.0,
                    sm.originZ + Math.sin(t + sm.phase * 6) * 0.8
                );
                const sc = 4.2 + u * 9.5;
                sm.sprite.scale.set(sc, sc * 0.85, 1);
                sm.mat.opacity = Math.sin(u * Math.PI) * 0.62;
            }

            // Living 3D Flock of Soaring Flapping Birds
            for (let i = 0; i < this.livingBirds.length; i++) {
                const b = this.livingBirds[i];
                const ang = t * b.speed + b.phase;
                const bx = b.cx + Math.cos(ang) * b.radius;
                const bz = b.cz + Math.sin(ang) * b.radius;
                const by = b.alt + Math.sin(t * 0.9 + b.phase) * 2.4;
                b.group.position.set(bx, by, bz);
                b.group.rotation.y = -ang;
                const flap = Math.sin(t * b.flapFreq + b.phase) * 0.58;
                b.leftWing.rotation.z = flap;
                b.rightWing.rotation.z = Math.PI - flap;
            }

            // Dynamic Ground Rotor Downwash Dust & Swirling Air Cushion below ALT 4.8m
            if (this.rotorWashGroup && this.rotorWashRing && this.rotorWashPts) {
                const alt = Math.max(0, this.pos.y - 0.45);
                const washIntensity = this.airborne && alt < 4.8 ? clamp(1 - alt / 4.8, 0, 1) : 0;
                this.rotorWashGroup.visible = washIntensity > 0.03;
                if (this.rotorWashGroup.visible) {
                    this.rotorWashGroup.position.set(this.pos.x, 0, this.pos.z);
                    const pulse = (t * 2.4) % 1.0;
                    const rs = 0.7 + pulse * (1.8 + washIntensity * 1.4);
                    this.rotorWashRing.scale.set(rs, rs, 1);
                    this.rotorWashRingMat.opacity = (1 - pulse) * washIntensity * 0.34;

                    const pAttr = this.rotorWashPts.geometry.attributes.position;
                    for (let i = 0; i < this.rotorWashAngles.length; i++) {
                        const wa = this.rotorWashAngles[i];
                        const u = (t * wa.speed + wa.phase) % 1.0;
                        const r = 0.8 + u * (3.6 + washIntensity * 2.2);
                        const a = wa.ang + t * 2.8;
                        pAttr.setXYZ(i, Math.cos(a) * r, 0.28 + Math.sin(u * Math.PI) * (0.45 + washIntensity * 0.65), Math.sin(a) * r);
                    }
                    pAttr.needsUpdate = true;
                    this.rotorWashPts.material.opacity = washIntensity * 0.48;
                }
            }

            // Animated 3D Beginner Academy Holographic Target Beacon & Helipad Landing Halo
            if (this.beginnerBeaconGroup && this.beginnerBeaconGroup.visible) {
                this.beginnerBeaconRing.rotation.z = t * 1.1;
                const sc = 1.0 + Math.sin(t * 3.8) * 0.07;
                this.beginnerBeaconRing.scale.set(sc, sc, 1);
                if (this.beginnerBeaconArrow) {
                    this.beginnerBeaconArrow.position.y = 5.4 + Math.sin(t * 4.5) * 0.75;
                    this.beginnerBeaconArrow.rotation.y = t * 2.2;
                }
            }
            if (this.landingGuideRing && this.landingGuideMat) {
                const isLandingStep =
                    this.simMode === 'beginner' &&
                    BEGINNER_STEPS[this.beginnerStepIndex] &&
                    BEGINNER_STEPS[this.beginnerStepIndex].id === 'precision_landing';
                const u = (t * 1.1) % 1.0;
                this.landingGuideRing.visible = isLandingStep && !this.beginnerCompleted;
                if (this.landingGuideRing.visible) {
                    this.landingGuideRing.position.y = 0.4 + u * 5.0;
                    const s = 1.15 - u * 0.35;
                    this.landingGuideRing.scale.set(s, s, 1);
                    this.landingGuideMat.opacity = Math.sin(u * Math.PI) * 0.65;
                }
            }

            // Ambient air-speed motes
            if (this.airParticles && this.camera) {
                const spd = this.vel.length();
                this.airParticles.material.opacity = clamp(0.07 + spd * 0.013, 0.07, 0.38);
                const posAttr = this.airParticles.geometry.attributes.position;
                const cx = this.camera.position.x;
                const cy = this.camera.position.y;
                const cz = this.camera.position.z;
                const halfX = 32;
                const halfY = 16;
                for (let i = 0; i < posAttr.count; i++) {
                    let px = posAttr.getX(i) + this.windLevel * 0.3 * dt;
                    let py = posAttr.getY(i) - 0.35 * dt;
                    let pz = posAttr.getZ(i);

                    if (px < cx - halfX) px += halfX * 2;
                    if (px > cx + halfX) px -= halfX * 2;
                    if (py < cy - halfY) py += halfY * 2;
                    if (py > cy + halfY) py -= halfY * 2;
                    if (pz < cz - halfX) pz += halfX * 2;
                    if (pz > cz + halfX) pz -= halfX * 2;
                    if (py < 0.5) py = cy + halfY * 0.6;

                    posAttr.setXYZ(i, px, py, pz);
                }
                posAttr.needsUpdate = true;
            }
        }

        triggerCrash(msg) {
            this.crashed = true;
            this.crashMessage = msg;
            playChime([220, 140], 0.11);
            this.pushTelemetry(true);
        }

        syncDroneTransform(dt) {
            const hoverBobY =
                this.airborne && this.flightMode === 'mavic_gps' && this.vel.length() < 1.5
                    ? Math.sin(this.simClockSec * 2.6) * 0.028
                    : 0;

            this.droneGroup.position.set(this.pos.x, this.pos.y + hoverBobY, this.pos.z);
            this.droneGroup.quaternion.copy(this.quat);
            this.droneGroup.visible = this.cameraView !== 'fpv' && this.signalLostTimer <= 0;
            if (this.payloadMesh) {
                this.payloadMesh.visible = this.simMode === 'combat' && this.armed;
            }

            if (this.gimbalPivot) {
                const gimbalTargetRad =
                    this.flightMode === 'mavic_gps'
                        ? (this.smoothGimbalPitchDeg * Math.PI) / 180
                        : (this.fpvUptiltDeg * Math.PI) / 180;
                this.gimbalPivot.rotation.x = gimbalTargetRad;
            }

            if (this.droneGroundShadow) {
                const alt = Math.max(0, this.pos.y - 0.45);
                const shadowScale = clamp(1.0 + alt * 0.075, 1.0, 3.2);
                this.droneGroundShadow.position.set(this.pos.x, 0.24, this.pos.z);
                this.droneGroundShadow.scale.set(shadowScale, shadowScale, 1);
                this.droneGroundShadow.material.opacity = clamp(0.54 - alt * 0.022, 0.0, 0.54);
            }

            const speedMs = this.vel.length();
            const rpmRadPerSec = this.crashed
                ? 0
                : this.airborne
                ? 44 + Math.abs(this.smoothSticks.throttle) * 26 + speedMs * 0.9
                : 12;
            const blurOpacity = this.crashed ? 0 : this.airborne ? clamp(0.55 + speedMs * 0.015, 0.55, 0.85) : 0.16;
            const bladeOpacity = this.airborne ? 0.35 : 0.95;

            this.rotors.forEach((r) => {
                r.rotation.y += rpmRadPerSec * dt * r.userData.dir;
                if (r.userData.blurMat) r.userData.blurMat.opacity = blurOpacity;
                if (r.userData.bladeMesh && r.userData.bladeMesh.material) {
                    r.userData.bladeMesh.material.opacity = bladeOpacity;
                }
            });

            const isSportFpv = this.flightMode === 'mavic_gps' && this.mavicSpeedTier === 'sport';
            const isRealFpvLens = this.cameraView === 'fpv' && (this.flightMode !== 'mavic_gps' || isSportFpv || this.simMode === 'combat');
            const baseFov =
                this.cameraView === 'los'
                    ? 56
                    : this.cameraView === 'chase'
                    ? 68
                    : isRealFpvLens
                    ? 88
                    : 78;
            const maxExtraFov = this.cameraView === 'los' ? 0 : isRealFpvLens ? 16 : 12;
            const targetFov = baseFov + clamp((speedMs / 32) * maxExtraFov, 0, maxExtraFov);
            const nextFov = lerp(this.currentFov, targetFov, dampFactor(isSportFpv ? 8.5 : 5.5, dt));
            if (Math.abs(nextFov - this.currentFov) > 0.02) {
                this.currentFov = nextFov;
                this.camera.fov = this.currentFov;
                this.camera.updateProjectionMatrix();
            }

            if (this.cameraView === 'fpv') {
                // Realistic micro camera prop-vibration scaled by thrust & speed
                const vibAmp = this.airborne
                    ? (isRealFpvLens ? 0.0022 : 0.0008) * (0.4 + Math.abs(this.smoothSticks.throttle) * 0.8 + speedMs * 0.03)
                    : 0;
                const vibX = vibAmp ? Math.sin(this.simClockSec * 58) * vibAmp : 0;
                const vibY = vibAmp ? Math.cos(this.simClockSec * 73) * vibAmp : 0;
                this.camera.position.set(this.pos.x, this.pos.y + hoverBobY, this.pos.z);

                if (this.flightMode === 'mavic_gps') {
                    const gimbalRad =
                        (this.smoothGimbalPitchDeg * Math.PI) / 180 +
                        (isSportFpv ? this.pitchRad * 0.36 : 0) +
                        vibX;
                    const bankAngle = this.rollRad * (isSportFpv ? 0.68 : 0.07) + vibY;
                    this._eTmp1.set(gimbalRad, this.yawRad, bankAngle, 'YXZ');
                    this._qTmp1.setFromEuler(this._eTmp1);
                    if (this.cameraSnapPending) {
                        this.fpvSmoothQuat.copy(this._qTmp1);
                    } else {
                        this.fpvSmoothQuat.slerp(this._qTmp1, dampFactor(isSportFpv ? 26 : 16, dt));
                    }
                    this.camera.quaternion.copy(this.fpvSmoothQuat);
                } else {
                    this._qTmp1.copy(this.quat);
                    this._qTmp2.setFromAxisAngle(this._vTmp1.set(1, 0, 0), (this.fpvUptiltDeg * Math.PI) / 180 + vibX);
                    this._qTmp1.multiply(this._qTmp2);
                    if (this.cameraSnapPending) {
                        this.fpvSmoothQuat.copy(this._qTmp1);
                    } else {
                        this.fpvSmoothQuat.slerp(this._qTmp1, dampFactor(28, dt));
                    }
                    this.camera.quaternion.copy(this.fpvSmoothQuat);
                }
                this.cameraSnapPending = false;
            } else if (this.cameraView === 'chase') {
                const yawQuat = this._qTmp1.setFromAxisAngle(this._vTmp1.set(0, 1, 0), this.yawRad);
                const followQuat = this.flightMode === 'fpv_acro' ? this.quat : yawQuat;

                const distBack = 3.9 + clamp(speedMs * 0.045, 0, 1.4);
                const backOffset = this._vTmp2.set(0, 1.48, distBack).applyQuaternion(followQuat);
                const desiredCamPos = this._vTmp3.copy(this.pos).add(backOffset);
                desiredCamPos.y = Math.max(0.88, desiredCamPos.y);

                const lookAhead = this._vTmp1.copy(this.pos).addScaledVector(this.vel, isSportFpv ? 0.18 : 0.14);
                lookAhead.y = Math.max(0.45, lookAhead.y + 0.18);

                if (this.cameraSnapPending) {
                    this.chaseCamPos.copy(desiredCamPos);
                    this.chaseLookTarget.copy(lookAhead);
                    this.cameraSnapPending = false;
                } else {
                    this.chaseCamPos.lerp(desiredCamPos, dampFactor(isSportFpv ? 11.5 : 7.2, dt));
                    this.chaseLookTarget.lerp(lookAhead, dampFactor(isSportFpv ? 16.0 : 11.5, dt));
                }

                this.camera.position.copy(this.chaseCamPos);
                this.camera.lookAt(this.chaseLookTarget);
            } else {
                this.camera.position.set(0, 2.35, 11.5);
                if (this.cameraSnapPending) {
                    this.chaseLookTarget.copy(this.pos);
                    this.cameraSnapPending = false;
                } else {
                    this.chaseLookTarget.lerp(this.pos, dampFactor(14, dt));
                }
                this.camera.lookAt(this.chaseLookTarget);
            }
        }

        drawOsdHud() {
            if (!this.osdCanvasEl) return;
            // Throttle 2D HUD overlay to 30 Hz (every 2nd frame) so Chromium compositor stays at 60 FPS
            this._osdFrameSkip = (this._osdFrameSkip + 1) % 2;
            if (this._osdFrameSkip !== 0) return;

            const w = Math.max(1, this.containerEl.clientWidth);
            const h = Math.max(1, this.containerEl.clientHeight);
            const dpr = 1;
            const targetW = Math.round(w * dpr);
            const targetH = Math.round(h * dpr);

            if (this.osdCanvasEl.width !== targetW || this.osdCanvasEl.height !== targetH) {
                this.osdCanvasEl.width = targetW;
                this.osdCanvasEl.height = targetH;
            }
            const ctx = this.osdCanvasEl.getContext('2d');
            if (!ctx) return;

            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, w, h);

            const euler = this._eTmp1.setFromQuaternion(this.quat, 'YXZ');
            const pitchDeg = (euler.x * 180) / Math.PI;
            const rollRad = euler.z;
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;

            const cx = w / 2;
            const cy = h / 2;
            const isSportFpv = this.flightMode === 'mavic_gps' && this.mavicSpeedTier === 'sport';
            const isRealFpvOsd = this.cameraView === 'fpv' && (this.simMode === 'combat' || isSportFpv || this.flightMode !== 'mavic_gps');

            // 0b. Authentic Physical Contact-Detonator Trigger Wire Prongs in FPV Combat View (like FPV Kamikaze Drone)
            if (this.simMode === 'combat' && this.cameraView === 'fpv' && this.armed && this.signalLostTimer <= 0) {
                ctx.save();
                const swayX = -this.smoothSticks.roll * 14;
                const swayY = this.smoothSticks.pitch * 10 + (this.airborne ? Math.sin(this.simClockSec * 44) * 1.4 : 0);
                const baseY = h + 12;
                const tipY = h - Math.min(132, h * 0.175) + swayY;

                // Left & Right looped metallic trigger wires curving slightly toward center
                const drawWire = (side) => {
                    const startX = cx + side * 66 + swayX * 0.4;
                    const midX = cx + side * 46 + swayX;
                    const tipX = cx + side * 22 + swayX * 1.25;
                    const loopX = cx + side * 38 + swayX * 1.15;

                    // Dark drop shadow / silhouette
                    ctx.strokeStyle = 'rgba(12, 10, 8, 0.85)';
                    ctx.lineWidth = 5.5;
                    ctx.lineCap = 'round';
                    ctx.beginPath();
                    ctx.moveTo(startX, baseY);
                    ctx.quadraticCurveTo(midX, tipY + 34, tipX, tipY);
                    ctx.quadraticCurveTo(loopX, tipY - 12, loopX + side * 12, tipY + 26);
                    ctx.stroke();

                    // Metallic copper/steel highlight
                    ctx.strokeStyle = '#9ca3af';
                    ctx.lineWidth = 2.4;
                    ctx.beginPath();
                    ctx.moveTo(startX - side * 0.6, baseY);
                    ctx.quadraticCurveTo(midX - side * 0.6, tipY + 34, tipX, tipY);
                    ctx.quadraticCurveTo(loopX, tipY - 12, loopX + side * 12, tipY + 26);
                    ctx.stroke();
                };
                drawWire(-1);
                drawWire(1);
                ctx.restore();
            }

            // Helper for authentic Betaflight Crisp White Text with Sharp Black Outline
            const drawBetaText = (text, x, y, align, size, color) => {
                ctx.font = `bold ${size || 13}px monospace`;
                ctx.textAlign = align || 'left';
                ctx.lineWidth = 3;
                ctx.strokeStyle = 'rgba(0, 0, 0, 0.88)';
                ctx.strokeText(text, x, y);
                ctx.fillStyle = color || '#F8FAFC';
                ctx.fillText(text, x, y);
            };

            // 1. Artificial Horizon & Pitch Ladder (Betaflight crisp white in Real FPV, green in Mavic)
            ctx.save();
            ctx.translate(cx, cy);
            ctx.rotate(-rollRad);

            const pxPerDeg = 3.2;
            ctx.font = 'bold 10px monospace';
            const lineCol = isRealFpvOsd ? 'rgba(248, 250, 252, 0.86)' : 'rgba(74, 222, 128, 0.9)';
            const txtCol = isRealFpvOsd ? '#F8FAFC' : '#86EFAC';

            for (let deg = -30; deg <= 30; deg += 10) {
                const y = (deg + pitchDeg) * pxPerDeg;
                if (Math.abs(y) > h * 0.24) continue;
                const halfW = deg === 0 ? 74 : 30;
                const gap = deg === 0 ? 18 : 14;
                if (deg < 0) ctx.setLineDash([4, 3]);
                else ctx.setLineDash([]);

                ctx.strokeStyle = 'rgba(0, 0, 0, 0.7)';
                ctx.lineWidth = 3.2;
                ctx.beginPath();
                ctx.moveTo(-halfW, y);
                ctx.lineTo(-gap, y);
                ctx.moveTo(gap, y);
                ctx.lineTo(halfW, y);
                ctx.stroke();

                ctx.strokeStyle = lineCol;
                ctx.lineWidth = 1.5;
                ctx.stroke();

                if (deg !== 0) {
                    const lbl = String(deg);
                    ctx.fillStyle = 'rgba(0, 0, 0, 0.78)';
                    ctx.fillText(lbl, halfW + 7, y + 4);
                    ctx.fillText(lbl, -halfW - 21, y + 4);
                    ctx.fillStyle = txtCol;
                    ctx.fillText(lbl, halfW + 6, y + 3);
                    ctx.fillText(lbl, -halfW - 22, y + 3);
                }
            }
            ctx.setLineDash([]);
            ctx.restore();

            // Fixed center aircraft reticle (minimalist white Betaflight crosshair in Real FPV)
            ctx.save();
            ctx.strokeStyle = 'rgba(0, 0, 0, 0.75)';
            ctx.lineWidth = 4;
            ctx.beginPath();
            ctx.moveTo(cx - 16, cy);
            ctx.lineTo(cx - 5, cy);
            ctx.lineTo(cx - 5, cy + 4);
            ctx.moveTo(cx + 16, cy);
            ctx.lineTo(cx + 5, cy);
            ctx.lineTo(cx + 5, cy + 4);
            ctx.stroke();

            ctx.strokeStyle = isRealFpvOsd ? '#FFFFFF' : '#F59E0B';
            ctx.lineWidth = 1.8;
            ctx.stroke();
            ctx.fillStyle = isRealFpvOsd ? '#FFFFFF' : '#F59E0B';
            ctx.beginPath();
            ctx.arc(cx, cy, 2.0, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();

            // 1b. Authentic Betaflight Real-World FPV Telemetry Overlay (LiPo Voltage Sag, Timer, LQ, Mode)
            if (isRealFpvOsd && this.signalLostTimer <= 0) {
                ctx.save();
                const thrPct = Math.round(
                    clamp(
                        this.flightMode === 'mavic_gps'
                            ? 50 + this.smoothSticks.throttle * 50
                            : (this.calibration.centeredThrottle
                                ? 45 + this.smoothSticks.throttle * 55
                                : (this.smoothSticks.throttle + 1) * 50),
                        0,
                        100
                    )
                );
                // Realistic 4S LiPo voltage with live throttle sag (just like real FPV goggles: 4.20V -> 3.40V/cell)
                const baseCellV = 3.42 + (this.batteryPct / 100) * 0.78;
                const sagV = this.airborne ? (thrPct / 100) * 0.28 : 0;
                const cellV = Math.max(3.2, baseCellV - sagV);
                const packV = cellV * 4;
                const voltColor = cellV < 3.52 ? '#FCA5A5' : '#F8FAFC';
                const totalSec = Math.floor(this.simClockSec);
                const mm = String(Math.floor(totalSec / 60)).padStart(2, '0');
                const ss = String(totalSec % 60).padStart(2, '0');
                const modeLbl =
                    this.flightMode === 'fpv_acro'
                        ? 'ACRO'
                        : this.flightMode === 'fpv_angle'
                        ? 'ANGLE'
                        : this.mavicSpeedTier === 'sport'
                        ? 'SPORT FPV'
                        : 'GPS HOLD';
                const lq = Math.max(22, Math.round(99 - this.ewJamStrength * 74));
                const rssi = Math.round(-44 - this.ewJamStrength * 54 - clamp(this.pos.length() * 0.08, 0, 18));

                // Keep well clear of side panels when visible, hug corners nicely in Fullscreen
                const padX = Math.max(18, Math.min(34, w * 0.025));
                const botY = h - 46;

                drawBetaText(`${cellV.toFixed(2)}V  (${packV.toFixed(1)}V)`, padX, botY - 22, 'left', 14, voltColor);
                drawBetaText(`THR ${String(thrPct).padStart(2, '0')}%   ${mm}:${ss}`, padX, botY - 4, 'left', 12, '#E2E8F0');

                drawBetaText(`${modeLbl}   ALT ${Math.max(0, this.pos.y - 0.45).toFixed(1)}M`, w - padX, botY - 22, 'right', 13, '#F8FAFC');
                drawBetaText(
                    `LQ 2:${lq}  ${rssi}dBm`,
                    w - padX,
                    botY - 4,
                    'right',
                    12,
                    lq < 65 ? '#FCA5A5' : '#E2E8F0'
                );
                ctx.restore();
            }

            // 2. Top Compass Heading Tape
            ctx.save();
            const tapeW = Math.min(300, w * 0.4);
            ctx.fillStyle = 'rgba(6, 13, 20, 0.78)';
            ctx.fillRect(cx - tapeW / 2, 14, tapeW, 24);
            ctx.strokeStyle = 'rgba(74, 222, 128, 0.55)';
            ctx.lineWidth = 1;
            ctx.strokeRect(cx - tapeW / 2, 14, tapeW, 24);
            ctx.fillStyle = '#86EFAC';
            ctx.font = 'bold 12px monospace';
            ctx.textAlign = 'center';
            const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
            const card = dirs[Math.round(hdgDeg / 45) % 8];
            ctx.fillText(`HDG ${String(hdgDeg).padStart(3, '0')}° ${card}`, cx, 30);
            ctx.restore();

            // 3. Directional Target Marker Toward Next Gate (Training) OR Combat Targets (Mode Tempur)
            if (this.simMode === 'combat') {
                // ARMED / SAFE indicator pill under top compass
                ctx.save();
                const pillW = 148;
                ctx.fillStyle = this.armed ? 'rgba(220, 38, 38, 0.86)' : 'rgba(51, 65, 85, 0.82)';
                ctx.fillRect(cx - pillW / 2, 43, pillW, 18);
                ctx.fillStyle = '#FFFFFF';
                ctx.font = 'bold 10px monospace';
                ctx.textAlign = 'center';
                ctx.fillText(this.armed ? '● ARMED // KAMIKAZE' : '○ SAFE MODE [F]', cx, 55);
                ctx.restore();

                // Mavic Bomb Drop CCIP Ring when looking down
                if (this.cameraView === 'fpv' && this.flightMode === 'mavic_gps' && this.gimbalPitchDeg <= -40) {
                    ctx.save();
                    ctx.strokeStyle = '#F59E0B';
                    ctx.lineWidth = 1.6;
                    ctx.setLineDash([5, 4]);
                    ctx.beginPath();
                    ctx.arc(cx, cy, 28, 0, Math.PI * 2);
                    ctx.stroke();
                    ctx.setLineDash([]);
                    ctx.font = 'bold 10px monospace';
                    ctx.fillStyle = '#FDE047';
                    ctx.textAlign = 'center';
                    ctx.fillText('DROP READY [G]', cx, cy + 44);
                    ctx.restore();
                }

                // Project Active Combat Target Diamonds
                let nearestOff = null;
                let nearestDist = Infinity;
                for (let i = 0; i < this.combatTargets.length; i++) {
                    const t = this.combatTargets[i];
                    if (t.destroyed) continue;
                    const distM = Math.round(this.pos.distanceTo(t.pos));
                    const proj = this._vTmp1.copy(t.pos).project(this.camera);
                    const sx = (proj.x * 0.5 + 0.5) * w;
                    const sy = (-proj.y * 0.5 + 0.5) * h;

                    if (proj.z < 1 && sx > 28 && sx < w - 28 && sy > 28 && sy < h - 28) {
                        const col = t.isJammer ? '#F43F5E' : t.type === 'bunker' ? '#F59E0B' : '#FB7185';
                        ctx.save();
                        ctx.translate(sx, sy);
                        ctx.strokeStyle = 'rgba(0,0,0,0.72)';
                        ctx.lineWidth = 3.2;
                        ctx.beginPath();
                        ctx.moveTo(0, -13);
                        ctx.lineTo(13, 0);
                        ctx.lineTo(0, 13);
                        ctx.lineTo(-13, 0);
                        ctx.closePath();
                        ctx.stroke();

                        ctx.strokeStyle = col;
                        ctx.lineWidth = 1.6;
                        ctx.stroke();

                        ctx.font = 'bold 9px monospace';
                        ctx.textAlign = 'center';
                        const txt = `${t.label} · ${distM}m`;
                        ctx.fillStyle = 'rgba(0,0,0,0.78)';
                        ctx.fillText(txt, 1, -17);
                        ctx.fillStyle = '#FFE4E6';
                        ctx.fillText(txt, 0, -18);
                        ctx.restore();
                    } else if (distM < nearestDist) {
                        nearestDist = distM;
                        nearestOff = { sx, sy, behind: proj.z > 1 };
                    }
                }

                if (nearestOff) {
                    const ang = Math.atan2(nearestOff.sy - cy, nearestOff.sx - cx) + (nearestOff.behind ? Math.PI : 0);
                    const rx = cx + Math.cos(ang) * Math.min(cx - 56, 220);
                    const ry = cy + Math.sin(ang) * Math.min(cy - 76, 150);
                    ctx.save();
                    ctx.translate(rx, ry);
                    ctx.rotate(ang);
                    ctx.fillStyle = '#F43F5E';
                    ctx.beginPath();
                    ctx.moveTo(13, 0);
                    ctx.lineTo(-8, -7);
                    ctx.lineTo(-4, 0);
                    ctx.lineTo(-8, 7);
                    ctx.closePath();
                    ctx.fill();
                    ctx.restore();
                }

                // Smooth Tactical EW Jamming Indicator (no harsh 60 FPS white strobe flickering!)
                if (this.ewJamStrength > 0.08 && this.signalLostTimer <= 0) {
                    ctx.save();
                    const pulse = 0.5 + 0.5 * Math.sin(this.simClockSec * 4.5);
                    const borderAlpha = clamp(this.ewJamStrength * (0.28 + pulse * 0.14), 0.08, 0.42);
                    ctx.strokeStyle = `rgba(244, 63, 94, ${borderAlpha.toFixed(2)})`;
                    ctx.lineWidth = 6;
                    ctx.strokeRect(3, 3, w - 6, h - 6);

                    const jamPct = Math.round(this.ewJamStrength * 100);
                    ctx.fillStyle = 'rgba(190, 18, 60, 0.92)';
                    ctx.fillRect(cx - 132, 68, 264, 22);
                    ctx.strokeStyle = 'rgba(251, 113, 133, 0.85)';
                    ctx.lineWidth = 1;
                    ctx.strokeRect(cx - 132, 68, 264, 22);
                    ctx.fillStyle = '#FFFFFF';
                    ctx.font = 'bold 10px monospace';
                    ctx.textAlign = 'center';
                    ctx.fillText(`⚠ ZONA JAMMING RADAR EW (${jamPct}%)`, cx, 82);
                    ctx.restore();
                }

                // Clean Steady Tactical Confirmation Overlay on Kamikaze Impact (no strobing bars)
                if (this.signalLostTimer > 0) {
                    ctx.save();
                    ctx.fillStyle = 'rgba(6, 10, 16, 0.82)';
                    ctx.fillRect(0, 0, w, h);

                    const scanY = ((this.simClockSec * 140) % (h + 40)) - 20;
                    ctx.fillStyle = 'rgba(244, 63, 94, 0.12)';
                    ctx.fillRect(0, scanY, w, 18);

                    ctx.fillStyle = '#F43F5E';
                    ctx.font = 'bold 22px monospace';
                    ctx.textAlign = 'center';
                    ctx.fillText('IMPACT CONFIRMED // SIGNAL LOST', cx, cy - 10);
                    ctx.fillStyle = '#FDE047';
                    ctx.font = 'bold 13px monospace';
                    ctx.fillText(this.signalLostMessage || 'MELUNCURKAN DRONE FPV BARU...', cx, cy + 18);
                    ctx.restore();
                }
            } else if (this.simMode === 'beginner' && !this.beginnerCompleted) {
                const step = BEGINNER_STEPS[this.beginnerStepIndex];
                if (step && step.id !== 'yaw_360' && step.id !== 'gimbal_camera') {
                    const targetPos =
                        step.id === 'gates_combo' && this.gates[this.nextGateIndex]
                            ? this.gates[this.nextGateIndex].pos
                            : this.beginnerTargetPos;
                    const distM = Math.round(this.pos.distanceTo(targetPos));
                    const proj = this._vTmp1.copy(targetPos).project(this.camera);
                    const sx = (proj.x * 0.5 + 0.5) * w;
                    const sy = (-proj.y * 0.5 + 0.5) * h;

                    if (proj.z < 1 && sx > 40 && sx < w - 40 && sy > 40 && sy < h - 40) {
                        ctx.save();
                        ctx.strokeStyle = 'rgba(0,0,0,0.68)';
                        ctx.lineWidth = 3.5;
                        ctx.strokeRect(sx - 20, sy - 20, 40, 40);
                        ctx.strokeStyle = '#22D3EE';
                        ctx.lineWidth = 1.8;
                        ctx.strokeRect(sx - 20, sy - 20, 40, 40);
                        ctx.font = 'bold 10px monospace';
                        ctx.textAlign = 'center';
                        const lbl =
                            step.id === 'precision_landing'
                                ? `HELIPAD H · ${distM}m`
                                : `TARGET TAHAP ${step.number} · ${distM}m`;
                        ctx.fillStyle = 'rgba(0,0,0,0.8)';
                        ctx.fillText(lbl, sx + 1, sy - 24);
                        ctx.fillStyle = '#67E8F9';
                        ctx.fillText(lbl, sx, sy - 25);
                        ctx.restore();
                    } else {
                        const ang = Math.atan2(sy - cy, sx - cx) + (proj.z > 1 ? Math.PI : 0);
                        const rx = cx + Math.cos(ang) * Math.min(cx - 56, 220);
                        const ry = cy + Math.sin(ang) * Math.min(cy - 76, 150);
                        ctx.save();
                        ctx.translate(rx, ry);
                        ctx.rotate(ang);
                        ctx.fillStyle = '#22D3EE';
                        ctx.beginPath();
                        ctx.moveTo(14, 0);
                        ctx.lineTo(-8, -7);
                        ctx.lineTo(-4, 0);
                        ctx.lineTo(-8, 7);
                        ctx.closePath();
                        ctx.fill();
                        ctx.restore();
                    }
                }
            } else if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const gatePos = this.gates[this.nextGateIndex].pos;
                const distM = Math.round(this.pos.distanceTo(gatePos));
                const proj = this._vTmp1.copy(gatePos).project(this.camera);
                const sx = (proj.x * 0.5 + 0.5) * w;
                const sy = (-proj.y * 0.5 + 0.5) * h;

                if (proj.z < 1 && sx > 40 && sx < w - 40 && sy > 40 && sy < h - 40) {
                    ctx.save();
                    ctx.strokeStyle = 'rgba(0, 0, 0, 0.65)';
                    ctx.lineWidth = 3.4;
                    ctx.strokeRect(sx - 18, sy - 18, 36, 36);
                    ctx.strokeStyle = '#4ADE80';
                    ctx.lineWidth = 1.6;
                    ctx.strokeRect(sx - 18, sy - 18, 36, 36);
                    ctx.font = 'bold 10px monospace';
                    ctx.textAlign = 'center';
                    const txt = `GATE ${this.nextGateIndex + 1} · ${distM}m`;
                    ctx.fillStyle = 'rgba(0, 0, 0, 0.75)';
                    ctx.fillText(txt, sx + 1, sy - 22);
                    ctx.fillStyle = '#ECFDF5';
                    ctx.fillText(txt, sx, sy - 23);
                    ctx.restore();
                } else {
                    const ang = Math.atan2(sy - cy, sx - cx) + (proj.z > 1 ? Math.PI : 0);
                    const rx = cx + Math.cos(ang) * Math.min(cx - 56, 220);
                    const ry = cy + Math.sin(ang) * Math.min(cy - 76, 150);
                    ctx.save();
                    ctx.translate(rx, ry);
                    ctx.rotate(ang);
                    ctx.fillStyle = '#4ADE80';
                    ctx.beginPath();
                    ctx.moveTo(13, 0);
                    ctx.lineTo(-8, -7);
                    ctx.lineTo(-4, 0);
                    ctx.lineTo(-8, 7);
                    ctx.closePath();
                    ctx.fill();
                    ctx.restore();
                }
            }
        }

        pushTelemetry(force) {
            const now = performance.now();
            if (!force && now - this.lastTelemetryPush < 140) return;
            this.lastTelemetryPush = now;

            const euler = this._eTmp1.setFromQuaternion(this.quat, 'YXZ');
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;
            const meta = getLevelMeta(this.arena);
            const curBegStep = BEGINNER_STEPS[this.beginnerStepIndex] || BEGINNER_STEPS[0];

            this.onStateUpdate({
                simMode: this.simMode,
                arena: this.arena,
                levelNumber: meta.number,
                levelTitle: meta.title,
                levelSubtitle: meta.subtitle,
                nextLevelKey: meta.nextKey,
                levelCompleted: this.levelCompleted,
                completedLapTime: this.completedLapTime,
                beginnerStepIndex: this.beginnerStepIndex,
                beginnerStepNumber: curBegStep.number,
                beginnerTotalSteps: BEGINNER_STEPS.length,
                beginnerStepTitle: curBegStep.title,
                beginnerStepInstruction: curBegStep.instruction,
                beginnerStepKeys: curBegStep.keys,
                beginnerStepTip: curBegStep.tip,
                beginnerProgress: this.beginnerProgress,
                beginnerCompleted: this.beginnerCompleted,
                beginnerToast: this.beginnerToast,
                armed: this.armed,
                combatWave: this.combatWave,
                combatScore: this.combatScore,
                targetsDestroyed: this.targetsDestroyed,
                totalCombatTargets: this.totalCombatTargets,
                dronesRemaining: this.dronesRemaining,
                ewJamPct: Math.round(this.ewJamStrength * 100),
                signalLost: this.signalLostTimer > 0,
                missionStatus: this.missionStatus,
                lastKillFeed: this.lastKillFeed,
                fps: this.currentFps,
                gpuName: this.gpuName,
                isSoftwareGpu: this.isSoftwareGpu,
                flightMode: this.flightMode,
                mavicSpeedTier: this.mavicSpeedTier,
                cameraView: this.cameraView,
                fpvUptiltDeg: this.fpvUptiltDeg,
                windLevel: this.windLevel,
                quality: this.quality,
                timeOfDay: this.timeOfDay,
                colorGrade: this.colorGrade,
                motionBlurEnabled: this.motionBlurEnabled,
                altitude: Number(Math.max(0, this.pos.y - 0.45).toFixed(1)),
                speedKmh: Math.round(this.vel.length() * 3.6),
                heading: hdgDeg,
                gimbalPitchDeg: Math.round(this.gimbalPitchDeg),
                batteryPct: Math.round(this.batteryPct),
                airborne: this.airborne,
                crashed: this.crashed,
                crashMessage: this.crashMessage,
                landedScore: this.landedScore,
                nextGate: this.nextGateIndex + 1,
                totalGates: this.gates.length,
                gatesPassed: this.gatesPassed,
                lapElapsedSec: this.lapElapsedSec,
                bestLapSec: this.bestLapSec,
                sticks: { ...this.sticks },
                gamepad: { ...this.rawGamepad },
                calibration: { ...this.calibration },
            });
        }

        loop(now) {
            if (!this.running) return;
            const dt = Math.min(0.05, Math.max(0.001, (now - this.lastTime) / 1000));
            this.lastTime = now;

            // Live FPS sampling every 1000ms + Adaptive 60 FPS Governor (auto-scales resolution/shadows on HD/Low)
            this._fpsFrames += 1;
            if (!this._fpsLastSample) {
                this._fpsLastSample = now;
            } else if (now - this._fpsLastSample >= 1000) {
                const measured = Math.round((this._fpsFrames * 1000) / (now - this._fpsLastSample));
                if (Math.abs(measured - this.currentFps) >= 2 || this.currentFps === 0) {
                    this.currentFps = measured;
                }
                this._fpsFrames = 0;
                this._fpsLastSample = now;

                if (this.quality !== 'ultra' && !document.hidden && this.renderer) {
                    const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
                    const baseDpr = Math.min(window.devicePixelRatio || 1, preset.maxDpr);
                    if (measured < 52) {
                        this._lowFpsStreak += 1;
                        this._highFpsStreak = 0;
                        if (this._lowFpsStreak >= 2) {
                            this._lowFpsStreak = 0;
                            if (this.renderer.shadowMap.enabled && measured < 44) {
                                this.renderer.shadowMap.enabled = false;
                                if (this.sunLight) this.sunLight.castShadow = false;
                            } else if (this._adaptiveScale > 0.55) {
                                this._adaptiveScale = Math.max(0.55, Number((this._adaptiveScale - 0.12).toFixed(2)));
                                this.renderer.setPixelRatio(Math.max(0.5, baseDpr * this._adaptiveScale));
                            }
                        }
                    } else if (measured >= 58) {
                        this._lowFpsStreak = 0;
                        this._highFpsStreak += 1;
                        if (this._highFpsStreak >= 4 && this._adaptiveScale < 1.0 && !this.isSoftwareGpu) {
                            this._highFpsStreak = 0;
                            this._adaptiveScale = Math.min(1.0, Number((this._adaptiveScale + 0.08).toFixed(2)));
                            this.renderer.setPixelRatio(Math.max(0.5, baseDpr * this._adaptiveScale));
                        }
                    } else {
                        this._lowFpsStreak = 0;
                        this._highFpsStreak = 0;
                    }
                }
            }

            this.readInputs(dt);
            this.stepPhysics(dt, now);
            this.syncDroneTransform(dt);
            this.updateAtmosphereAndEffects(dt);
            if (this.planarWater) {
                this.planarWater.renderReflection(
                    this.renderer,
                    this.scene,
                    this.camera,
                    this.simClockSec,
                    [this.volumetricLights ? this.volumetricLights.group : null, this.airParticles]
                );
            }
            if (this.postFx && this.postFx.isActive()) {
                // Compute real screen-space camera motion blur vector from angular turn rate & airspeed
                this._curCamForward.set(0, 0, -1).applyQuaternion(this.camera.quaternion).normalize();
                this._camRight.set(1, 0, 0).applyQuaternion(this.camera.quaternion).normalize();
                this._camUp.set(0, 1, 0).applyQuaternion(this.camera.quaternion).normalize();

                const dFwdX = this._curCamForward.x - this._prevCamForward.x;
                const dFwdY = this._curCamForward.y - this._prevCamForward.y;
                const dFwdZ = this._curCamForward.z - this._prevCamForward.z;
                const invDt = Math.min(60, 1 / Math.max(0.008, dt));
                const turnX = (dFwdX * this._camRight.x + dFwdY * this._camRight.y + dFwdZ * this._camRight.z) * invDt;
                const turnY = (dFwdX * this._camUp.x + dFwdY * this._camUp.y + dFwdZ * this._camUp.z) * invDt;
                this._prevCamForward.copy(this._curCamForward);

                const targetBlurX = clamp(-turnX * 0.011, -0.028, 0.028);
                const targetBlurY = clamp(turnY * 0.011, -0.022, 0.022);
                const speedMps = this.vel.length();
                const targetRadial = clamp((speedMps - 8) * 0.0012, 0, 0.036);
                const sm = dampFactor(14, dt);
                this._smoothBlurX = lerp(this._smoothBlurX, targetBlurX, sm);
                this._smoothBlurY = lerp(this._smoothBlurY, targetBlurY, sm);
                this._smoothRadialBlur = lerp(this._smoothRadialBlur, targetRadial, sm);

                this.postFx.render(this.scene, this.camera, {
                    time: this.simClockSec,
                    blurX: this._smoothBlurX,
                    blurY: this._smoothBlurY,
                    radialBlur: this._smoothRadialBlur,
                });
            } else {
                this.renderer.render(this.scene, this.camera);
            }
            this.drawOsdHud();
            this.sound.update(this.smoothSticks.throttle, this.vel.length(), this.airborne, {
                flightMode: this.flightMode,
                mavicSpeedTier: this.mavicSpeedTier,
                simMode: this.simMode,
                altitude: Math.max(0, this.pos.y - 0.45),
                windLevel: this.windLevel,
                timeOfDay: this.timeOfDay,
                roll: this.smoothSticks.roll,
                pitch: this.smoothSticks.pitch,
                yaw: this.smoothSticks.yaw,
                velY: this.vel.y,
                crashed: this.crashed,
                signalLost: this.signalLostTimer > 0,
            });
            this.pushTelemetry(false);

            this.rafId = requestAnimationFrame((t) => this.loop(t));
        }

        destroy() {
            this.running = false;
            if (this.rafId) cancelAnimationFrame(this.rafId);
            window.removeEventListener('keydown', this._boundKeyDown);
            window.removeEventListener('keyup', this._boundKeyUp);
            window.removeEventListener('resize', this._boundResize);
            this.sound.destroy();
            if (this.envRT) this.envRT.dispose();
            if (this.pmrem) this.pmrem.dispose();
            if (this.pbrLib) this.pbrLib.dispose();
            if (this.planarWater) this.planarWater.dispose();
            if (this.volumetricLights) this.volumetricLights.dispose();
            if (this.postFx) this.postFx.dispose();
            if (this.textures) this.textures.dispose();
            if (this.renderer) {
                this.renderer.dispose();
            }
        }
    }

    window.DroneFpvSimulator = {
        DroneSimulatorEngine,
        DEFAULT_CALIBRATION,
        LEVELS,
    };
})(window);
