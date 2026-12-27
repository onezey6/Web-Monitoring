/**
 * MonitorBos Aerial AI Vision Engine (Tahap 1 — 100% Client-Side, 0% Server Load)
 * Supports:
 *  - Real-time Object & Crowd Detection (TensorFlow.js + COCO-SSD lazy-loaded on demand)
 *  - Target Filters: all | person | vehicle
 *  - Crowd Threshold Alert with Web Audio tactical ping
 *  - Thermal / IR / MSX Hotspot Detector (for DJI Mavic 2 Enterprise Dual night/SAR ops)
 *  - Pixel-accurate object-cover bounding box alignment + Watermark Snapshot compositing
 */
(function (window) {
    'use strict';

    const VEHICLE_CLASSES = new Set(['car', 'motorcycle', 'bus', 'truck', 'bicycle', 'boat', 'airplane', 'train']);
    const BAG_CLASSES = new Set(['backpack', 'handbag', 'suitcase']);

    const LABEL_MAP = {
        person: 'ORANG',
        car: 'MOBIL',
        motorcycle: 'MOTOR',
        bus: 'BUS',
        truck: 'TRUK',
        bicycle: 'SEPEDA',
        boat: 'PERAHU',
        airplane: 'PESAWAT',
        backpack: 'RANSEL',
        handbag: 'TAS',
        suitcase: 'KOPER',
        dog: 'ANJING',
        horse: 'KUDA',
        bird: 'BURUNG',
        umbrella: 'PAYUNG',
    };

    function loadScript(src) {
        return new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[src="${src}"]`);
            if (existing) {
                if (existing.dataset.loaded === '1') {
                    resolve();
                    return;
                }
                existing.addEventListener('load', () => resolve(), { once: true });
                existing.addEventListener('error', () => reject(new Error('Gagal memuat ' + src)), { once: true });
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.async = true;
            s.crossOrigin = 'anonymous';
            s.onload = () => {
                s.dataset.loaded = '1';
                resolve();
            };
            s.onerror = () => reject(new Error('Gagal memuat ' + src));
            document.head.appendChild(s);
        });
    }

    const ModelLoader = {
        model: null,
        promise: null,

        async ensureLoaded() {
            if (this.model) return this.model;
            if (this.promise) return this.promise;

            this.promise = (async () => {
                if (!window.tf) {
                    await loadScript('https://cdn.jsdelivr.net/npm/@tensorflow/tfjs@4.22.0/dist/tf.min.js');
                }
                if (!window.cocoSsd) {
                    await loadScript('https://cdn.jsdelivr.net/npm/@tensorflow-models/coco-ssd@2.2.3/dist/coco-ssd.min.js');
                }
                try {
                    if (window.tf && window.tf.ready) {
                        await window.tf.ready();
                    }
                } catch (_) {}
                this.model = await window.cocoSsd.load({ base: 'lite_mobilenet_v2' });
                return this.model;
            })();

            try {
                return await this.promise;
            } catch (err) {
                this.promise = null;
                throw err;
            }
        },
    };

    function playTacticalAlertBeep() {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;

            [780, 1020].forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.14);
                gain.gain.setValueAtTime(0.001, now + idx * 0.14);
                gain.gain.exponentialRampToValueAtTime(0.08, now + idx * 0.14 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.14 + 0.12);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.14);
                osc.stop(now + idx * 0.14 + 0.13);
            });
            setTimeout(() => ctx.close().catch(() => {}), 500);
        } catch (_) {}
    }

    function computeCoverTransform(videoEl, canvasW, canvasH) {
        const vw = videoEl.videoWidth || 1280;
        const vh = videoEl.videoHeight || 720;
        const scale = Math.max(canvasW / vw, canvasH / vh);
        const offsetX = (canvasW - vw * scale) / 2;
        const offsetY = (canvasH - vh * scale) / 2;
        return { vw, vh, scale, offsetX, offsetY };
    }

    function drawCornerBox(ctx, x, y, w, h, color, label) {
        const corner = Math.max(8, Math.min(18, Math.min(w, h) * 0.28));

        ctx.save();
        ctx.fillStyle = color + '18';
        ctx.fillRect(x, y, w, h);

        ctx.strokeStyle = color + '66';
        ctx.lineWidth = 1;
        ctx.strokeRect(x, y, w, h);

        ctx.strokeStyle = color;
        ctx.lineWidth = 2.4;
        ctx.beginPath();
        // Top-left
        ctx.moveTo(x, y + corner); ctx.lineTo(x, y); ctx.lineTo(x + corner, y);
        // Top-right
        ctx.moveTo(x + w - corner, y); ctx.lineTo(x + w, y); ctx.lineTo(x + w, y + corner);
        // Bottom-right
        ctx.moveTo(x + w, y + h - corner); ctx.lineTo(x + w, y + h); ctx.lineTo(x + w - corner, y + h);
        // Bottom-left
        ctx.moveTo(x + corner, y + h); ctx.lineTo(x, y + h); ctx.lineTo(x, y + h - corner);
        ctx.stroke();

        if (label) {
            ctx.font = 'bold 11px monospace';
            const padX = 6;
            const textW = ctx.measureText(label).width;
            const tagH = 18;
            const tagY = y > tagH + 4 ? y - tagH - 2 : y + 2;

            ctx.fillStyle = 'rgba(5, 8, 15, 0.86)';
            ctx.fillRect(x, tagY, textW + padX * 2, tagH);
            ctx.fillStyle = color;
            ctx.fillRect(x, tagY, 3, tagH);
            ctx.fillStyle = '#F8FAFC';
            ctx.fillText(label, x + padX + 1, tagY + 13);
        }
        ctx.restore();
    }

    function detectThermalHotspots(videoEl, offscreenCanvas, sensitivity) {
        const W = 160;
        const H = 90;
        if (offscreenCanvas.width !== W || offscreenCanvas.height !== H) {
            offscreenCanvas.width = W;
            offscreenCanvas.height = H;
        }
        const octx = offscreenCanvas.getContext('2d', { willReadFrequently: true });
        if (!octx) return { boxes: [], areaPct: 0 };

        octx.drawImage(videoEl, 0, 0, W, H);
        const img = octx.getImageData(0, 0, W, H).data;

        // Grid clustering (32x18 cells of 5x5 px)
        const cols = 32;
        const rows = 18;
        const cellW = W / cols;
        const cellH = H / rows;
        const lumMin = sensitivity === 'high' ? 195 : (sensitivity === 'low' ? 232 : 215);

        const hotGrid = new Uint8Array(cols * rows);
        const heatScore = new Float32Array(cols * rows);
        let hotPixels = 0;
        const totalScanned = (W - 20) * (H - 12);

        for (let y = 6; y < H - 6; y++) {
            for (let x = 10; x < W - 10; x++) {
                const i = (y * W + x) * 4;
                const r = img[i];
                const g = img[i + 1];
                const b = img[i + 2];
                const lum = 0.299 * r + 0.587 * g + 0.114 * b;

                // White-hot IR OR Ironbow orange/yellow thermal signature
                const isWhiteHot = lum >= lumMin && Math.abs(r - b) < 42;
                const isWarmThermal = r >= 210 && g >= 90 && b <= 135 && (r - b) >= 85;

                if (isWhiteHot || isWarmThermal) {
                    hotPixels++;
                    const cx = Math.min(cols - 1, Math.floor(x / cellW));
                    const cy = Math.min(rows - 1, Math.floor(y / cellH));
                    const idx = cy * cols + cx;
                    heatScore[idx] += 1;
                }
            }
        }

        // Require at least 4 hot pixels per 5x5 cell to eliminate sensor noise
        for (let idx = 0; idx < hotGrid.length; idx++) {
            if (heatScore[idx] >= 4) {
                hotGrid[idx] = 1;
            }
        }

        const visited = new Uint8Array(cols * rows);
        const clusters = [];

        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                const start = r * cols + c;
                if (!hotGrid[start] || visited[start]) continue;

                const queue = [[c, r]];
                visited[start] = 1;
                let minC = c, maxC = c, minR = r, maxR = r, weight = 0, cells = 0;

                while (queue.length > 0) {
                    const [cc, cr] = queue.shift();
                    const idx = cr * cols + cc;
                    weight += heatScore[idx];
                    cells++;
                    if (cc < minC) minC = cc;
                    if (cc > maxC) maxC = cc;
                    if (cr < minR) minR = cr;
                    if (cr > maxR) maxR = cr;

                    for (let dr = -1; dr <= 1; dr++) {
                        for (let dc = -1; dc <= 1; dc++) {
                            if (dr === 0 && dc === 0) continue;
                            const nc = cc + dc;
                            const nr = cr + dr;
                            if (nc < 0 || nc >= cols || nr < 0 || nr >= rows) continue;
                            const nIdx = nr * cols + nc;
                            if (hotGrid[nIdx] && !visited[nIdx]) {
                                visited[nIdx] = 1;
                                queue.push([nc, nr]);
                            }
                        }
                    }
                }

                // Ignore huge full-sky glare (> 45% of frame) and tiny single-cell noise if low weight
                if (cells >= 1 && cells <= cols * rows * 0.45 && weight >= 7) {
                    clusters.push({
                        xRatio: minC / cols,
                        yRatio: minR / rows,
                        wRatio: (maxC - minC + 1) / cols,
                        hRatio: (maxR - minR + 1) / rows,
                        intensity: Math.min(99, Math.round((weight / (cells * 25)) * 100)),
                        weight,
                    });
                }
            }
        }

        clusters.sort((a, b) => b.weight - a.weight);
        return {
            boxes: clusters.slice(0, 8),
            areaPct: Number(((hotPixels / Math.max(1, totalScanned)) * 100).toFixed(1)),
        };
    }

    class DroneAiRunner {
        constructor(videoEl, canvasEl, onUpdate) {
            this.videoEl = videoEl;
            this.canvasEl = canvasEl;
            this.onUpdate = onUpdate || (() => {});
            this.running = false;
            this.busy = false;
            this.timer = null;
            this.offscreen = document.createElement('canvas');
            this.lastAlertAt = 0;
            this.sessionStartedAt = null;
            this.samples = 0;
            this.peopleSum = 0;
            this.peoplePeak = 0;
            this.vehiclesPeak = 0;
            this.hotspotsPeak = 0;
            this.crowdAlertsCount = 0;
            this.wasCrowdAlert = false;
            this.config = {
                mode: 'object',      // 'object' | 'thermal'
                filter: 'all',       // 'all' | 'person' | 'vehicle'
                minScore: 0.42,
                crowdThreshold: 15,
                soundEnabled: true,
                thermalSensitivity: 'medium',
            };
            this.lastStats = {
                ready: false,
                loading: false,
                mode: 'object',
                people: 0,
                peoplePeak: 0,
                peopleAvg: 0,
                vehicles: 0,
                vehiclesPeak: 0,
                others: 0,
                hotspots: 0,
                hotspotsPeak: 0,
                hotspotAreaPct: 0,
                crowdAlert: false,
                crowdAlertsCount: 0,
                durationSeconds: 0,
                inferenceMs: 0,
                summaryText: '',
            };
        }

        resetSession() {
            this.sessionStartedAt = Date.now();
            this.samples = 0;
            this.peopleSum = 0;
            this.peoplePeak = 0;
            this.vehiclesPeak = 0;
            this.hotspotsPeak = 0;
            this.crowdAlertsCount = 0;
            this.wasCrowdAlert = false;
        }

        setConfig(partial) {
            this.config = { ...this.config, ...partial };
        }

        async start() {
            if (this.running) return;
            this.running = true;
            if (!this.sessionStartedAt) {
                this.resetSession();
            }

            if (this.config.mode === 'object') {
                this.emit({ loading: true, ready: false });
                try {
                    await ModelLoader.ensureLoaded();
                } catch (err) {
                    this.running = false;
                    this.emit({ loading: false, ready: false, error: 'Gagal memuat model AI deteksi objek.' });
                    return;
                }
            }

            this.emit({ loading: false, ready: true, error: '' });
            this.scheduleNext(80);
        }

        stop() {
            this.running = false;
            clearTimeout(this.timer);
            this.timer = null;
            this.clearCanvas();
            this.emit({
                loading: false,
                ready: false,
                people: 0,
                vehicles: 0,
                others: 0,
                hotspots: 0,
                hotspotAreaPct: 0,
                crowdAlert: false,
                inferenceMs: 0,
                summaryText: '',
            });
        }

        clearCanvas() {
            if (!this.canvasEl) return;
            const ctx = this.canvasEl.getContext('2d');
            if (ctx) {
                ctx.clearRect(0, 0, this.canvasEl.width, this.canvasEl.height);
            }
        }

        emit(patch) {
            this.lastStats = { ...this.lastStats, ...patch, mode: this.config.mode };
            this.onUpdate(this.lastStats);
        }

        scheduleNext(ms) {
            if (!this.running) return;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.tick(), ms);
        }

        async tick() {
            if (!this.running) return;
            if (this.busy || document.hidden || !this.videoEl || !this.canvasEl || this.videoEl.readyState < 2 || this.videoEl.videoWidth === 0) {
                this.scheduleNext(350);
                return;
            }

            this.busy = true;
            const t0 = performance.now();

            try {
                const rect = this.videoEl.getBoundingClientRect();
                const cw = Math.max(1, Math.round(rect.width));
                const ch = Math.max(1, Math.round(rect.height));
                if (this.canvasEl.width !== cw || this.canvasEl.height !== ch) {
                    this.canvasEl.width = cw;
                    this.canvasEl.height = ch;
                }

                const ctx = this.canvasEl.getContext('2d');
                ctx.clearRect(0, 0, cw, ch);

                const { vw, vh, scale, offsetX, offsetY } = computeCoverTransform(this.videoEl, cw, ch);

                if (this.config.mode === 'thermal') {
                    const result = detectThermalHotspots(this.videoEl, this.offscreen, this.config.thermalSensitivity);
                    result.boxes.forEach((b, idx) => {
                        const x = b.xRatio * vw * scale + offsetX;
                        const y = b.yRatio * vh * scale + offsetY;
                        const w = b.wRatio * vw * scale;
                        const h = b.hRatio * vh * scale;
                        drawCornerBox(ctx, x, y, w, h, '#F97316', `HOTSPOT #${idx + 1} · ${b.intensity}%`);
                    });

                    const ms = Math.round(performance.now() - t0);
                    if (result.boxes.length > this.hotspotsPeak) {
                        this.hotspotsPeak = result.boxes.length;
                    }
                    const durationSeconds = this.sessionStartedAt ? Math.max(1, Math.floor((Date.now() - this.sessionStartedAt) / 1000)) : 0;
                    const summaryText = `THERMAL: ${result.boxes.length} HOTSPOT · AREA ${result.areaPct}%`;
                    this.emit({
                        people: 0,
                        peoplePeak: this.peoplePeak,
                        peopleAvg: this.samples > 0 ? Number((this.peopleSum / this.samples).toFixed(1)) : 0,
                        vehicles: 0,
                        vehiclesPeak: this.vehiclesPeak,
                        others: 0,
                        hotspots: result.boxes.length,
                        hotspotsPeak: this.hotspotsPeak,
                        hotspotAreaPct: result.areaPct,
                        crowdAlert: false,
                        crowdAlertsCount: this.crowdAlertsCount,
                        durationSeconds,
                        inferenceMs: ms,
                        summaryText,
                    });
                } else {
                    const model = await ModelLoader.ensureLoaded();
                    if (!this.running) return;

                    const predictions = await model.detect(this.videoEl, 30, this.config.minScore);
                    let people = 0;
                    let vehicles = 0;
                    let others = 0;

                    predictions.forEach((pred) => {
                        const cls = pred.class;
                        const isPerson = cls === 'person';
                        const isVehicle = VEHICLE_CLASSES.has(cls);

                        if (this.config.filter === 'person' && !isPerson) return;
                        if (this.config.filter === 'vehicle' && !isVehicle) return;

                        if (isPerson) people++;
                        else if (isVehicle) vehicles++;
                        else others++;

                        const [bx, by, bw, bh] = pred.bbox;
                        const x = bx * scale + offsetX;
                        const y = by * scale + offsetY;
                        const w = bw * scale;
                        const h = bh * scale;

                        let color = '#A78BFA';
                        if (isPerson) color = '#10B981';
                        else if (isVehicle) color = '#38BDF8';
                        else if (BAG_CLASSES.has(cls)) color = '#F59E0B';

                        const labelName = LABEL_MAP[cls] || cls.toUpperCase();
                        const pct = Math.round(pred.score * 100);
                        drawCornerBox(ctx, x, y, w, h, color, `${labelName} ${pct}%`);
                    });

                    this.samples += 1;
                    this.peopleSum += people;
                    if (people > this.peoplePeak) this.peoplePeak = people;
                    if (vehicles > this.vehiclesPeak) this.vehiclesPeak = vehicles;

                    const crowdAlert = people >= Number(this.config.crowdThreshold || 15);
                    if (crowdAlert && !this.wasCrowdAlert) {
                        this.crowdAlertsCount += 1;
                    }
                    this.wasCrowdAlert = crowdAlert;

                    if (crowdAlert && this.config.soundEnabled && Date.now() - this.lastAlertAt > 10000) {
                        this.lastAlertAt = Date.now();
                        playTacticalAlertBeep();
                    }

                    const ms = Math.round(performance.now() - t0);
                    const durationSeconds = this.sessionStartedAt ? Math.max(1, Math.floor((Date.now() - this.sessionStartedAt) / 1000)) : 0;
                    const peopleAvg = Number((this.peopleSum / Math.max(1, this.samples)).toFixed(1));
                    const summaryText = `AI: ${people} ORANG · ${vehicles} KENDARAAN${others > 0 ? ' · ' + others + ' OBJEK' : ''}`;
                    this.emit({
                        people,
                        peoplePeak: this.peoplePeak,
                        peopleAvg,
                        vehicles,
                        vehiclesPeak: this.vehiclesPeak,
                        others,
                        hotspots: 0,
                        hotspotsPeak: this.hotspotsPeak,
                        hotspotAreaPct: 0,
                        crowdAlert,
                        crowdAlertsCount: this.crowdAlertsCount,
                        durationSeconds,
                        inferenceMs: ms,
                        summaryText,
                    });
                }
            } catch (_) {
                // Ignore transient frame decode issues
            } finally {
                this.busy = false;
                const nextDelay = this.config.mode === 'thermal' ? 120 : 180;
                this.scheduleNext(nextDelay);
            }
        }
    }

    window.DroneAiVision = {
        DroneAiRunner,
        ensureModel: () => ModelLoader.ensureLoaded(),
    };
})(window);
