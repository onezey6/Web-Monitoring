/**
 * MonitorBos 3D Drone & FPV Flight Simulator Engine (HD Graphics & Smooth Physics v3)
 * Supports:
 *  - Mode 1: DJI Mavic 2 Enterprise GPS Mode (Self-leveling, Altitude Hold, Active Brake, 3-Axis Stabilized Gimbal 0..-90 deg)
 *  - Mode 2: FPV Angle Mode (Manual throttle + self-level tilt limit, ideal FPV transition)
 *  - Mode 3: FPV Acro Mode (Full 6-DOF Quaternion manual angular rates + Betaflight-style Expo)
 *  - 2 HD 3D Training Arenas: Sirkuit Gerbang FPV (10 Gates + Helipad) & Patroli Kota Monas (Skyscrapers + Moving Vehicles)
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

    const QUALITY_PRESETS = {
        low: {
            maxDpr: 1.0,
            shadowMapSize: 1024,
            shadowFrustum: 95,
            fogScale: 1.18,
            cloudCount: 10,
            particleCount: 80,
            anisotropy: 2,
            exposureBoost: 0,
        },
        hd: {
            maxDpr: 1.75,
            shadowMapSize: 2048,
            shadowFrustum: 82,
            fogScale: 1.0,
            cloudCount: 22,
            particleCount: 170,
            anisotropy: 6,
            exposureBoost: 0.02,
        },
        ultra: {
            maxDpr: 2.0,
            shadowMapSize: 2048,
            shadowFrustum: 74,
            fogScale: 0.88,
            cloudCount: 34,
            particleCount: 260,
            anisotropy: 8,
            exposureBoost: 0.04,
        },
    };

    const ATMOSPHERE_THEMES = {
        day: {
            topColor: 0x1d6fd1,
            horizonColor: 0xaed9f7,
            bottomColor: 0x5c7c8c,
            fogColor: 0x9ecae8,
            fogDensity: 0.00145,
            sunDir: [0.52, 0.72, 0.45],
            sunColor: 0xfff7e6,
            sunGlow: 0xffe4b3,
            sunIntensity: 2.35,
            hemiSky: 0xd9efff,
            hemiGround: 0x3b4d38,
            hemiIntensity: 1.05,
            exposure: 1.08,
            starStrength: 0.0,
            cloudColor: 0xffffff,
            cloudOpacity: 0.72,
            windowEmissive: 0.08,
            lampGlow: 0.08,
            mountainColor: 0x5a7e96,
            osdBackdrop: true,
        },
        sunset: {
            topColor: 0x1c2c5b,
            horizonColor: 0xf48c52,
            bottomColor: 0x33222b,
            fogColor: 0xc97b5d,
            fogDensity: 0.00165,
            sunDir: [-0.68, 0.24, -0.69],
            sunColor: 0xffae66,
            sunGlow: 0xff6e3b,
            sunIntensity: 2.25,
            hemiSky: 0xffb38a,
            hemiGround: 0x261d24,
            hemiIntensity: 0.82,
            exposure: 1.06,
            starStrength: 0.18,
            cloudColor: 0xffc69e,
            cloudOpacity: 0.68,
            windowEmissive: 0.52,
            lampGlow: 0.65,
            mountainColor: 0x453447,
            osdBackdrop: true,
        },
        night: {
            topColor: 0x040914,
            horizonColor: 0x0f2036,
            bottomColor: 0x050a12,
            fogColor: 0x0a1626,
            fogDensity: 0.00185,
            sunDir: [0.35, 0.58, -0.73],
            sunColor: 0x9cc5ff,
            sunGlow: 0x628ec7,
            sunIntensity: 0.95,
            hemiSky: 0x2b4b78,
            hemiGround: 0x0b1218,
            hemiIntensity: 0.68,
            exposure: 1.12,
            starStrength: 0.95,
            cloudColor: 0x1c2c42,
            cloudOpacity: 0.36,
            windowEmissive: 1.05,
            lampGlow: 1.0,
            mountainColor: 0x0b1524,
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
            if (!raw) return { quality: 'hd', timeOfDay: 'day' };
            const parsed = JSON.parse(raw);
            return {
                quality: QUALITY_PRESETS[parsed.quality] ? parsed.quality : 'hd',
                timeOfDay: ATMOSPHERE_THEMES[parsed.timeOfDay] ? parsed.timeOfDay : 'day',
            };
        } catch (_) {
            return { quality: 'hd', timeOfDay: 'day' };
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

    // Deterministic seeded PRNG for procedural textures & scenery placement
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

    // Procedural HD CanvasTexture Factory (100% offline-safe, anisotropic)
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

        grass(isCity) {
            const key = isCity ? 'grass_city' : 'grass_training';
            return this._makeCanvasTex(
                key,
                512,
                512,
                (ctx, w, h) => {
                    const rand = mulberry32(isCity ? 411 : 109);
                    ctx.fillStyle = isCity ? '#334d36' : '#3a6338';
                    ctx.fillRect(0, 0, w, h);

                    // Subtle mowed field stripes for spatial speed sense
                    if (!isCity) {
                        for (let i = 0; i < 8; i++) {
                            ctx.fillStyle = i % 2 === 0 ? 'rgba(255,255,255,0.035)' : 'rgba(0,0,0,0.035)';
                            ctx.fillRect(i * (w / 8), 0, w / 8, h);
                        }
                    }

                    // Organic terrain color blotches
                    for (let i = 0; i < 160; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const r = 14 + rand() * 44;
                        const g = ctx.createRadialGradient(x, y, 1, x, y, r);
                        const bright = rand() > 0.5;
                        g.addColorStop(0, bright ? 'rgba(105,158,76,0.16)' : 'rgba(26,46,24,0.18)');
                        g.addColorStop(1, 'rgba(0,0,0,0)');
                        ctx.fillStyle = g;
                        ctx.beginPath();
                        ctx.arc(x, y, r, 0, Math.PI * 2);
                        ctx.fill();
                    }

                    // Fine grass grain specks
                    for (let i = 0; i < 4200; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const shade = rand();
                        ctx.fillStyle =
                            shade > 0.66
                                ? 'rgba(134,186,95,0.22)'
                                : shade > 0.33
                                ? 'rgba(42,74,38,0.25)'
                                : 'rgba(182,168,110,0.12)';
                        ctx.fillRect(x, y, 2, 3);
                    }
                },
                { repeat: [46, 46] }
            );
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

                    // Aggregate noise
                    for (let i = 0; i < 6500; i++) {
                        const x = rand() * w;
                        const y = rand() * h;
                        const v = 35 + Math.floor(rand() * 38);
                        ctx.fillStyle = `rgba(${v},${v + 3},${v + 7},0.35)`;
                        ctx.fillRect(x, y, 2, 2);
                    }

                    // Tire wear tracks
                    ctx.fillStyle = 'rgba(16,20,25,0.24)';
                    ctx.fillRect(w * 0.21, 0, w * 0.14, h);
                    ctx.fillRect(w * 0.65, 0, w * 0.14, h);

                    // Crisp white outer shoulder lines
                    ctx.fillStyle = 'rgba(235,242,248,0.85)';
                    ctx.fillRect(w * 0.055, 0, 8, h);
                    ctx.fillRect(w * 0.945 - 8, 0, 8, h);

                    // Double yellow center line
                    ctx.fillStyle = '#f5b038';
                    ctx.fillRect(w * 0.5 - 8, 0, 5, h);
                    ctx.fillRect(w * 0.5 + 3, 0, 5, h);

                    // Dashed lane separators
                    ctx.fillStyle = 'rgba(241,245,249,0.72)';
                    for (let y = 20; y < h; y += 96) {
                        ctx.fillRect(w * 0.275 - 3, y, 6, 46);
                        ctx.fillRect(w * 0.725 - 3, y, 6, 46);
                    }
                },
                { repeat: [1, repeatY || 18] }
            );
        }

        helipad() {
            return this._makeCanvasTex('helipad_h', 512, 512, (ctx, w, h) => {
                const rand = mulberry32(902);
                const cx = w / 2;
                const cy = h / 2;

                // Concrete slab base
                ctx.fillStyle = '#3c4550';
                ctx.fillRect(0, 0, w, h);

                for (let i = 0; i < 4500; i++) {
                    const x = rand() * w;
                    const y = rand() * h;
                    const v = 50 + Math.floor(rand() * 44);
                    ctx.fillStyle = `rgba(${v},${v + 4},${v + 8},0.28)`;
                    ctx.fillRect(x, y, 2, 2);
                }

                // Expansion joints
                ctx.strokeStyle = 'rgba(18,22,28,0.45)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(cx, 0);
                ctx.lineTo(cx, h);
                ctx.moveTo(0, cy);
                ctx.lineTo(w, cy);
                ctx.stroke();

                // Dark circular landing zone
                ctx.fillStyle = '#252d37';
                ctx.beginPath();
                ctx.arc(cx, cy, 224, 0, Math.PI * 2);
                ctx.fill();

                // Outer yellow safety circle
                ctx.strokeStyle = '#f59e0b';
                ctx.lineWidth = 20;
                ctx.beginPath();
                ctx.arc(cx, cy, 200, 0, Math.PI * 2);
                ctx.stroke();

                // Dashed inner guidance ring
                ctx.save();
                ctx.strokeStyle = 'rgba(255,255,255,0.65)';
                ctx.lineWidth = 5;
                ctx.setLineDash([16, 14]);
                ctx.beginPath();
                ctx.arc(cx, cy, 162, 0, Math.PI * 2);
                ctx.stroke();
                ctx.restore();

                // Crisp H emblem
                ctx.fillStyle = '#f8fafc';
                ctx.fillRect(cx - 86, cy - 102, 34, 204);
                ctx.fillRect(cx + 52, cy - 102, 34, 204);
                ctx.fillRect(cx - 60, cy - 18, 120, 36);

                // Stencil markings
                ctx.fillStyle = 'rgba(245,158,11,0.9)';
                ctx.font = 'bold 24px monospace';
                ctx.textAlign = 'center';
                ctx.fillText('PAD 01', cx, cy + 148);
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
                { frame: '#2a3442', glass: '#4c7394', glassAlt: '#3b5c78' },
                { frame: '#38414e', glass: '#5f7f96', glassAlt: '#476174' },
                { frame: '#2b303a', glass: '#3f6985', glassAlt: '#2e4e66' },
            ];
            const pal = palettes[variant % palettes.length];

            cctx.fillStyle = pal.frame;
            cctx.fillRect(0, 0, 512, 512);
            ectx.fillStyle = '#000000';
            ectx.fillRect(0, 0, 512, 512);

            const cols = variant === 1 ? 8 : 6;
            const rows = 12;
            const padX = 8;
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

                    // Glass gradient reflection
                    const grad = cctx.createLinearGradient(x, y, x + ww, y + wh);
                    grad.addColorStop(0, rand() > 0.35 ? pal.glass : pal.glassAlt);
                    grad.addColorStop(0.55, '#263a4f');
                    grad.addColorStop(1, '#1c2b3b');
                    cctx.fillStyle = grad;
                    cctx.fillRect(x, y, ww, wh);

                    // Subtle highlight streak
                    cctx.fillStyle = 'rgba(210,235,255,0.14)';
                    cctx.fillRect(x + 2, y + 2, ww - 4, Math.max(3, wh * 0.22));

                    // Emissive window light map (controlled by emissiveIntensity per time-of-day)
                    const isLit = rand() < (floorLitBias > 0.45 ? 0.58 : 0.24);
                    if (isLit) {
                        const warm = rand();
                        ectx.fillStyle =
                            warm > 0.35
                                ? `rgba(255, 224, 158, ${(0.55 + rand() * 0.45).toFixed(2)})`
                                : `rgba(166, 226, 255, ${(0.45 + rand() * 0.45).toFixed(2)})`;
                        ectx.fillRect(x + 2, y + 2, ww - 4, wh - 4);
                    }
                }
                // Horizontal concrete spandrel band
                cctx.fillStyle = 'rgba(15,20,28,0.45)';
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

        rotorBlur() {
            return this._makeCanvasTex('rotor_blur', 256, 256, (ctx, w, h) => {
                const cx = w / 2;
                const cy = h / 2;
                ctx.clearRect(0, 0, w, h);

                // Soft motion-blur ring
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

                // Twin feathered blade streaks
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
                    g.addColorStop(0, 'rgba(255,255,255,0.88)');
                    g.addColorStop(0.55, 'rgba(242,248,255,0.45)');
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

    class RotorAudio {
        constructor() {
            this.ctx = null;
            this.osc1 = null;
            this.osc2 = null;
            this.gain = null;
            this.enabled = false;
        }

        setEnabled(on) {
            this.enabled = Boolean(on);
            if (this.enabled) {
                this.init();
            } else if (this.gain && this.ctx) {
                this.gain.gain.setTargetAtTime(0.0001, this.ctx.currentTime, 0.05);
            }
        }

        init() {
            if (this.ctx) {
                if (this.ctx.state === 'suspended') this.ctx.resume().catch(() => {});
                return;
            }
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;
                this.ctx = new AudioCtx();
                this.osc1 = this.ctx.createOscillator();
                this.osc2 = this.ctx.createOscillator();
                const filter = this.ctx.createBiquadFilter();
                this.gain = this.ctx.createGain();

                this.osc1.type = 'sawtooth';
                this.osc2.type = 'triangle';
                this.osc1.frequency.value = 115;
                this.osc2.frequency.value = 232;
                filter.type = 'lowpass';
                filter.frequency.value = 540;
                this.gain.gain.value = 0.0001;

                this.osc1.connect(filter);
                this.osc2.connect(filter);
                filter.connect(this.gain);
                this.gain.connect(this.ctx.destination);
                this.osc1.start();
                this.osc2.start();
            } catch (_) {}
        }

        update(throttleNorm, speedMs, airborne) {
            if (!this.enabled || !this.ctx || !this.gain) return;
            const load = clamp((airborne ? 0.32 : 0.08) + Math.abs(throttleNorm) * 0.5 + speedMs * 0.014, 0.05, 1.0);
            const baseFreq = 95 + load * 175;
            const now = this.ctx.currentTime;
            this.osc1.frequency.setTargetAtTime(baseFreq, now, 0.04);
            this.osc2.frequency.setTargetAtTime(baseFreq * 2.02, now, 0.04);
            this.gain.gain.setTargetAtTime(airborne ? 0.025 + load * 0.032 : 0.006, now, 0.06);
        }

        destroy() {
            if (this.ctx) {
                try {
                    this.ctx.close();
                } catch (_) {}
                this.ctx = null;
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

            // World & Dynamic Objects
            this.worldGroup = null;
            this.droneGroup = null;
            this.gimbalPivot = null;
            this.strobeSprite = null;
            this.droneGroundShadow = null;
            this.rotors = [];
            this.gates = [];
            this.colliders = [];
            this.movingCars = [];
            this.buildingMaterials = [];
            this.lampSprites = [];
            this.aviationLights = [];
            this.padBeacons = [];
            this.beaconMesh = null;

            // Simulation & Graphics Settings
            const gfxPrefs = loadGfxPrefs();
            this.quality = gfxPrefs.quality; // 'low' | 'hd' | 'ultra'
            this.timeOfDay = gfxPrefs.timeOfDay; // 'day' | 'sunset' | 'night'
            this.arena = 'training'; // 'training' | 'city'
            this.flightMode = 'mavic_gps'; // 'mavic_gps' | 'fpv_angle' | 'fpv_acro'
            this.mavicSpeedTier = 'normal'; // 'tripod' | 'normal' | 'sport'
            this.cameraView = 'fpv'; // 'fpv' | 'chase' | 'los'
            this.fpvUptiltDeg = 22;
            this.windLevel = 0; // 0 | 4 | 9 m/s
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

            // Gate Race State
            this.nextGateIndex = 0;
            this.gatesPassed = 0;
            this.lapStartedAt = null;
            this.lapElapsedSec = 0;
            this.bestLapSec = null;

            // Input State (raw + exponentially smoothed)
            this.keys = {};
            this.sticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.smoothSticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.rawGamepad = { connected: false, name: '', axes: [], buttonsCount: 0, source: 'none' };
            this.serialInput = { connected: false, name: '', axes: [] };
            this.lastTelemetryPush = 0;
            this.simClockSec = 0;

            // Reusable scratch vectors (avoid per-frame GC spikes for smooth 60/120fps)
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

        init() {
            if (!this.THREE || !this.containerEl) return false;
            const THREE = this.THREE;
            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;

            this.scene = new THREE.Scene();

            const w = Math.max(1, this.containerEl.clientWidth);
            const h = Math.max(1, this.containerEl.clientHeight);
            this.camera = new THREE.PerspectiveCamera(72, w / h, 0.15, 1100);

            this.renderer = new THREE.WebGLRenderer({
                antialias: true,
                powerPreference: 'high-performance',
            });
            this.renderer.setSize(w, h);
            this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, preset.maxDpr));
            this.renderer.outputColorSpace = THREE.SRGBColorSpace;
            this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
            this.renderer.toneMappingExposure = 1.08;
            this.renderer.shadowMap.enabled = true;
            this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
            this.containerEl.innerHTML = '';
            this.containerEl.appendChild(this.renderer.domElement);

            this.pmrem = new THREE.PMREMGenerator(this.renderer);
            this.pmrem.compileEquirectangularShader();

            const maxAniso = Math.min(preset.anisotropy, this.renderer.capabilities.getMaxAnisotropy() || 4);
            this.textures = new ProceduralTextures(THREE, maxAniso);

            // Lighting Rig (updated dynamically by atmosphere theme + shadow follow)
            this.hemiLight = new THREE.HemisphereLight(0xd9efff, 0x3b4d38, 1.05);
            this.scene.add(this.hemiLight);

            this.sunLight = new THREE.DirectionalLight(0xfff7e6, 2.35);
            this.sunLight.castShadow = true;
            this.sunLight.shadow.mapSize.set(preset.shadowMapSize, preset.shadowMapSize);
            this.sunLight.shadow.camera.near = 10;
            this.sunLight.shadow.camera.far = 360;
            this.sunLight.shadow.bias = -0.00045;
            this.sunLight.shadow.normalBias = 0.04;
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
                uTopColor: { value: new THREE.Color(0x1d6fd1) },
                uHorizonColor: { value: new THREE.Color(0xaed9f7) },
                uBottomColor: { value: new THREE.Color(0x5c7c8c) },
                uSunDir: { value: new THREE.Vector3(0.52, 0.72, 0.45).normalize() },
                uSunColor: { value: new THREE.Color(0xfff7e6) },
                uSunGlow: { value: new THREE.Color(0xffe4b3) },
                uStarStrength: { value: 0.0 },
            };

            const skyMat = new THREE.ShaderMaterial({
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
                    uniform float uStarStrength;
                    varying vec3 vWorldDir;

                    float hash(vec3 p) {
                        p = fract(p * 0.3183099 + 0.1);
                        p *= 17.0;
                        return fract(p.x * p.y * p.z * (p.x + p.y + p.z));
                    }

                    void main() {
                        vec3 dir = normalize(vWorldDir);
                        float h = dir.y;
                        vec3 col;
                        if (h >= 0.0) {
                            float t = pow(clamp(h, 0.0, 1.0), 0.52);
                            col = mix(uHorizonColor, uTopColor, t);
                        } else {
                            float t = pow(clamp(-h, 0.0, 1.0), 0.65);
                            col = mix(uHorizonColor, uBottomColor, t);
                        }

                        // Solar / Lunar disc & atmospheric scattering halo
                        float sunDot = max(dot(dir, normalize(uSunDir)), 0.0);
                        float halo = pow(sunDot, 10.0) * 0.38;
                        float innerHalo = pow(sunDot, 96.0) * 0.65;
                        float disc = smoothstep(0.9985, 0.9996, sunDot) * 1.4;
                        col += uSunGlow * halo + uSunColor * (innerHalo + disc);

                        // Subtle horizon haze band
                        float horizonBand = exp(-abs(h) * 14.0) * 0.16;
                        col += uSunGlow * horizonBand * (0.35 + 0.65 * pow(sunDot, 2.0));

                        // Crisp night sky stars
                        if (uStarStrength > 0.01 && h > 0.06) {
                            vec3 grid = floor(dir * 210.0);
                            float n = hash(grid);
                            float star = smoothstep(0.9965, 0.9998, n) * smoothstep(0.06, 0.32, h);
                            col += vec3(0.85, 0.92, 1.0) * star * uStarStrength * 1.1;
                        }

                        gl_FragColor = vec4(col, 1.0);
                    }
                `,
            });

            this.skyDome = new THREE.Mesh(new THREE.SphereGeometry(560, 32, 20), skyMat);
            this.skyDome.renderOrder = -10;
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
                const scaleW = 55 + rand() * 95;
                sprite.scale.set(scaleW, scaleW * 0.48, 1);
                const x = (rand() - 0.5) * 680;
                const y = 110 + rand() * 75;
                const z = (rand() - 0.5) * 680;
                sprite.position.set(x, y, z);
                this.cloudGroup.add(sprite);
                this.clouds.push({ sprite, mat, speed: 1.6 + rand() * 2.4 });
            }

            this.scene.add(this.cloudGroup);
        }

        buildAirParticles() {
            const THREE = this.THREE;
            if (this.airParticles) {
                this.scene.remove(this.airParticles);
                this.airParticles.geometry.dispose();
                this.airParticles.material.dispose();
            }

            const preset = QUALITY_PRESETS[this.quality] || QUALITY_PRESETS.hd;
            const count = preset.particleCount;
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
                size: 0.22,
                transparent: true,
                opacity: 0.34,
                depthWrite: false,
                map: this.textures.softGlow(),
                blending: THREE.AdditiveBlending,
            });

            this.airParticles = new THREE.Points(geo, mat);
            this.airParticles.frustumCulled = false;
            this.scene.add(this.airParticles);
        }

        updateEnvMap(theme) {
            if (!this.pmrem || !this.skyUniforms) return;
            const THREE = this.THREE;

            // Build a lightweight environment scene matching current sky colors for realistic PBR reflections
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
                        c += uSunCol * s * 0.9;
                        gl_FragColor = vec4(c, 1.0);
                    }
                `,
            });
            const envMesh = new THREE.Mesh(envGeo, envMat);
            envScene.add(envMesh);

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
                this.renderer.toneMappingExposure = theme.exposure + preset.exposureBoost;
            }
            if (this.skyUniforms) {
                this.skyUniforms.uTopColor.value.setHex(theme.topColor);
                this.skyUniforms.uHorizonColor.value.setHex(theme.horizonColor);
                this.skyUniforms.uBottomColor.value.setHex(theme.bottomColor);
                this.skyUniforms.uSunDir.value.set(...theme.sunDir).normalize();
                this.skyUniforms.uSunColor.value.setHex(theme.sunColor);
                this.skyUniforms.uSunGlow.value.setHex(theme.sunGlow);
                this.skyUniforms.uStarStrength.value = theme.starStrength;
            }
            if (this.hemiLight) {
                this.hemiLight.color.setHex(theme.hemiSky);
                this.hemiLight.groundColor.setHex(theme.hemiGround);
                this.hemiLight.intensity = theme.hemiIntensity;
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

            this.updateEnvMap(theme);
        }

        buildDroneModel() {
            const THREE = this.THREE;
            this.droneGroup = new THREE.Group();
            this.rotors = [];

            const bodyMat = new THREE.MeshStandardMaterial({
                color: 0x38414e,
                roughness: 0.34,
                metalness: 0.62,
            });
            const darkCarbonMat = new THREE.MeshStandardMaterial({
                color: 0x1b212b,
                roughness: 0.45,
                metalness: 0.42,
            });
            const accentMat = new THREE.MeshStandardMaterial({
                color: 0xf59e0b,
                roughness: 0.28,
                metalness: 0.35,
            });
            const copperMat = new THREE.MeshStandardMaterial({
                color: 0xd97706,
                roughness: 0.3,
                metalness: 0.85,
            });
            const lensGlassMat = new THREE.MeshStandardMaterial({
                color: 0x0b1526,
                roughness: 0.08,
                metalness: 0.92,
            });
            const bladeMat = new THREE.MeshStandardMaterial({
                color: 0x1f2937,
                roughness: 0.32,
                metalness: 0.3,
            });
            const rotorBlurMat = new THREE.MeshBasicMaterial({
                map: this.textures.rotorBlur(),
                transparent: true,
                opacity: 0.18,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            const glowTex = this.textures.softGlow();

            // Sculpted Mavic 2 Enterprise Main Fuselage (lower belly + mid chassis + tapered aerodynamic top shell)
            const lowerBelly = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.08, 0.56), darkCarbonMat);
            lowerBelly.position.set(0, -0.04, 0.02);
            lowerBelly.castShadow = true;
            this.droneGroup.add(lowerBelly);

            const mainHull = new THREE.Mesh(new THREE.BoxGeometry(0.40, 0.12, 0.66), bodyMat);
            mainHull.position.set(0, 0.02, 0);
            mainHull.castShadow = true;
            this.droneGroup.add(mainHull);

            const noseCone = new THREE.Mesh(new THREE.CylinderGeometry(0.11, 0.20, 0.18, 8), bodyMat);
            noseCone.rotation.x = Math.PI / 2;
            noseCone.scale.set(1.0, 1.0, 0.55);
            noseCone.position.set(0, 0.02, -0.36);
            noseCone.castShadow = true;
            this.droneGroup.add(noseCone);

            const topCanopy = new THREE.Mesh(new THREE.BoxGeometry(0.30, 0.06, 0.44), bodyMat);
            topCanopy.position.set(0, 0.095, 0.04);
            topCanopy.castShadow = true;
            this.droneGroup.add(topCanopy);

            // Front dual vision obstacle sensors
            [-0.085, 0.085].forEach((sx) => {
                const sensor = new THREE.Mesh(new THREE.CylinderGeometry(0.022, 0.022, 0.03, 12), lensGlassMat);
                sensor.rotation.x = Math.PI / 2;
                sensor.position.set(sx, 0.035, -0.43);
                this.droneGroup.add(sensor);
            });

            // Mavic 2 Enterprise Top Modular Beacon + Dual Spotlight Pod
            const podBase = new THREE.Mesh(new THREE.BoxGeometry(0.20, 0.055, 0.20), darkCarbonMat);
            podBase.position.set(0, 0.145, -0.04);
            this.droneGroup.add(podBase);

            const podAccent = new THREE.Mesh(new THREE.BoxGeometry(0.21, 0.02, 0.16), accentMat);
            podAccent.position.set(0, 0.155, -0.04);
            this.droneGroup.add(podAccent);

            // Top anti-collision white strobe sprite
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

            // Articulated 3-Axis Gimbal Camera (physically tilts with gimbalPitchDeg)
            const gimbalBracket = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.06, 0.08), darkCarbonMat);
            gimbalBracket.position.set(0, -0.04, -0.35);
            this.droneGroup.add(gimbalBracket);

            this.gimbalPivot = new THREE.Group();
            this.gimbalPivot.position.set(0, -0.075, -0.38);

            const camBody = new THREE.Mesh(new THREE.BoxGeometry(0.11, 0.095, 0.10), darkCarbonMat);
            this.gimbalPivot.add(camBody);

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

            // 4 Swept Folding Arms + Landing Feet + Motors + Sculpted Blades & Motion-Blur Discs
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

                // Folding knuckle hinge
                const hinge = new THREE.Mesh(new THREE.CylinderGeometry(0.036, 0.036, 0.055, 10), darkCarbonMat);
                hinge.position.set(startX, a.y, startZ);
                this.droneGroup.add(hinge);

                // Front landing skid posts under front motors
                if (a.front) {
                    const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.016, 0.012, 0.22, 8), darkCarbonMat);
                    leg.position.set(a.x, a.y - 0.12, a.z);
                    leg.castShadow = true;
                    this.droneGroup.add(leg);
                }

                // Brushless motor housing + copper stator band
                const motor = new THREE.Mesh(new THREE.CylinderGeometry(0.066, 0.072, 0.085, 16), darkCarbonMat);
                motor.position.set(a.x, a.y + 0.045, a.z);
                motor.castShadow = true;
                this.droneGroup.add(motor);

                const copperBand = new THREE.Mesh(new THREE.CylinderGeometry(0.068, 0.068, 0.022, 16), copperMat);
                copperBand.position.set(a.x, a.y + 0.035, a.z);
                this.droneGroup.add(copperBand);

                // Nav LED + additive glow halo
                const led = new THREE.Mesh(
                    new THREE.SphereGeometry(0.026, 10, 10),
                    new THREE.MeshBasicMaterial({ color: a.led })
                );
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

                // Spinning Propeller Hub + Twin Blades + Motion-Blur Disc
                const propGroup = new THREE.Group();
                propGroup.position.set(a.x, a.y + 0.105, a.z);

                const hub = new THREE.Mesh(new THREE.CylinderGeometry(0.028, 0.032, 0.028, 12), accentMat);
                propGroup.add(hub);

                const bladeA = new THREE.Mesh(new THREE.BoxGeometry(0.49, 0.008, 0.042), bladeMat);
                bladeA.position.y = 0.005;
                propGroup.add(bladeA);

                const blurMatInstance = rotorBlurMat.clone();
                const disc = new THREE.Mesh(new THREE.PlaneGeometry(0.54, 0.54), blurMatInstance);
                disc.rotation.x = -Math.PI / 2;
                disc.position.y = 0.008;
                propGroup.add(disc);

                propGroup.userData.dir = a.dir;
                propGroup.userData.blurMat = blurMatInstance;
                propGroup.userData.bladeMesh = bladeA;
                this.droneGroup.add(propGroup);
                this.rotors.push(propGroup);
            });

            this.scene.add(this.droneGroup);

            // Soft ground downwash / height-reference shadow decal directly below drone
            this.droneGroundShadow = new THREE.Mesh(
                new THREE.PlaneGeometry(2.6, 2.6),
                new THREE.MeshBasicMaterial({
                    map: this.textures.groundShadow(),
                    transparent: true,
                    opacity: 0.55,
                    depthWrite: false,
                })
            );
            this.droneGroundShadow.rotation.x = -Math.PI / 2;
            this.droneGroundShadow.position.y = 0.06;
            this.scene.add(this.droneGroundShadow);
        }

        buildHorizonMountains() {
            const THREE = this.THREE;
            const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
            const segs = 72;
            const radius = 435;
            const geo = new THREE.CylinderGeometry(radius, radius + 35, 92, segs, 2, true);
            const posAttr = geo.attributes.position;
            const rand = mulberry32(319);
            const ridgeProfile = [];
            for (let i = 0; i <= segs; i++) {
                const ang = (i / segs) * Math.PI * 2;
                const ridge =
                    Math.sin(ang * 5.0) * 18 +
                    Math.cos(ang * 11.0 + 1.2) * 12 +
                    Math.sin(ang * 19.0) * 6 +
                    (rand() - 0.5) * 8;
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
                    posAttr.setY(i, 28 + ridgeProfile[idx]);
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
            this.mountainRing.position.y = 0;
            this.worldGroup.add(this.mountainRing);
        }

        addTree(x, z, scale) {
            const THREE = this.THREE;
            const s = scale || 1.0;
            const tree = new THREE.Group();
            tree.position.set(x, 0, z);

            const trunkMat = new THREE.MeshStandardMaterial({ color: 0x5c422c, roughness: 0.92 });
            const foliageMat = new THREE.MeshStandardMaterial({ color: 0x2d5a32, roughness: 0.85, flatShading: true });
            const foliageTopMat = new THREE.MeshStandardMaterial({ color: 0x3b733e, roughness: 0.82, flatShading: true });

            const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.28 * s, 0.42 * s, 2.8 * s, 7), trunkMat);
            trunk.position.y = 1.4 * s;
            trunk.castShadow = true;
            trunk.receiveShadow = true;
            tree.add(trunk);

            const crown1 = new THREE.Mesh(new THREE.ConeGeometry(2.3 * s, 4.4 * s, 8), foliageMat);
            crown1.position.y = 4.2 * s;
            crown1.castShadow = true;
            crown1.receiveShadow = true;
            tree.add(crown1);

            const crown2 = new THREE.Mesh(new THREE.ConeGeometry(1.7 * s, 3.6 * s, 8), foliageTopMat);
            crown2.position.y = 6.3 * s;
            crown2.castShadow = true;
            tree.add(crown2);

            this.worldGroup.add(tree);
        }

        buildHelipadComplex() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            // Outer concrete apron
            const apron = new THREE.Mesh(
                new THREE.CylinderGeometry(5.6, 6.0, 0.12, 32),
                new THREE.MeshStandardMaterial({ color: 0x2c3440, roughness: 0.88 })
            );
            apron.position.set(0, 0.06, 0);
            apron.receiveShadow = true;
            this.worldGroup.add(apron);

            // Textured HD Helipad H disc
            const padTop = new THREE.Mesh(
                new THREE.CylinderGeometry(4.2, 4.35, 0.14, 40),
                [
                    new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.78 }),
                    new THREE.MeshStandardMaterial({ map: this.textures.helipad(), roughness: 0.72, metalness: 0.08 }),
                    new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.9 }),
                ]
            );
            padTop.position.set(0, 0.12, 0);
            padTop.receiveShadow = true;
            this.worldGroup.add(padTop);

            // 8 Perimeter Helipad Marker Lights
            for (let i = 0; i < 8; i++) {
                const ang = (i / 8) * Math.PI * 2 + Math.PI / 8;
                const lx = Math.cos(ang) * 4.55;
                const lz = Math.sin(ang) * 4.55;

                const housing = new THREE.Mesh(
                    new THREE.CylinderGeometry(0.14, 0.18, 0.14, 8),
                    new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.5, metalness: 0.5 })
                );
                housing.position.set(lx, 0.16, lz);
                this.worldGroup.add(housing);

                const bulbColor = i % 2 === 0 ? 0xf59e0b : 0x22c55e;
                const sprite = new THREE.Sprite(
                    new THREE.SpriteMaterial({
                        map: glowTex,
                        color: bulbColor,
                        transparent: true,
                        opacity: 0.85,
                        blending: THREE.AdditiveBlending,
                        depthWrite: false,
                    })
                );
                sprite.position.set(lx, 0.34, lz);
                sprite.scale.set(0.85, 0.85, 1);
                this.worldGroup.add(sprite);
                this.padBeacons.push({ sprite, phase: i * 0.75 });
            }
        }

        buildArena(arenaName) {
            const THREE = this.THREE;
            this.arena = arenaName;

            if (this.worldGroup) {
                this.scene.remove(this.worldGroup);
            }
            this.worldGroup = new THREE.Group();
            this.gates = [];
            this.colliders = [];
            this.movingCars = [];
            this.buildingMaterials = [];
            this.lampSprites = [];
            this.aviationLights = [];
            this.padBeacons = [];
            this.burstParticles = [];
            this.beaconMesh = null;

            // Textured HD Ground Plane
            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(920, 920),
                new THREE.MeshStandardMaterial({
                    map: this.textures.grass(arenaName === 'city'),
                    roughness: 0.94,
                    metalness: 0.0,
                })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            this.buildHorizonMountains();
            this.buildHelipadComplex();

            if (arenaName === 'training') {
                this.buildTrainingCourse();
            } else {
                this.buildCityMonasArena();
            }

            this.scene.add(this.worldGroup);
            this.applyAtmosphere(this.timeOfDay);
        }

        addGate(x, y, z, rotY, index, radius) {
            const THREE = this.THREE;
            const r = radius || 4.8;
            const gGroup = new THREE.Group();
            gGroup.position.set(x, y, z);
            gGroup.rotation.y = rotY;

            // Outer structural dark metallic frame
            const frameMat = new THREE.MeshStandardMaterial({
                color: 0x1e293b,
                roughness: 0.35,
                metalness: 0.72,
            });
            const outerFrame = new THREE.Mesh(new THREE.TorusGeometry(r + 0.32, 0.24, 14, 42), frameMat);
            outerFrame.castShadow = true;
            gGroup.add(outerFrame);

            // Inner glowing neon energy ring
            const ringMat = new THREE.MeshStandardMaterial({
                color: 0x38bdf8,
                emissive: 0x0284c7,
                emissiveIntensity: 0.75,
                roughness: 0.22,
                metalness: 0.15,
            });
            const torus = new THREE.Mesh(new THREE.TorusGeometry(r - 0.05, 0.16, 14, 42), ringMat);
            gGroup.add(torus);

            // Subtle translucent gate shimmer plane inside ring
            const innerHaloMat = new THREE.MeshBasicMaterial({
                color: 0x38bdf8,
                transparent: true,
                opacity: 0.08,
                side: THREE.DoubleSide,
                depthWrite: false,
            });
            const innerHalo = new THREE.Mesh(new THREE.RingGeometry(r - 0.85, r - 0.18, 36), innerHaloMat);
            gGroup.add(innerHalo);

            // Top Gate Number Sign Board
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

            // Support truss legs + concrete base footings
            const legH = Math.max(0.5, y - r);
            if (legH > 0.5) {
                const legMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.5, metalness: 0.6 });
                const baseMat = new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.85 });
                [-1, 1].forEach((side) => {
                    const lx = side * r * 0.72;
                    const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.26, legH, 10), legMat);
                    leg.position.set(lx, -r - legH / 2 + 0.5, 0);
                    leg.castShadow = true;
                    leg.receiveShadow = true;
                    gGroup.add(leg);

                    const base = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.45, 1.1), baseMat);
                    base.position.set(lx, -y + 0.22, 0);
                    base.receiveShadow = true;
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
            const count = 28;
            const positions = new Float32Array(count * 3);
            const velocities = [];
            for (let i = 0; i < count; i++) {
                positions[i * 3] = pos.x;
                positions[i * 3 + 1] = pos.y;
                positions[i * 3 + 2] = pos.z;
                const ang = (i / count) * Math.PI * 2 + Math.random() * 0.3;
                const spd = 6 + Math.random() * 11;
                velocities.push(
                    new THREE.Vector3(
                        Math.cos(ang) * spd,
                        (Math.random() - 0.35) * 10,
                        Math.sin(ang) * spd
                    )
                );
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

        addObstacleBox(x, y, z, w, h, d, color, emissive, customMat) {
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

            this.colliders.push({
                minX: x - w / 2 - 0.5,
                maxX: x + w / 2 + 0.5,
                minY: y - h / 2 - 0.4,
                maxY: y + h / 2 + 0.4,
                minZ: z - d / 2 - 0.5,
                maxZ: z + d / 2 + 0.5,
            });
            return mesh;
        }

        buildTrainingCourse() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            // Service access road behind helipad
            const accessRoad = new THREE.Mesh(
                new THREE.PlaneGeometry(9, 130),
                new THREE.MeshStandardMaterial({ map: this.textures.asphalt(10), roughness: 0.85 })
            );
            accessRoad.rotation.x = -Math.PI / 2;
            accessRoad.position.set(0, 0.03, 72);
            accessRoad.receiveShadow = true;
            this.worldGroup.add(accessRoad);

            // 10-Gate Progressive FPV & Drone Loop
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

            // Striped Slalom Pylons
            for (let i = 0; i < 6; i++) {
                const px = -18 - i * 11;
                const pz = -42 - (i % 2) * 14;
                this.addObstacleBox(px, 8, pz, 1.4, 16, 1.4, i % 2 === 0 ? 0xf59e0b : 0xe2e8f0);
                const cap = new THREE.Mesh(
                    new THREE.SphereGeometry(0.45, 10, 10),
                    new THREE.MeshBasicMaterial({ color: 0xf43f5e })
                );
                cap.position.set(px, 16.4, pz);
                this.worldGroup.add(cap);
            }

            // Observation & Radar Towers with glass facade + blinking aviation lights
            const towerSpecs = [
                { x: 36, z: -22, w: 7, h: 28, d: 7, v: 0 },
                { x: -36, z: -54, w: 9, h: 22, d: 9, v: 1 },
            ];
            towerSpecs.forEach((ts) => {
                const fac = this.textures.buildingFacade(ts.v);
                const mat = new THREE.MeshStandardMaterial({
                    map: fac.map,
                    emissiveMap: fac.emissiveMap,
                    emissive: 0xffffff,
                    emissiveIntensity: 0.15,
                    roughness: 0.35,
                    metalness: 0.45,
                });
                this.buildingMaterials.push(mat);
                this.addObstacleBox(ts.x, ts.h / 2, ts.z, ts.w, ts.h, ts.d, 0xffffff, 0, mat);

                // Rooftop antenna mast & warning light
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

            // Natural Perimeter Pine Grove (keeps flight corridor & gates 100% clear)
            const rand = mulberry32(2048);
            for (let i = 0; i < 62; i++) {
                const ang = (i / 62) * Math.PI * 2 + (rand() - 0.5) * 0.18;
                const rad = 102 + rand() * 95;
                const tx = Math.cos(ang) * rad;
                const tz = Math.sin(ang) * rad - 10;
                if (Math.abs(tx) < 12 && tz > 8 && tz < 140) continue; // keep road clear
                this.addTree(tx, tz, 0.9 + rand() * 1.15);
            }

            // Active Gate Vertical Guiding Light Pillar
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

        buildDetailedCar(colorHex) {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();
            const car = new THREE.Group();

            const paintMat = new THREE.MeshStandardMaterial({
                color: colorHex,
                roughness: 0.22,
                metalness: 0.65,
            });
            const glassMat = new THREE.MeshStandardMaterial({
                color: 0x0f172a,
                roughness: 0.12,
                metalness: 0.85,
            });
            const tireMat = new THREE.MeshStandardMaterial({ color: 0x111827, roughness: 0.9 });

            // Lower body
            const chassis = new THREE.Mesh(new THREE.BoxGeometry(2.05, 0.68, 4.45), paintMat);
            chassis.position.y = 0.56;
            chassis.castShadow = true;
            chassis.receiveShadow = true;
            car.add(chassis);

            // Cabin greenhouse
            const cabin = new THREE.Mesh(new THREE.BoxGeometry(1.72, 0.58, 2.25), glassMat);
            cabin.position.set(0, 1.12, -0.15);
            cabin.castShadow = true;
            car.add(cabin);

            // Roof panel
            const roof = new THREE.Mesh(new THREE.BoxGeometry(1.66, 0.08, 1.85), paintMat);
            roof.position.set(0, 1.43, -0.15);
            car.add(roof);

            // 4 Wheels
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

            // Headlights (+Z front) & Taillights (-Z rear)
            [-0.68, 0.68].forEach((lx) => {
                const hl = new THREE.Mesh(
                    new THREE.BoxGeometry(0.36, 0.16, 0.08),
                    new THREE.MeshBasicMaterial({ color: 0xfff8dc })
                );
                hl.position.set(lx, 0.62, 2.24);
                car.add(hl);

                const tl = new THREE.Mesh(
                    new THREE.BoxGeometry(0.42, 0.16, 0.08),
                    new THREE.MeshBasicMaterial({ color: 0xef4444 })
                );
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

        buildCityMonasArena() {
            const THREE = this.THREE;
            const glowTex = this.textures.softGlow();

            // Asphalt cross avenues with textured lane markings
            const roadMatNS = new THREE.MeshStandardMaterial({
                map: this.textures.asphalt(24),
                roughness: 0.84,
            });
            const roadNS = new THREE.Mesh(new THREE.PlaneGeometry(20, 440), roadMatNS);
            roadNS.rotation.x = -Math.PI / 2;
            roadNS.position.set(0, 0.04, -80);
            roadNS.receiveShadow = true;

            const roadMatEW = new THREE.MeshStandardMaterial({
                map: this.textures.asphalt(24),
                roughness: 0.84,
            });
            const roadEW = new THREE.Mesh(new THREE.PlaneGeometry(20, 440), roadMatEW);
            roadEW.rotation.x = -Math.PI / 2;
            roadEW.rotation.z = Math.PI / 2;
            roadEW.position.set(0, 0.045, -80);
            roadEW.receiveShadow = true;
            this.worldGroup.add(roadNS, roadEW);

            // Monas Central Granite Plaza
            const plaza = new THREE.Mesh(
                new THREE.BoxGeometry(34, 0.25, 34),
                new THREE.MeshStandardMaterial({ color: 0x9ca3af, roughness: 0.82 })
            );
            plaza.position.set(0, 0.125, -80);
            plaza.receiveShadow = true;
            this.worldGroup.add(plaza);

            // Detailed Multi-Part 3D Tugu Monas at (0, 0, -80)
            const marbleMat = new THREE.MeshStandardMaterial({
                color: 0xf1f5f9,
                roughness: 0.38,
                metalness: 0.12,
            });
            const graniteMat = new THREE.MeshStandardMaterial({
                color: 0x64748b,
                roughness: 0.62,
                metalness: 0.15,
            });

            // Base museum terrace + flared goblet (cawan)
            this.addObstacleBox(0, 2.2, -80, 20, 4.4, 20, 0x64748b, 0, graniteMat);
            const cawan = new THREE.Mesh(new THREE.CylinderGeometry(8.8, 5.2, 4.5, 4), marbleMat);
            cawan.rotation.y = Math.PI / 4;
            cawan.position.set(0, 6.6, -80);
            cawan.castShadow = true;
            cawan.receiveShadow = true;
            this.worldGroup.add(cawan);

            // Tall tapered obelisk shaft
            this.addObstacleBox(0, 30, -80, 4.4, 45, 4.4, 0xf1f5f9, 0, marbleMat);

            // Viewing deck crown
            const crown = new THREE.Mesh(new THREE.BoxGeometry(6.6, 1.8, 6.6), graniteMat);
            crown.position.set(0, 52.8, -80);
            crown.castShadow = true;
            this.worldGroup.add(crown);

            // Iconic Golden Flame (Lidah Api Emas) + radiant aura
            const goldMat = new THREE.MeshStandardMaterial({
                color: 0xfbbf24,
                emissive: 0xd97706,
                emissiveIntensity: 0.95,
                roughness: 0.18,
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

            // Detailed Surrounding City Skyscrapers with Glass Curtain Walls & Rooftops
            const buildings = [
                [-46, -42, 22, 42, 22],
                [46, -42, 24, 52, 20],
                [-52, -118, 26, 64, 24],
                [52, -118, 22, 48, 26],
                [-95, -78, 28, 36, 28],
                [95, -78, 28, 58, 26],
                [-48, 26, 24, 34, 20],
                [50, 28, 22, 40, 22],
                [0, -152, 34, 46, 20],
                [-95, -145, 24, 54, 24],
                [95, -145, 26, 44, 24],
            ];
            const roofMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.85, metalness: 0.15 });
            buildings.forEach(([x, z, w, h, d], i) => {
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

                const mesh = this.addObstacleBox(x, h / 2, z, w, h, d, 0xffffff, 0, [
                    wallMat,
                    wallMat,
                    roofMat,
                    roofMat,
                    wallMat,
                    wallMat,
                ]);
                // Keep mesh material array cleanly textured
                mesh.castShadow = true;

                // Rooftop mechanical penthouse + spire
                const penthouse = new THREE.Mesh(
                    new THREE.BoxGeometry(w * 0.42, 3.2, d * 0.42),
                    roofMat
                );
                penthouse.position.set(x, h + 1.6, z);
                penthouse.castShadow = true;
                this.worldGroup.add(penthouse);

                const spire = new THREE.Mesh(
                    new THREE.CylinderGeometry(0.14, 0.26, 8.5, 8),
                    new THREE.MeshStandardMaterial({ color: 0x94a3b8, metalness: 0.8, roughness: 0.3 })
                );
                spire.position.set(x, h + 6.5, z);
                this.worldGroup.add(spire);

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
                avLight.position.set(x, h + 11.0, z);
                avLight.scale.set(2.8, 2.8, 1);
                this.worldGroup.add(avLight);
                this.aviationLights.push({ sprite: avLight, phase: i * 0.85 });
            });

            // Street Lamps & Boulevard Trees along Main Avenue
            const poleMat = new THREE.MeshStandardMaterial({ color: 0x475569, metalness: 0.7, roughness: 0.35 });
            for (let z = -140; z <= 20; z += 32) {
                if (Math.abs(z + 80) < 24) continue;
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
                this.addTree(-20, z + 12, 0.95);
                this.addTree(20, z + 12, 0.95);
            }

            // 6 Patrol Gates circling Monas & City Buildings
            this.addGate(0, 14, -36, 0, 0, 5.5);
            this.addGate(32, 24, -80, -Math.PI / 2, 1, 5.5);
            this.addGate(0, 34, -122, Math.PI, 2, 5.5);
            this.addGate(-32, 22, -80, Math.PI / 2, 3, 5.5);
            this.addGate(-28, 12, -18, -0.7, 4, 5.5);
            this.addGate(28, 12, -18, 0.7, 5, 5.5);

            // 6 Multi-Part Moving Vehicles on the Avenues
            const carColors = [0x38bdf8, 0xf59e0b, 0xef4444, 0x22c55e, 0xe2e8f0, 0xa855f7];
            for (let i = 0; i < 6; i++) {
                const car = this.buildDetailedCar(carColors[i]);
                this.worldGroup.add(car);
                this.movingCars.push({
                    mesh: car,
                    axis: i % 2 === 0 ? 'z' : 'x',
                    lane: i % 2 === 0 ? (i < 3 ? 4.5 : -4.5) : i < 3 ? -75.5 : -84.5,
                    pos: -140 + i * 48,
                    speed: (i % 3 === 0 ? 12 : 16) * (i < 3 ? 1 : -1),
                });
            }

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.42, 0.72, 90, 16, 1, true),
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

        updateGateVisuals() {
            this.gates.forEach((g, idx) => {
                if (idx === this.nextGateIndex) {
                    g.mat.color.setHex(0x22c55e);
                    g.mat.emissive.setHex(0x16a34a);
                    g.mat.emissiveIntensity = 1.1;
                    g.haloMat.color.setHex(0x4ade80);
                    g.haloMat.opacity = 0.16;
                    if (this.beaconMesh) {
                        this.beaconMesh.position.set(g.pos.x, 42, g.pos.z);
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
            this.buildArena(arenaName);
            this.resetDrone();
        }

        setCameraView(view) {
            this.cameraView = view;
            this.cameraSnapPending = true;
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
            this.quality = qualityKey;
            const preset = QUALITY_PRESETS[qualityKey];
            saveGfxPrefs({ quality: this.quality, timeOfDay: this.timeOfDay });

            if (this.renderer) {
                this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, preset.maxDpr));
            }
            if (this.textures && this.renderer) {
                const maxAniso = Math.min(preset.anisotropy, this.renderer.capabilities.getMaxAnisotropy() || 4);
                this.textures.setAnisotropy(maxAniso);
            }
            if (this.sunLight) {
                this.sunLight.shadow.mapSize.set(preset.shadowMapSize, preset.shadowMapSize);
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
            this.applyAtmosphere(this.timeOfDay);
            this.pushTelemetry(true);
        }

        setTimeOfDay(tod) {
            if (!ATMOSPHERE_THEMES[tod]) return;
            this.timeOfDay = tod;
            saveGfxPrefs({ quality: this.quality, timeOfDay: this.timeOfDay });
            this.applyAtmosphere(tod);
            this.pushTelemetry(true);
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
            if (e.code === 'KeyR') {
                this.resetDrone();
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
        }

        readInputs(dt) {
            // 1. Keyboard baseline (Mode 2: Left WASD = Throttle/Yaw, Right Arrows = Pitch/Roll)
            let thr = (this.keys['KeyW'] ? 1 : 0) - (this.keys['KeyS'] ? 1 : 0);
            let yaw = (this.keys['KeyD'] ? 1 : 0) - (this.keys['KeyA'] ? 1 : 0);
            let pitch = (this.keys['ArrowUp'] ? 1 : 0) - (this.keys['ArrowDown'] ? 1 : 0);
            let roll = (this.keys['ArrowRight'] ? 1 : 0) - (this.keys['ArrowLeft'] ? 1 : 0);

            // Gimbal Pitch (Q / E)
            if (this.keys['KeyE']) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg - 48 * dt, -90, 15);
            if (this.keys['KeyQ']) this.gimbalPitchDeg = clamp(this.gimbalPitchDeg + 48 * dt, -90, 15);

            // Emergency Hover Brake (Space in Mavic mode)
            if (this.keys['Space'] && this.flightMode === 'mavic_gps') {
                this.vel.multiplyScalar(Math.exp(-7 * dt));
            }

            // 2. Direct DJI USB Serial (Web Serial API) OR Standard USB Gamepad (Web Gamepad API)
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

                // Axis 4 = DJI Remote Gimbal Thumb Wheel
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

            // Exponential input smoothing (eliminates 40Hz serial steps & binary keyboard snaps)
            const stickSmoothRate =
                this.flightMode === 'mavic_gps' ? 11.5 : this.flightMode === 'fpv_angle' ? 17.0 : 26.0;
            const alpha = dampFactor(stickSmoothRate, dt);
            this.smoothSticks.throttle = lerp(this.smoothSticks.throttle, this.sticks.throttle, alpha);
            this.smoothSticks.yaw = lerp(this.smoothSticks.yaw, this.sticks.yaw, alpha);
            this.smoothSticks.pitch = lerp(this.smoothSticks.pitch, this.sticks.pitch, alpha);
            this.smoothSticks.roll = lerp(this.smoothSticks.roll, this.sticks.roll, alpha);

            this.smoothGimbalPitchDeg = lerp(
                this.smoothGimbalPitchDeg,
                this.gimbalPitchDeg,
                dampFactor(9.5, dt)
            );
        }

        stepPhysics(dt, nowMs) {
            const THREE = this.THREE;
            this.simClockSec += dt;

            if (this.crashed) {
                this.vel.multiplyScalar(Math.exp(-4.5 * dt));
                return;
            }

            const { throttle, yaw, pitch, roll } = this.smoothSticks;

            // Organic wind gust vector
            const windX =
                this.windLevel > 0
                    ? (Math.sin(nowMs * 0.0007) * 0.65 + Math.sin(nowMs * 0.0019) * 0.35) * this.windLevel * 0.45
                    : 0;
            const windZ =
                this.windLevel > 0
                    ? (Math.cos(nowMs * 0.0005) * 0.65 + Math.cos(nowMs * 0.0014) * 0.35) * this.windLevel * 0.38
                    : 0;

            if (this.flightMode === 'mavic_gps') {
                // Silky-smooth DJI Mavic 2 Enterprise P-GPS / Tripod / Sport flight model
                const tierMap = {
                    tripod: { maxHoriz: 7.5, maxVert: 3.6, yawRate: 1.05, tilt: 0.16, accel: 3.8 },
                    normal: { maxHoriz: 16.5, maxVert: 6.5, yawRate: 1.85, tilt: 0.32, accel: 4.9 },
                    sport: { maxHoriz: 28.5, maxVert: 9.5, yawRate: 2.4, tilt: 0.48, accel: 6.2 },
                };
                const t = tierMap[this.mavicSpeedTier] || tierMap.normal;

                this.yawRad -= yaw * t.yawRate * dt;
                const fwdX = -Math.sin(this.yawRad);
                const fwdZ = -Math.cos(this.yawRad);
                const rightX = Math.cos(this.yawRad);
                const rightZ = -Math.sin(this.yawRad);

                const targetVx = (fwdX * pitch + rightX * roll) * t.maxHoriz + windX * 0.25;
                const targetVz = (fwdZ * pitch + rightZ * roll) * t.maxHoriz + windZ * 0.25;
                const targetVy = throttle * t.maxVert;

                // Frame-rate independent exponential velocity blending
                const horizBlend = dampFactor(t.accel, dt);
                const vertBlend = dampFactor(5.4, dt);
                this.vel.x = lerp(this.vel.x, targetVx, horizBlend);
                this.vel.z = lerp(this.vel.z, targetVz, horizBlend);
                this.vel.y = lerp(this.vel.y, targetVy, vertBlend);

                // Smooth aerodynamic banking tied to both stick & lateral acceleration
                const hoverSwayP = this.airborne ? Math.sin(this.simClockSec * 1.9) * 0.007 : 0;
                const hoverSwayR = this.airborne ? Math.cos(this.simClockSec * 1.55) * 0.007 : 0;
                const targetPitch = -pitch * t.tilt + hoverSwayP;
                const targetRoll = -roll * t.tilt + hoverSwayR;
                const attBlend = dampFactor(8.0, dt);
                this.pitchRad = lerp(this.pitchRad, targetPitch, attBlend);
                this.rollRad = lerp(this.rollRad, targetRoll, attBlend);
                this._eTmp1.set(this.pitchRad, this.yawRad, this.rollRad, 'YXZ');
                this.quat.setFromEuler(this._eTmp1);
            } else if (this.flightMode === 'fpv_angle') {
                // FPV Angle Mode: Manual throttle + smooth self-level up to 48 deg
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
                const thrustAcc = thr01 * 24.5;
                this.vel.addScaledVector(upVec, thrustAcc * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.35 * dt;
                this.vel.z += windZ * 0.35 * dt;
                this.vel.multiplyScalar(Math.exp(-0.68 * dt));
            } else {
                // FPV ACRO Mode: Full 6-DOF Quaternion manual rotation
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
                const thrustAcc = thr01 * 28.0;
                this.vel.addScaledVector(upVec, thrustAcc * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.45 * dt;
                this.vel.z += windZ * 0.45 * dt;
                this.vel.multiplyScalar(Math.exp(-0.46 * dt));
            }

            // Integrate position
            this.pos.addScaledVector(this.vel, dt);

            // Soft geofence arena bounds
            this.pos.x = clamp(this.pos.x, -260, 260);
            this.pos.z = clamp(this.pos.z, -260, 260);
            this.pos.y = clamp(this.pos.y, 0.42, 165);

            // Ground contact & landing detection
            if (this.pos.y <= 0.45) {
                const impactSpeed = Math.abs(this.vel.y);
                if (this.airborne && impactSpeed > 9.5 && this.flightMode !== 'mavic_gps') {
                    this.triggerCrash('HARD IMPACT TANAH! Tekan R untuk Reset.');
                    return;
                }
                if (this.airborne && Math.hypot(this.pos.x, this.pos.z) <= 4.3 && impactSpeed < 5.5) {
                    this.landedScore = 'PENDARATAN PRESISI DI HELIPAD H!';
                    playChime([660, 880, 1100], 0.08);
                }
                this.pos.y = 0.45;
                if (this.vel.y < 0) this.vel.y = 0;
                const groundFriction = Math.exp(-9.0 * dt);
                this.vel.x *= groundFriction;
                this.vel.z *= groundFriction;
                this.airborne = false;
            } else {
                this.airborne = true;
                this.landedScore = '';
                if (!this.lapStartedAt) {
                    this.lapStartedAt = performance.now();
                }
            }

            // Obstacle collision checks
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

            // Gate checkpoint check + celebration burst
            if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const g = this.gates[this.nextGateIndex];
                if (this.pos.distanceTo(g.pos) <= g.radius + 0.9) {
                    g.passed = true;
                    this.gatesPassed += 1;
                    this.spawnGateBurst(g.pos);
                    this.nextGateIndex += 1;
                    playChime([880, 1320], 0.07);

                    if (this.nextGateIndex >= this.gates.length) {
                        const elapsed = this.lapStartedAt ? (performance.now() - this.lapStartedAt) / 1000 : 0;
                        if (elapsed > 1 && (this.bestLapSec === null || elapsed < this.bestLapSec)) {
                            this.bestLapSec = Number(elapsed.toFixed(1));
                        }
                        playChime([784, 1046, 1318, 1568], 0.09);
                        this.nextGateIndex = 0;
                        this.gates.forEach((gt) => {
                            gt.passed = false;
                        });
                        this.lapStartedAt = performance.now();
                    }
                    this.updateGateVisuals();
                }
            }

            // Drain simulated battery gently while airborne
            if (this.airborne) {
                const drain = (0.045 + this.vel.length() * 0.0022) * dt;
                this.batteryPct = Math.max(5, this.batteryPct - drain);
            }

            // Update moving vehicles in City Monas arena (oriented accurately along heading)
            this.movingCars.forEach((c) => {
                c.pos += c.speed * dt;
                if (c.pos > 160) c.pos = -160;
                if (c.pos < -160) c.pos = 160;
                if (c.axis === 'z') {
                    c.mesh.position.set(c.lane, 0.05, c.pos);
                    c.mesh.rotation.y = c.speed >= 0 ? 0 : Math.PI;
                } else {
                    c.mesh.position.set(c.pos, 0.05, c.lane);
                    c.mesh.rotation.y = c.speed >= 0 ? Math.PI / 2 : -Math.PI / 2;
                }
            });

            if (this.lapStartedAt && this.airborne) {
                this.lapElapsedSec = Number(((performance.now() - this.lapStartedAt) / 1000).toFixed(1));
            }
        }

        updateAtmosphereAndEffects(dt) {
            const t = this.simClockSec;

            // Keep sky dome centered on camera so horizon never clips
            if (this.skyDome && this.camera) {
                this.skyDome.position.set(this.camera.position.x, 0, this.camera.position.z);
            }

            // Snap directional shadow frustum to drone neighborhood (texel-snapped = razor-sharp & zero shimmer)
            if (this.sunLight) {
                const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
                const snapX = Math.round(this.pos.x / 2) * 2;
                const snapZ = Math.round(this.pos.z / 2) * 2;
                this.sunLight.target.position.set(snapX, 0, snapZ);
                const dir = this._vTmp1.set(...theme.sunDir).normalize();
                this.sunLight.position.set(
                    snapX + dir.x * 165,
                    Math.max(40, dir.y * 165),
                    snapZ + dir.z * 165
                );
            }

            // Gentle cloud drift
            const windBoost = 1 + this.windLevel * 0.25;
            for (let i = 0; i < this.clouds.length; i++) {
                const c = this.clouds[i];
                c.sprite.position.x += c.speed * windBoost * dt;
                if (c.sprite.position.x > 360) c.sprite.position.x = -360;
            }

            // Pulsing rooftop aviation beacons & helipad lights
            for (let i = 0; i < this.aviationLights.length; i++) {
                const a = this.aviationLights[i];
                const pulse = 0.25 + 0.75 * Math.pow(Math.max(0, Math.sin(t * 2.6 + a.phase)), 4);
                a.sprite.material.opacity = pulse;
            }
            for (let i = 0; i < this.padBeacons.length; i++) {
                const p = this.padBeacons[i];
                p.sprite.material.opacity = 0.45 + 0.55 * (0.5 + 0.5 * Math.sin(t * 3.0 + p.phase));
            }
            if (this.strobeSprite) {
                const strobeCycle = (t * 1.4) % 1.0;
                this.strobeSprite.material.opacity = strobeCycle < 0.1 ? 1.0 : 0.08;
            }

            // Active gate soft breathing glow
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

            // Ambient air-speed motes wrapped in a box around the camera (subtle speed depth cue)
            if (this.airParticles && this.camera) {
                const spd = this.vel.length();
                this.airParticles.material.opacity = clamp(0.08 + spd * 0.014, 0.08, 0.42);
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
            const THREE = this.THREE;
            const hoverBobY =
                this.airborne && this.flightMode === 'mavic_gps' && this.vel.length() < 1.5
                    ? Math.sin(this.simClockSec * 2.6) * 0.028
                    : 0;

            this.droneGroup.position.set(this.pos.x, this.pos.y + hoverBobY, this.pos.z);
            this.droneGroup.quaternion.copy(this.quat);
            this.droneGroup.visible = this.cameraView !== 'fpv';

            // Physically articulate the 3-axis gimbal lens on the 3D drone model
            if (this.gimbalPivot) {
                const gimbalTargetRad =
                    this.flightMode === 'mavic_gps'
                        ? (this.smoothGimbalPitchDeg * Math.PI) / 180
                        : (this.fpvUptiltDeg * Math.PI) / 180;
                this.gimbalPivot.rotation.x = gimbalTargetRad;
            }

            // Ground downwash shadow directly beneath drone
            if (this.droneGroundShadow) {
                const alt = Math.max(0, this.pos.y - 0.45);
                const shadowScale = clamp(1.0 + alt * 0.075, 1.0, 3.2);
                this.droneGroundShadow.position.set(this.pos.x, 0.065, this.pos.z);
                this.droneGroundShadow.scale.set(shadowScale, shadowScale, 1);
                this.droneGroundShadow.material.opacity = clamp(0.56 - alt * 0.022, 0.0, 0.56);
            }

            // Frame-rate independent smooth rotor spin & motion-blur fade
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
                if (r.userData.blurMat) {
                    r.userData.blurMat.opacity = blurOpacity;
                }
                if (r.userData.bladeMesh && r.userData.bladeMesh.material) {
                    r.userData.bladeMesh.material.transparent = bladeOpacity < 0.9;
                    r.userData.bladeMesh.material.opacity = bladeOpacity;
                }
            });

            // Dynamic FOV subtly widens with airspeed for fluid speed sensation
            const baseFov = this.cameraView === 'los' ? 56 : this.cameraView === 'chase' ? 68 : 74;
            const maxExtraFov = this.cameraView === 'los' ? 0 : 12;
            const targetFov = baseFov + clamp((speedMs / 28) * maxExtraFov, 0, maxExtraFov);
            const nextFov = lerp(this.currentFov, targetFov, dampFactor(5.5, dt));
            if (Math.abs(nextFov - this.currentFov) > 0.02) {
                this.currentFov = nextFov;
                this.camera.fov = this.currentFov;
                this.camera.updateProjectionMatrix();
            }

            // Camera Positioning & Stabilization
            if (this.cameraView === 'fpv') {
                this.camera.position.set(this.pos.x, this.pos.y + hoverBobY, this.pos.z);

                if (this.flightMode === 'mavic_gps') {
                    // Authentic 3-axis stabilized Mavic 2 gimbal: keeps horizon silky level!
                    const gimbalRad = (this.smoothGimbalPitchDeg * Math.PI) / 180;
                    const subtleBank = this.rollRad * 0.07; // tiny natural immersion hint
                    this._eTmp1.set(gimbalRad, this.yawRad, subtleBank, 'YXZ');
                    this._qTmp1.setFromEuler(this._eTmp1);
                    if (this.cameraSnapPending) {
                        this.fpvSmoothQuat.copy(this._qTmp1);
                    } else {
                        this.fpvSmoothQuat.slerp(this._qTmp1, dampFactor(16, dt));
                    }
                    this.camera.quaternion.copy(this.fpvSmoothQuat);
                } else {
                    // FPV Angle / Acro: locked to frame + uptilt with micro-jitter damping
                    this._qTmp1.copy(this.quat);
                    this._qTmp2.setFromAxisAngle(this._vTmp1.set(1, 0, 0), (this.fpvUptiltDeg * Math.PI) / 180);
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
                // Cinematic Spring-Damped 3D Chase Camera (horizon-level follow + velocity look-ahead)
                const yawQuat = this._qTmp1.setFromAxisAngle(this._vTmp1.set(0, 1, 0), this.yawRad);
                const followQuat = this.flightMode === 'fpv_acro' ? this.quat : yawQuat;

                const distBack = 3.9 + clamp(speedMs * 0.045, 0, 1.4);
                const backOffset = this._vTmp2.set(0, 1.48, distBack).applyQuaternion(followQuat);
                const desiredCamPos = this._vTmp3.copy(this.pos).add(backOffset);
                desiredCamPos.y = Math.max(0.88, desiredCamPos.y);

                // Smooth look-ahead point slightly in front of drone trajectory
                const lookAhead = this._vTmp1
                    .copy(this.pos)
                    .addScaledVector(this.vel, 0.14);
                lookAhead.y = Math.max(0.45, lookAhead.y + 0.18);

                if (this.cameraSnapPending) {
                    this.chaseCamPos.copy(desiredCamPos);
                    this.chaseLookTarget.copy(lookAhead);
                    this.cameraSnapPending = false;
                } else {
                    this.chaseCamPos.lerp(desiredCamPos, dampFactor(7.2, dt));
                    this.chaseLookTarget.lerp(lookAhead, dampFactor(11.5, dt));
                }

                this.camera.position.copy(this.chaseCamPos);
                this.camera.lookAt(this.chaseLookTarget);
            } else {
                // LOS: Pilot standing next to Helipad watching the drone smoothly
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
            const rect = this.containerEl.getBoundingClientRect();
            const w = Math.max(1, Math.round(rect.width));
            const h = Math.max(1, Math.round(rect.height));
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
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

            const theme = ATMOSPHERE_THEMES[this.timeOfDay] || ATMOSPHERE_THEMES.day;
            const euler = this._eTmp1.setFromQuaternion(this.quat, 'YXZ');
            const pitchDeg = (euler.x * 180) / Math.PI;
            const rollRad = euler.z;
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;

            const cx = w / 2;
            const cy = h / 2;

            // Subtle crisp dark drop-shadow so green/amber HUD lines pop clearly even against bright daytime skies
            ctx.shadowColor = theme.osdBackdrop ? 'rgba(0, 0, 0, 0.72)' : 'rgba(0, 0, 0, 0.35)';
            ctx.shadowBlur = theme.osdBackdrop ? 4 : 2;
            ctx.shadowOffsetX = 0;
            ctx.shadowOffsetY = 1;

            // 1. Artificial Horizon & Pitch Ladder (center cockpit)
            ctx.save();
            ctx.translate(cx, cy);
            ctx.rotate(-rollRad);

            const pxPerDeg = 3.2;
            ctx.strokeStyle = 'rgba(74, 222, 128, 0.82)';
            ctx.fillStyle = 'rgba(134, 239, 172, 0.95)';
            ctx.font = 'bold 10px monospace';
            ctx.lineWidth = 1.6;

            for (let deg = -30; deg <= 30; deg += 10) {
                const y = (deg + pitchDeg) * pxPerDeg;
                if (Math.abs(y) > h * 0.24) continue;
                const halfW = deg === 0 ? 78 : 34;
                const gap = deg === 0 ? 18 : 14;
                if (deg < 0) ctx.setLineDash([4, 3]);
                else ctx.setLineDash([]);

                ctx.beginPath();
                ctx.moveTo(-halfW, y);
                ctx.lineTo(-gap, y);
                ctx.moveTo(gap, y);
                ctx.lineTo(halfW, y);
                ctx.stroke();

                if (deg !== 0) {
                    ctx.fillText(String(deg), halfW + 6, y + 3);
                    ctx.fillText(String(deg), -halfW - 22, y + 3);
                }
            }
            ctx.setLineDash([]);
            ctx.restore();

            // Fixed center aircraft reticle
            ctx.save();
            ctx.strokeStyle = '#F59E0B';
            ctx.lineWidth = 2.2;
            ctx.beginPath();
            ctx.moveTo(cx - 18, cy);
            ctx.lineTo(cx - 6, cy);
            ctx.lineTo(cx - 6, cy + 5);
            ctx.moveTo(cx + 18, cy);
            ctx.lineTo(cx + 6, cy);
            ctx.lineTo(cx + 6, cy + 5);
            ctx.stroke();
            ctx.fillStyle = '#F59E0B';
            ctx.beginPath();
            ctx.arc(cx, cy, 2.2, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();

            // 2. Top Compass Heading Tape
            ctx.save();
            ctx.shadowBlur = 0;
            const tapeW = Math.min(300, w * 0.4);
            ctx.fillStyle = 'rgba(6, 13, 20, 0.72)';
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

            // 3. Directional Target Marker Toward Next Gate
            if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const gPos = this.gates[this.nextGateIndex].pos.clone();
                const distM = Math.round(this.pos.distanceTo(gPos));
                const proj = gPos.project(this.camera);
                const sx = (proj.x * 0.5 + 0.5) * w;
                const sy = (-proj.y * 0.5 + 0.5) * h;

                if (proj.z < 1 && sx > 40 && sx < w - 40 && sy > 40 && sy < h - 40) {
                    ctx.save();
                    ctx.strokeStyle = '#4ADE80';
                    ctx.lineWidth = 1.8;
                    ctx.strokeRect(sx - 18, sy - 18, 36, 36);
                    ctx.font = 'bold 10px monospace';
                    ctx.fillStyle = '#ECFDF5';
                    ctx.textAlign = 'center';
                    ctx.fillText(`GATE ${this.nextGateIndex + 1} · ${distM}m`, sx, sy - 23);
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
            if (!force && now - this.lastTelemetryPush < 70) return;
            this.lastTelemetryPush = now;

            const euler = this._eTmp1.setFromQuaternion(this.quat, 'YXZ');
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;

            this.onStateUpdate({
                arena: this.arena,
                flightMode: this.flightMode,
                mavicSpeedTier: this.mavicSpeedTier,
                cameraView: this.cameraView,
                fpvUptiltDeg: this.fpvUptiltDeg,
                windLevel: this.windLevel,
                quality: this.quality,
                timeOfDay: this.timeOfDay,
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

            this.readInputs(dt);
            this.stepPhysics(dt, now);
            this.syncDroneTransform(dt);
            this.updateAtmosphereAndEffects(dt);
            this.renderer.render(this.scene, this.camera);
            this.drawOsdHud();
            this.sound.update(this.smoothSticks.throttle, this.vel.length(), this.airborne);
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
            if (this.textures) this.textures.dispose();
            if (this.renderer) {
                this.renderer.dispose();
            }
        }
    }

    window.DroneFpvSimulator = {
        DroneSimulatorEngine,
        DEFAULT_CALIBRATION,
    };
})(window);
