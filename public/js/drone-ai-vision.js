/**
 * MonitorBos Aerial AI Vision Engine (Tahap 2 — 100% Client-Side, 0% Server Load)
 * Supports:
 *  - Real-time Multi-Category Object & Crowd Counter (TensorFlow.js + COCO-SSD)
 *    Tracks: Total Objek, Orang, Mobil, Motor, Bus/Truk, Lainnya + Peaks & Averages
 *  - Visual Target Lock & Multi-Frame Tracking (Click-to-Lock or Auto-Lock Primary Target)
 *    IoU + Centroid proximity tracker with smooth reticle, motion trail, re-acquire window,
 *    and Digital Auto-Zoom PiP window following the locked target
 *  - Thermal / IR / MSX Hotspot Detector & Thermal Target Lock (DJI Mavic 2 Enterprise Dual)
 *  - Pixel-accurate object-cover bounding box alignment + Watermark Snapshot & Clip Burn-In
 */
(function (window) {
    'use strict';

    const VEHICLE_CLASSES = new Set(['car', 'motorcycle', 'bus', 'truck', 'bicycle', 'boat', 'airplane', 'train']);
    const HEAVY_VEHICLE_CLASSES = new Set(['bus', 'truck']);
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
        train: 'KERETA',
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

    function playTacticalTone(freqs, volume) {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            const vol = volume || 0.07;

            freqs.forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, now + idx * 0.11);
                gain.gain.setValueAtTime(0.001, now + idx * 0.11);
                gain.gain.exponentialRampToValueAtTime(vol, now + idx * 0.11 + 0.015);
                gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.11 + 0.10);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + idx * 0.11);
                osc.stop(now + idx * 0.11 + 0.11);
            });
            setTimeout(() => ctx.close().catch(() => {}), 500);
        } catch (_) {}
    }

    function playTacticalAlertBeep() {
        playTacticalTone([780, 1020], 0.08);
    }

    function playTargetLockBeep() {
        playTacticalTone([1180, 1560], 0.06);
    }

    function computeCoverTransform(videoEl, canvasW, canvasH) {
        const vw = videoEl.videoWidth || 1280;
        const vh = videoEl.videoHeight || 720;
        const scale = Math.max(canvasW / vw, canvasH / vh);
        const offsetX = (canvasW - vw * scale) / 2;
        const offsetY = (canvasH - vh * scale) / 2;
        return { vw, vh, scale, offsetX, offsetY };
    }

    function computeIoU(a, b) {
        const x1 = Math.max(a.x, b.x);
        const y1 = Math.max(a.y, b.y);
        const x2 = Math.min(a.x + a.w, b.x + b.w);
        const y2 = Math.min(a.y + a.h, b.y + b.h);
        const inter = Math.max(0, x2 - x1) * Math.max(0, y2 - y1);
        if (inter <= 0) return 0;
        const union = a.w * a.h + b.w * b.h - inter;
        return union > 0 ? inter / union : 0;
    }

    function formatLockDuration(sec) {
        const m = String(Math.floor(sec / 60)).padStart(2, '0');
        const s = String(sec % 60).padStart(2, '0');
        return `${m}:${s}`;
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
        ctx.lineWidth = 2.2;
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

    function drawTargetLockReticle(ctx, target, cw, ch) {
        if (!target) return;
        const { x, y, w, h, status, label, score, id, trail } = target;
        const isSearching = status === 'SEARCHING';
        const color = isSearching ? '#F59E0B' : '#F43F5E';
        const cx = x + w / 2;
        const cy = y + h / 2;
        const pad = 6;
        const rx = Math.max(2, x - pad);
        const ry = Math.max(2, y - pad);
        const rw = Math.min(cw - rx - 2, w + pad * 2);
        const rh = Math.min(ch - ry - 2, h + pad * 2);
        const corner = Math.max(12, Math.min(24, Math.min(rw, rh) * 0.32));

        ctx.save();

        // 1. Motion trail polyline
        if (Array.isArray(trail) && trail.length >= 2) {
            ctx.beginPath();
            for (let i = 0; i < trail.length; i++) {
                const [tx, ty] = trail[i];
                if (i === 0) ctx.moveTo(tx, ty);
                else ctx.lineTo(tx, ty);
            }
            ctx.strokeStyle = isSearching ? 'rgba(245, 158, 11, 0.55)' : 'rgba(244, 63, 94, 0.78)';
            ctx.lineWidth = 2;
            ctx.setLineDash([4, 3]);
            ctx.stroke();
            ctx.setLineDash([]);

            // Trail dots
            for (let i = 0; i < trail.length; i += 3) {
                const alpha = 0.25 + (i / trail.length) * 0.65;
                ctx.fillStyle = isSearching ? `rgba(245, 158, 11, ${alpha})` : `rgba(251, 113, 133, ${alpha})`;
                ctx.beginPath();
                ctx.arc(trail[i][0], trail[i][1], 2.2, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        // 2. Subtle tactical outer fill & dashed border when searching
        ctx.fillStyle = isSearching ? 'rgba(245, 158, 11, 0.10)' : 'rgba(244, 63, 94, 0.14)';
        ctx.fillRect(rx, ry, rw, rh);

        ctx.strokeStyle = color + '88';
        ctx.lineWidth = 1.2;
        if (isSearching) ctx.setLineDash([6, 4]);
        ctx.strokeRect(rx, ry, rw, rh);
        ctx.setLineDash([]);

        // 3. Heavy double-thickness corner lock brackets
        ctx.strokeStyle = color;
        ctx.lineWidth = 3.2;
        ctx.beginPath();
        ctx.moveTo(rx, ry + corner); ctx.lineTo(rx, ry); ctx.lineTo(rx + corner, ry);
        ctx.moveTo(rx + rw - corner, ry); ctx.lineTo(rx + rw, ry); ctx.lineTo(rx + rw, ry + corner);
        ctx.moveTo(rx + rw, ry + rh - corner); ctx.lineTo(rx + rw, ry + rh); ctx.lineTo(rx + rw - corner, ry + rh);
        ctx.moveTo(rx + corner, ry + rh); ctx.lineTo(rx, ry + rh); ctx.lineTo(rx, ry + rh - corner);
        ctx.stroke();

        // 4. Center tactical crosshair
        const gap = 7;
        const arm = 16;
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        ctx.moveTo(cx - arm, cy); ctx.lineTo(cx - gap, cy);
        ctx.moveTo(cx + gap, cy); ctx.lineTo(cx + arm, cy);
        ctx.moveTo(cx, cy - arm); ctx.lineTo(cx, cy - gap);
        ctx.moveTo(cx, cy + gap); ctx.lineTo(cx, cy + arm);
        ctx.stroke();

        ctx.beginPath();
        ctx.arc(cx, cy, 4, 0, Math.PI * 2);
        ctx.stroke();

        // 5. Top lock telemetry header pill
        const durSec = Math.max(0, Math.floor((Date.now() - target.lockedAt) / 1000));
        const pct = Math.round((score || 0) * 100);
        const headerText = isSearching
            ? `REACQUIRING ${id} · ${label}`
            : `LOCK ${id} · ${label} ${pct}% · ${formatLockDuration(durSec)}`;

        ctx.font = 'bold 11px monospace';
        const textW = ctx.measureText(headerText).width;
        const tagH = 20;
        const tagY = ry > tagH + 6 ? ry - tagH - 4 : ry + 4;
        const tagX = Math.min(Math.max(4, rx), Math.max(4, cw - textW - 18));

        ctx.fillStyle = isSearching ? 'rgba(120, 53, 15, 0.94)' : 'rgba(136, 19, 55, 0.94)';
        ctx.fillRect(tagX, tagY, textW + 14, tagH);
        ctx.strokeStyle = color;
        ctx.lineWidth = 1.2;
        ctx.strokeRect(tagX, tagY, textW + 14, tagH);
        ctx.fillStyle = '#FFFFFF';
        ctx.fillText(headerText, tagX + 7, tagY + 14);

        // 6. Bottom coordinate strip
        const coordText = `POS ${Math.round(cx)},${Math.round(cy)} · ${Math.round(w)}x${Math.round(h)}`;
        ctx.font = '10px monospace';
        const cwText = ctx.measureText(coordText).width;
        const botY = Math.min(ch - 18, ry + rh + 3);
        ctx.fillStyle = 'rgba(5, 8, 15, 0.85)';
        ctx.fillRect(tagX, botY, cwText + 10, 15);
        ctx.fillStyle = isSearching ? '#FCD34D' : '#FDA4AF';
        ctx.fillText(coordText, tagX + 5, botY + 11);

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
            this.zoomCanvasEl = null;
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
            this.totalObjectsPeak = 0;
            this.hotspotsPeak = 0;
            this.crowdAlertsCount = 0;
            this.wasCrowdAlert = false;
            this.lastDetections = [];
            this.lockedTarget = null;
            this.targetSeq = 0;
            this.config = {
                mode: 'object',      // 'object' | 'thermal'
                filter: 'all',       // 'all' | 'person' | 'vehicle'
                minScore: 0.40,
                crowdThreshold: 15,
                soundEnabled: true,
                thermalSensitivity: 'medium',
            };
            this.lastStats = {
                ready: false,
                loading: false,
                mode: 'object',
                totalObjects: 0,
                totalObjectsPeak: 0,
                people: 0,
                peoplePeak: 0,
                peopleAvg: 0,
                vehicles: 0,
                vehiclesPeak: 0,
                cars: 0,
                motorcycles: 0,
                heavyVehicles: 0,
                others: 0,
                hotspots: 0,
                hotspotsPeak: 0,
                hotspotAreaPct: 0,
                crowdAlert: false,
                crowdAlertsCount: 0,
                lockedTarget: null,
                durationSeconds: 0,
                inferenceMs: 0,
                summaryText: '',
            };
        }

        setZoomCanvas(zoomCanvasEl) {
            this.zoomCanvasEl = zoomCanvasEl || null;
        }

        resetSession() {
            this.sessionStartedAt = Date.now();
            this.samples = 0;
            this.peopleSum = 0;
            this.peoplePeak = 0;
            this.vehiclesPeak = 0;
            this.totalObjectsPeak = 0;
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
            this.lastDetections = [];
            this.lockedTarget = null;
            this.clearCanvas();
            this.clearZoomCanvas();
            this.emit({
                loading: false,
                ready: false,
                totalObjects: 0,
                people: 0,
                vehicles: 0,
                cars: 0,
                motorcycles: 0,
                heavyVehicles: 0,
                others: 0,
                hotspots: 0,
                hotspotAreaPct: 0,
                crowdAlert: false,
                lockedTarget: null,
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

        clearZoomCanvas() {
            if (!this.zoomCanvasEl) return;
            const ctx = this.zoomCanvasEl.getContext('2d');
            if (ctx) {
                ctx.clearRect(0, 0, this.zoomCanvasEl.width, this.zoomCanvasEl.height);
            }
        }

        serializeLockedTarget() {
            if (!this.lockedTarget) return null;
            const t = this.lockedTarget;
            return {
                id: t.id,
                cls: t.cls,
                label: t.label,
                score: Math.round((t.score || 0) * 100),
                status: t.status,
                durationSec: Math.max(0, Math.floor((Date.now() - t.lockedAt) / 1000)),
                cx: Math.round(t.x + t.w / 2),
                cy: Math.round(t.y + t.h / 2),
            };
        }

        lockDetection(det) {
            if (!det) return null;
            this.targetSeq += 1;
            const id = 'TGT-' + String(this.targetSeq).padStart(2, '0');
            const cx = det.x + det.w / 2;
            const cy = det.y + det.h / 2;
            this.lockedTarget = {
                id,
                cls: det.cls,
                label: det.label,
                score: det.score,
                x: det.x,
                y: det.y,
                w: det.w,
                h: det.h,
                vx: det.vx,
                vy: det.vy,
                vw: det.vw,
                vh: det.vh,
                lockedAt: Date.now(),
                lastSeenAt: Date.now(),
                missedFrames: 0,
                status: 'LOCKED',
                trail: [[cx, cy]],
            };
            if (this.config.soundEnabled) {
                playTargetLockBeep();
            }
            this.redrawCurrentFrame();
            this.emit({ lockedTarget: this.serializeLockedTarget() });
            return this.serializeLockedTarget();
        }

        lockAtClientPoint(clientX, clientY) {
            if (!this.canvasEl || !this.lastDetections.length) {
                return { ok: false, reason: 'Belum ada objek terdeteksi di layar.' };
            }
            const rect = this.canvasEl.getBoundingClientRect();
            const px = ((clientX - rect.left) / Math.max(1, rect.width)) * this.canvasEl.width;
            const py = ((clientY - rect.top) / Math.max(1, rect.height)) * this.canvasEl.height;

            // 1. Prefer smallest bounding box directly containing the click point
            const hits = this.lastDetections.filter((d) => px >= d.x - 8 && px <= d.x + d.w + 8 && py >= d.y - 8 && py <= d.y + d.h + 8);
            let chosen = null;
            if (hits.length > 0) {
                hits.sort((a, b) => (a.w * a.h) - (b.w * b.h));
                chosen = hits[0];
            } else {
                // 2. Fallback: nearest box center within 60px radius
                let bestDist = 60;
                this.lastDetections.forEach((d) => {
                    const dist = Math.hypot((d.x + d.w / 2) - px, (d.y + d.h / 2) - py);
                    if (dist < bestDist) {
                        bestDist = dist;
                        chosen = d;
                    }
                });
            }

            if (!chosen) {
                return { ok: false, reason: 'Klik tepat pada kotak objek yang ingin dikunci.' };
            }

            return { ok: true, target: this.lockDetection(chosen) };
        }

        lockPrimaryTarget() {
            if (!this.lastDetections.length) {
                return { ok: false, reason: 'Belum ada objek terdeteksi untuk dikunci.' };
            }
            // Pick highest-priority visible object (score * sqrt(area))
            const ranked = [...this.lastDetections].sort((a, b) => {
                const scoreA = (a.score || 0.5) * Math.sqrt(Math.max(1, a.w * a.h));
                const scoreB = (b.score || 0.5) * Math.sqrt(Math.max(1, b.w * b.h));
                return scoreB - scoreA;
            });
            return { ok: true, target: this.lockDetection(ranked[0]) };
        }

        unlockTarget() {
            this.lockedTarget = null;
            this.clearZoomCanvas();
            this.redrawCurrentFrame();
            this.emit({ lockedTarget: null });
        }

        updateLockedTarget(detections, cw, ch) {
            if (!this.lockedTarget) return;
            const cur = this.lockedTarget;
            const curCx = cur.x + cur.w / 2;
            const curCy = cur.y + cur.h / 2;
            const diag = Math.hypot(cw, ch) || 1;

            let bestMatch = null;
            let bestRank = 0;

            detections.forEach((d) => {
                const iou = computeIoU(cur, d);
                const dCx = d.x + d.w / 2;
                const dCy = d.y + d.h / 2;
                const normDist = Math.hypot(dCx - curCx, dCy - curCy) / diag;
                const sameClass = d.cls === cur.cls;
                const sameGroup = (VEHICLE_CLASSES.has(d.cls) && VEHICLE_CLASSES.has(cur.cls));

                // Reject objects that teleported far away with zero overlap
                const maxJump = cur.missedFrames > 0 ? 0.24 : 0.16;
                if (iou < 0.04 && normDist > maxJump) return;

                let rank = iou * 2.2 + Math.max(0, 1 - normDist / maxJump) * 1.1;
                if (sameClass) rank += 0.65;
                else if (sameGroup) rank += 0.25;
                else rank -= 0.45;

                if (rank > bestRank) {
                    bestRank = rank;
                    bestMatch = d;
                }
            });

            if (bestMatch && bestRank > 0.35) {
                const smooth = 0.68;
                cur.x = cur.x * (1 - smooth) + bestMatch.x * smooth;
                cur.y = cur.y * (1 - smooth) + bestMatch.y * smooth;
                cur.w = cur.w * (1 - smooth) + bestMatch.w * smooth;
                cur.h = cur.h * (1 - smooth) + bestMatch.h * smooth;
                cur.vx = bestMatch.vx;
                cur.vy = bestMatch.vy;
                cur.vw = bestMatch.vw;
                cur.vh = bestMatch.vh;
                cur.score = bestMatch.score;
                cur.cls = bestMatch.cls;
                cur.label = bestMatch.label;
                cur.lastSeenAt = Date.now();
                cur.missedFrames = 0;
                cur.status = 'LOCKED';

                const newCx = cur.x + cur.w / 2;
                const newCy = cur.y + cur.h / 2;
                const lastPt = cur.trail[cur.trail.length - 1];
                if (!lastPt || Math.hypot(newCx - lastPt[0], newCy - lastPt[1]) >= 4) {
                    cur.trail.push([newCx, newCy]);
                    if (cur.trail.length > 32) {
                        cur.trail.shift();
                    }
                }
            } else {
                cur.missedFrames += 1;
                cur.status = 'SEARCHING';
                if (cur.missedFrames > 14) {
                    this.lockedTarget = null;
                    this.clearZoomCanvas();
                }
            }
        }

        drawZoomPip() {
            if (!this.zoomCanvasEl || !this.videoEl || this.videoEl.readyState < 2) return;
            if (!this.lockedTarget) {
                this.clearZoomCanvas();
                return;
            }
            const zc = this.zoomCanvasEl;
            const zw = zc.width || 240;
            const zh = zc.height || 150;
            const zctx = zc.getContext('2d');
            if (!zctx) return;

            const t = this.lockedTarget;
            const videoW = this.videoEl.videoWidth || 1280;
            const videoH = this.videoEl.videoHeight || 720;

            // Compute padded crop rectangle around the target in video pixel coordinates
            const padScale = 1.85;
            let cropW = Math.max(96, t.vw * padScale);
            let cropH = cropW * (zh / zw);
            if (cropH < t.vh * padScale) {
                cropH = Math.max(60, t.vh * padScale);
                cropW = cropH * (zw / zh);
            }
            cropW = Math.min(videoW, cropW);
            cropH = Math.min(videoH, cropH);

            const vcx = t.vx + t.vw / 2;
            const vcy = t.vy + t.vh / 2;
            const sx = Math.max(0, Math.min(videoW - cropW, vcx - cropW / 2));
            const sy = Math.max(0, Math.min(videoH - cropH, vcy - cropH / 2));

            zctx.clearRect(0, 0, zw, zh);
            zctx.drawImage(this.videoEl, sx, sy, cropW, cropH, 0, 0, zw, zh);

            // Draw zoomed crosshair overlay
            const color = t.status === 'SEARCHING' ? '#F59E0B' : '#F43F5E';
            zctx.save();
            zctx.strokeStyle = color;
            zctx.lineWidth = 1.4;
            zctx.beginPath();
            zctx.moveTo(zw / 2 - 14, zh / 2); zctx.lineTo(zw / 2 - 5, zh / 2);
            zctx.moveTo(zw / 2 + 5, zh / 2); zctx.lineTo(zw / 2 + 14, zh / 2);
            zctx.moveTo(zw / 2, zh / 2 - 14); zctx.lineTo(zw / 2, zh / 2 - 5);
            zctx.moveTo(zw / 2, zh / 2 + 5); zctx.lineTo(zw / 2, zh / 2 + 14);
            zctx.stroke();

            // Corner ticks
            zctx.strokeStyle = color;
            zctx.lineWidth = 2;
            const c = 10;
            zctx.beginPath();
            zctx.moveTo(6, 6 + c); zctx.lineTo(6, 6); zctx.lineTo(6 + c, 6);
            zctx.moveTo(zw - 6 - c, 6); zctx.lineTo(zw - 6, 6); zctx.lineTo(zw - 6, 6 + c);
            zctx.moveTo(zw - 6, zh - 6 - c); zctx.lineTo(zw - 6, zh - 6); zctx.lineTo(zw - 6 - c, zh - 6);
            zctx.moveTo(6 + c, zh - 6); zctx.lineTo(6, zh - 6); zctx.lineTo(6, zh - 6 - c);
            zctx.stroke();
            zctx.restore();
        }

        redrawCurrentFrame() {
            if (!this.canvasEl) return;
            const cw = this.canvasEl.width;
            const ch = this.canvasEl.height;
            const ctx = this.canvasEl.getContext('2d');
            if (!ctx) return;

            ctx.clearRect(0, 0, cw, ch);
            this.lastDetections.forEach((d) => {
                // Skip drawing duplicate normal box directly under an active locked target
                if (this.lockedTarget && this.lockedTarget.status === 'LOCKED' && computeIoU(this.lockedTarget, d) > 0.55) {
                    return;
                }
                drawCornerBox(ctx, d.x, d.y, d.w, d.h, d.color, `${d.label} ${Math.round(d.score * 100)}%`);
            });
            if (this.lockedTarget) {
                drawTargetLockReticle(ctx, this.lockedTarget, cw, ch);
                this.drawZoomPip();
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

                const { vw, vh, scale, offsetX, offsetY } = computeCoverTransform(this.videoEl, cw, ch);

                if (this.config.mode === 'thermal') {
                    const result = detectThermalHotspots(this.videoEl, this.offscreen, this.config.thermalSensitivity);
                    this.lastDetections = result.boxes.map((b, idx) => ({
                        cls: 'hotspot',
                        label: `HOTSPOT #${idx + 1}`,
                        score: b.intensity / 100,
                        color: '#F97316',
                        x: b.xRatio * vw * scale + offsetX,
                        y: b.yRatio * vh * scale + offsetY,
                        w: b.wRatio * vw * scale,
                        h: b.hRatio * vh * scale,
                        vx: b.xRatio * vw,
                        vy: b.yRatio * vh,
                        vw: b.wRatio * vw,
                        vh: b.hRatio * vh,
                    }));

                    this.updateLockedTarget(this.lastDetections, cw, ch);
                    this.redrawCurrentFrame();

                    const ms = Math.round(performance.now() - t0);
                    if (result.boxes.length > this.hotspotsPeak) {
                        this.hotspotsPeak = result.boxes.length;
                    }
                    const durationSeconds = this.sessionStartedAt ? Math.max(1, Math.floor((Date.now() - this.sessionStartedAt) / 1000)) : 0;
                    const locked = this.serializeLockedTarget();
                    const summaryText = `THERMAL: ${result.boxes.length} HOTSPOT · AREA ${result.areaPct}%${locked ? ' · LOCK ' + locked.id : ''}`;
                    this.emit({
                        totalObjects: result.boxes.length,
                        totalObjectsPeak: Math.max(this.totalObjectsPeak, result.boxes.length),
                        people: 0,
                        peoplePeak: this.peoplePeak,
                        peopleAvg: this.samples > 0 ? Number((this.peopleSum / this.samples).toFixed(1)) : 0,
                        vehicles: 0,
                        vehiclesPeak: this.vehiclesPeak,
                        cars: 0,
                        motorcycles: 0,
                        heavyVehicles: 0,
                        others: 0,
                        hotspots: result.boxes.length,
                        hotspotsPeak: this.hotspotsPeak,
                        hotspotAreaPct: result.areaPct,
                        crowdAlert: false,
                        crowdAlertsCount: this.crowdAlertsCount,
                        lockedTarget: locked,
                        durationSeconds,
                        inferenceMs: ms,
                        summaryText,
                    });
                } else {
                    const model = await ModelLoader.ensureLoaded();
                    if (!this.running) return;

                    const predictions = await model.detect(this.videoEl, 35, Number(this.config.minScore || 0.40));
                    let people = 0;
                    let vehicles = 0;
                    let cars = 0;
                    let motorcycles = 0;
                    let heavyVehicles = 0;
                    let others = 0;
                    const dets = [];

                    predictions.forEach((pred) => {
                        const cls = pred.class;
                        const isPerson = cls === 'person';
                        const isVehicle = VEHICLE_CLASSES.has(cls);

                        if (this.config.filter === 'person' && !isPerson) return;
                        if (this.config.filter === 'vehicle' && !isVehicle) return;

                        if (isPerson) {
                            people++;
                        } else if (isVehicle) {
                            vehicles++;
                            if (cls === 'car') cars++;
                            else if (cls === 'motorcycle') motorcycles++;
                            else if (HEAVY_VEHICLE_CLASSES.has(cls)) heavyVehicles++;
                        } else {
                            others++;
                        }

                        const [bx, by, bw, bh] = pred.bbox;
                        const x = bx * scale + offsetX;
                        const y = by * scale + offsetY;
                        const w = bw * scale;
                        const h = bh * scale;

                        let color = '#A78BFA';
                        if (isPerson) color = '#10B981';
                        else if (isVehicle) color = '#38BDF8';
                        else if (BAG_CLASSES.has(cls)) color = '#F59E0B';

                        dets.push({
                            cls,
                            label: LABEL_MAP[cls] || cls.toUpperCase(),
                            score: pred.score,
                            color,
                            x,
                            y,
                            w,
                            h,
                            vx: bx,
                            vy: by,
                            vw: bw,
                            vh: bh,
                        });
                    });

                    this.lastDetections = dets;
                    this.updateLockedTarget(dets, cw, ch);
                    this.redrawCurrentFrame();

                    const totalObjects = people + vehicles + others;
                    this.samples += 1;
                    this.peopleSum += people;
                    if (people > this.peoplePeak) this.peoplePeak = people;
                    if (vehicles > this.vehiclesPeak) this.vehiclesPeak = vehicles;
                    if (totalObjects > this.totalObjectsPeak) this.totalObjectsPeak = totalObjects;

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
                    const locked = this.serializeLockedTarget();
                    const summaryText = `AI TOTAL ${totalObjects}: ${people} ORANG · ${vehicles} KENDARAAN${others > 0 ? ' · ' + others + ' LAIN' : ''}${locked ? ' · LOCK ' + locked.id + ' (' + locked.label + ')' : ''}`;
                    this.emit({
                        totalObjects,
                        totalObjectsPeak: this.totalObjectsPeak,
                        people,
                        peoplePeak: this.peoplePeak,
                        peopleAvg,
                        vehicles,
                        vehiclesPeak: this.vehiclesPeak,
                        cars,
                        motorcycles,
                        heavyVehicles,
                        others,
                        hotspots: 0,
                        hotspotsPeak: this.hotspotsPeak,
                        hotspotAreaPct: 0,
                        crowdAlert,
                        crowdAlertsCount: this.crowdAlertsCount,
                        lockedTarget: locked,
                        durationSeconds,
                        inferenceMs: ms,
                        summaryText,
                    });
                }
            } catch (_) {
                // Ignore transient frame decode issues
            } finally {
                this.busy = false;
                const nextDelay = this.config.mode === 'thermal' ? 110 : 160;
                this.scheduleNext(nextDelay);
            }
        }
    }

    window.DroneAiVision = {
        DroneAiRunner,
        ensureModel: () => ModelLoader.ensureLoaded(),
    };
})(window);
