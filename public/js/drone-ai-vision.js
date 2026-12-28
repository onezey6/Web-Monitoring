/**
 * MonitorBos Aerial AI Vision Engine (Tahap 3 — Dual Engine: YOLOv8 ONNX WebGPU/WASM + MobileNetV2 SAHI)
 * 100% Client-Side (0% Server Load)
 * Supports:
 *  - Engine 1 (Pro / Drone): YOLOv8n ONNX (640x640 native input via onnxruntime-web WebGPU -> SIMD WASM)
 *    + Browser Cache API persistence (instant reload after first 12 MB download)
 *    + Custom Local .ONNX Loader (supports Ultralytics YOLOv8/v11 COCO 80-class & VisDrone 10-class models!)
 *  - Engine 2 (Ringan): TensorFlow.js COCO-SSD Full MobileNetV2 (auto-fallback Lite)
 *  - SAHI (Slicing Aided Hyper Inference) Tiled Zoom Scan (2x2 & 3x2 + Full-Frame Fusion + NMS)
 *  - Single-instant frame snapshot per sweep (eliminates panning ghost boxes)
 *  - Aerial False-Positive Guard (suppresses crouching-human -> "BURUNG" & wide signboard mislabels)
 *  - Visual Target Lock & Multi-Frame Tracking + Digital Auto-Zoom PiP
 *  - Thermal / IR / MSX Hotspot Detector & Thermal Target Lock (DJI Mavic 2 Enterprise Dual)
 */
(function (window) {
    'use strict';

    const ORT_VERSION = '1.20.1';
    const ORT_CDN_BASE = `https://cdn.jsdelivr.net/npm/onnxruntime-web@${ORT_VERSION}/dist/`;
    const ORT_SCRIPT_URL = `${ORT_CDN_BASE}ort.all.min.js`;
    const YOLO_V8N_MODEL_URL = 'https://cdn.jsdelivr.net/gh/Hyuto/yolov8-onnxruntime-web@master/public/model/yolov8n.onnx';
    const YOLO_CACHE_NAME = 'monitorbos-yolo-onnx-v1';

    const COCO_CLASSES = [
        'person', 'bicycle', 'car', 'motorcycle', 'airplane', 'bus', 'train', 'truck', 'boat', 'traffic light',
        'fire hydrant', 'stop sign', 'parking meter', 'bench', 'bird', 'cat', 'dog', 'horse', 'sheep', 'cow',
        'elephant', 'bear', 'zebra', 'giraffe', 'backpack', 'umbrella', 'handbag', 'tie', 'suitcase', 'frisbee',
        'skis', 'snowboard', 'sports ball', 'kite', 'baseball bat', 'baseball glove', 'skateboard', 'surfboard',
        'tennis racket', 'bottle', 'wine glass', 'cup', 'fork', 'knife', 'spoon', 'bowl', 'banana', 'apple',
        'sandwich', 'orange', 'broccoli', 'carrot', 'hot dog', 'pizza', 'donut', 'cake', 'chair', 'couch',
        'potted plant', 'bed', 'dining table', 'toilet', 'tv', 'laptop', 'mouse', 'remote', 'keyboard',
        'cell phone', 'microwave', 'oven', 'toaster', 'sink', 'refrigerator', 'book', 'clock', 'vase',
        'scissors', 'teddy bear', 'hair drier', 'toothbrush',
    ];

    // Standard VisDrone 10 classes mapped into MonitorBos tactical categories
    // Original VisDrone order: pedestrian, people, bicycle, car, van, truck, tricycle, awning-tricycle, bus, motor
    const VISDRONE_CLASSES = [
        'person', 'person', 'bicycle', 'car', 'car', 'truck', 'motorcycle', 'motorcycle', 'bus', 'motorcycle',
    ];

    const VEHICLE_CLASSES = new Set(['car', 'motorcycle', 'bus', 'truck', 'bicycle', 'boat', 'airplane', 'train']);
    const HEAVY_VEHICLE_CLASSES = new Set(['bus', 'truck']);
    const BAG_CLASSES = new Set(['backpack', 'handbag', 'suitcase']);
    // Classes frequently hallucinated from drone top-down angles on grass/helipads
    const AERIAL_NOISE_CLASSES = new Set([
        'bird', 'cat', 'dog', 'sheep', 'cow', 'horse', 'bear', 'elephant', 'zebra', 'giraffe',
        'fire hydrant', 'parking meter', 'potted plant', 'bench', 'chair', 'couch', 'bed', 'dining table',
        'kite', 'frisbee', 'sports ball', 'baseball bat', 'baseball glove', 'skateboard', 'surfboard',
        'tennis racket', 'bottle', 'wine glass', 'cup', 'fork', 'knife', 'spoon', 'bowl', 'book',
        'clock', 'vase', 'scissors', 'teddy bear', 'hair drier', 'toothbrush', 'toilet', 'sink',
    ]);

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

    /**
     * Engine 2: TensorFlow.js COCO-SSD (Full MobileNetV2 with automatic Lite fallback)
     */
    const CocoModelLoader = {
        model: null,
        modelBase: 'mobilenet_v2',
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

                try {
                    this.model = await window.cocoSsd.load({ base: 'mobilenet_v2' });
                    this.modelBase = 'mobilenet_v2';
                } catch (_) {
                    this.model = await window.cocoSsd.load({ base: 'lite_mobilenet_v2' });
                    this.modelBase = 'lite_mobilenet_v2';
                }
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

    /**
     * Engine 1 (Pro / Drone): YOLOv8 ONNX Runtime Web (WebGPU -> SIMD WASM)
     * Supports built-in YOLOv8n (640x640) AND user-supplied custom .onnx (e.g., VisDrone best.onnx)
     */
    const YoloOnnxEngine = {
        session: null,
        promise: null,
        backend: 'wasm',
        inputName: 'images',
        outputName: 'output0',
        inputSize: 640,
        modelLabel: 'YOLOv8n (640px)',
        customModelName: '',
        prepCanvas: null,
        prepBuffer: null,

        async ensureOrtLoaded() {
            if (!window.ort) {
                await loadScript(ORT_SCRIPT_URL);
            }
            if (!window.ort) {
                throw new Error('ONNX Runtime Web gagal dimuat.');
            }
            window.ort.env.wasm.wasmPaths = ORT_CDN_BASE;
            window.ort.env.wasm.simd = true;
            // Avoid SharedArrayBuffer errors on origins without COOP/COEP headers
            window.ort.env.wasm.numThreads = window.crossOriginIsolated
                ? Math.min(4, navigator.hardwareConcurrency || 2)
                : 1;
            if (window.ort.env.logLevel !== undefined) {
                window.ort.env.logLevel = 'error';
            }
        },

        async fetchModelWithCache(url, onProgress) {
            // 1. Check Cache API first for instant reload
            if ('caches' in window) {
                try {
                    const cache = await window.caches.open(YOLO_CACHE_NAME);
                    const cached = await cache.match(url);
                    if (cached) {
                        if (onProgress) onProgress(95, 'Memuat cache YOLOv8...');
                        return new Uint8Array(await cached.arrayBuffer());
                    }
                } catch (_) {}
            }

            // 2. Stream download with live percentage progress
            if (onProgress) onProgress(5, 'Mengunduh YOLOv8n (12 MB)...');
            const res = await fetch(url, { mode: 'cors' });
            if (!res.ok) {
                throw new Error(`Gagal mengunduh model YOLOv8 (HTTP ${res.status}).`);
            }

            const totalBytes = Number(res.headers.get('content-length') || 12830000);
            let bytes;
            if (res.body && res.body.getReader) {
                const reader = res.body.getReader();
                const chunks = [];
                let loaded = 0;
                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    chunks.push(value);
                    loaded += value.byteLength;
                    if (onProgress && totalBytes > 0) {
                        const pct = Math.min(92, Math.max(5, Math.round((loaded / totalBytes) * 90)));
                        onProgress(pct, `Mengunduh YOLOv8n ${pct}%...`);
                    }
                }
                bytes = new Uint8Array(loaded);
                let offset = 0;
                for (const c of chunks) {
                    bytes.set(c, offset);
                    offset += c.byteLength;
                }
            } else {
                bytes = new Uint8Array(await res.arrayBuffer());
            }

            // 3. Persist to Cache API for future instant starts
            if ('caches' in window) {
                try {
                    const cache = await window.caches.open(YOLO_CACHE_NAME);
                    await cache.put(
                        url,
                        new Response(bytes.buffer.slice(0), {
                            headers: { 'Content-Type': 'application/octet-stream' },
                        })
                    );
                } catch (_) {}
            }

            return bytes;
        },

        async createSessionFromBytes(bytes, label, onProgress) {
            await this.ensureOrtLoaded();
            if (onProgress) onProgress(96, `Inisialisasi ${label}...`);

            let sess = null;
            let chosenBackend = 'wasm';

            // Try WebGPU first if available on modern Chrome/Edge GPUs
            if (typeof navigator !== 'undefined' && navigator.gpu) {
                try {
                    const adapter = await navigator.gpu.requestAdapter();
                    if (adapter) {
                        sess = await window.ort.InferenceSession.create(bytes, {
                            executionProviders: ['webgpu'],
                            graphOptimizationLevel: 'all',
                        });
                        chosenBackend = 'webgpu';
                    }
                } catch (_) {
                    sess = null;
                }
            }

            // Fallback to SIMD WASM (universal compatibility across all devices)
            if (!sess) {
                sess = await window.ort.InferenceSession.create(bytes, {
                    executionProviders: ['wasm'],
                    graphOptimizationLevel: 'all',
                });
                chosenBackend = 'wasm';
            }

            if (this.session && typeof this.session.release === 'function') {
                try {
                    await this.session.release();
                } catch (_) {}
            }

            this.session = sess;
            this.backend = chosenBackend;
            this.inputName = (sess.inputNames && sess.inputNames[0]) || 'images';
            this.outputName = (sess.outputNames && sess.outputNames[0]) || 'output0';
            this.inputSize = 640;
            this.modelLabel = label;

            // Allocate reusable 640x640 letterbox canvas + NCHW float32 buffer once (zero GC churn)
            if (!this.prepCanvas) {
                this.prepCanvas = document.createElement('canvas');
            }
            this.prepCanvas.width = this.inputSize;
            this.prepCanvas.height = this.inputSize;
            this.prepBuffer = new Float32Array(3 * this.inputSize * this.inputSize);

            return sess;
        },

        async ensureLoaded(onProgress) {
            if (this.session) return this.session;
            if (this.promise) return this.promise;

            this.promise = (async () => {
                const bytes = await this.fetchModelWithCache(YOLO_V8N_MODEL_URL, onProgress);
                return await this.createSessionFromBytes(bytes, 'YOLOv8n (640px)', onProgress);
            })();

            try {
                return await this.promise;
            } catch (err) {
                this.promise = null;
                throw err;
            }
        },

        /**
         * Load a custom local Ultralytics YOLOv8/v11 .onnx file (e.g., VisDrone best.onnx)
         * directly in the browser without uploading anything to the server.
         */
        async loadCustomFile(file, onProgress) {
            if (!file) throw new Error('File model ONNX tidak valid.');
            const bytes = new Uint8Array(await file.arrayBuffer());
            const shortName = file.name.replace(/\.onnx$/i, '').slice(0, 24);
            this.promise = null;
            this.customModelName = shortName;
            await this.createSessionFromBytes(bytes, `Custom: ${shortName}`, onProgress);
            return {
                modelLabel: this.modelLabel,
                backend: this.backend,
            };
        },

        /**
         * Run YOLOv8 inference on a canvas or video element and return raw detections in source pixels.
         */
        async detectSource(sourceEl, srcW, srcH, scoreFloor) {
            if (!this.session || !this.prepCanvas || !this.prepBuffer) return [];

            const size = this.inputSize;
            const pctx = this.prepCanvas.getContext('2d', { willReadFrequently: true, alpha: false });
            if (!pctx) return [];

            // Letterbox preserve aspect ratio with standard YOLO gray padding (114, 114, 114)
            const r = Math.min(size / Math.max(1, srcW), size / Math.max(1, srcH));
            const newW = Math.max(1, Math.round(srcW * r));
            const newH = Math.max(1, Math.round(srcH * r));
            const padX = Math.floor((size - newW) / 2);
            const padY = Math.floor((size - newH) / 2);

            pctx.fillStyle = '#727272';
            pctx.fillRect(0, 0, size, size);
            pctx.drawImage(sourceEl, 0, 0, srcW, srcH, padX, padY, newW, newH);

            const rgba = pctx.getImageData(0, 0, size, size).data;
            const buf = this.prepBuffer;
            const area = size * size;
            const inv255 = 1 / 255;

            for (let i = 0, p = 0; i < area; i++, p += 4) {
                buf[i] = rgba[p] * inv255;
                buf[area + i] = rgba[p + 1] * inv255;
                buf[area * 2 + i] = rgba[p + 2] * inv255;
            }

            const inputTensor = new window.ort.Tensor('float32', buf, [1, 3, size, size]);
            const results = await this.session.run({ [this.inputName]: inputTensor });
            const output = results[this.outputName] || results[Object.keys(results)[0]];
            if (!output || !output.data || !output.dims) return [];

            return this.decodeOutput(output, srcW, srcH, r, padX, padY, scoreFloor);
        },

        decodeOutput(output, srcW, srcH, r, padX, padY, scoreFloor) {
            const data = output.data;
            const dims = output.dims;
            if (dims.length !== 3) return [];

            // Detect layout: Ultralytics standard is [1, 4+C, 8400], some exports are [1, 8400, 4+C]
            const d1 = dims[1];
            const d2 = dims[2];
            const channelFirst = d1 < d2;
            const numFeatures = channelFirst ? d1 : d2;
            const numAnchors = channelFirst ? d2 : d1;
            const numClasses = numFeatures - 4;
            if (numClasses <= 0 || numAnchors <= 0) return [];

            // Auto-select class dictionary based on model output head size
            let classList = COCO_CLASSES;
            if (numClasses === 10) {
                classList = VISDRONE_CLASSES;
            } else if (numClasses === 1) {
                classList = ['person'];
            }

            const size = this.inputSize;
            const detections = [];

            for (let a = 0; a < numAnchors; a++) {
                let bestClass = -1;
                let bestScore = scoreFloor;

                if (channelFirst) {
                    for (let c = 0; c < numClasses; c++) {
                        const sc = data[(4 + c) * numAnchors + a];
                        if (sc > bestScore) {
                            bestScore = sc;
                            bestClass = c;
                        }
                    }
                } else {
                    const rowOff = a * numFeatures;
                    for (let c = 0; c < numClasses; c++) {
                        const sc = data[rowOff + 4 + c];
                        if (sc > bestScore) {
                            bestScore = sc;
                            bestClass = c;
                        }
                    }
                }

                if (bestClass < 0) continue;

                let cx, cy, bw, bh;
                if (channelFirst) {
                    cx = data[a];
                    cy = data[numAnchors + a];
                    bw = data[2 * numAnchors + a];
                    bh = data[3 * numAnchors + a];
                } else {
                    const rowOff = a * numFeatures;
                    cx = data[rowOff];
                    cy = data[rowOff + 1];
                    bw = data[rowOff + 2];
                    bh = data[rowOff + 3];
                }

                // Support models that export normalized [0..1] coordinates
                if (cx <= 1.5 && cy <= 1.5 && bw <= 1.5 && bh <= 1.5) {
                    cx *= size;
                    cy *= size;
                    bw *= size;
                    bh *= size;
                }

                const x1 = Math.max(0, ((cx - bw / 2) - padX) / r);
                const y1 = Math.max(0, ((cy - bh / 2) - padY) / r);
                const x2 = Math.min(srcW, ((cx + bw / 2) - padX) / r);
                const y2 = Math.min(srcH, ((cy + bh / 2) - padY) / r);
                const vw = x2 - x1;
                const vh = y2 - y1;

                if (vw < 4 || vh < 4) continue;

                detections.push({
                    cls: classList[bestClass] || `obj_${bestClass}`,
                    score: Math.min(0.99, bestScore),
                    vx: x1,
                    vy: y1,
                    vw,
                    vh,
                });
            }

            return detections;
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

    function computeBoxOverlap(a, b) {
        const x1 = Math.max(a.vx, b.vx);
        const y1 = Math.max(a.vy, b.vy);
        const x2 = Math.min(a.vx + a.vw, b.vx + b.vw);
        const y2 = Math.min(a.vy + a.vh, b.vy + b.vh);
        const inter = Math.max(0, x2 - x1) * Math.max(0, y2 - y1);
        if (inter <= 0) return { iou: 0, ioMin: 0 };
        const areaA = Math.max(1, a.vw * a.vh);
        const areaB = Math.max(1, b.vw * b.vh);
        const union = areaA + areaB - inter;
        return {
            iou: union > 0 ? inter / union : 0,
            ioMin: inter / Math.min(areaA, areaB),
        };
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

    function buildSahiTiles(fw, fh, cols, rows, overlap) {
        const tiles = [];
        const stepX = fw / (cols - overlap * (cols - 1));
        const stepY = fh / (rows - overlap * (rows - 1));
        const strideX = stepX * (1 - overlap);
        const strideY = stepY * (1 - overlap);

        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                const sx = Math.min(Math.max(0, Math.round(c * strideX)), Math.max(0, fw - Math.round(stepX)));
                const sy = Math.min(Math.max(0, Math.round(r * strideY)), Math.max(0, fh - Math.round(stepY)));
                const sw = Math.min(fw - sx, Math.round(stepX));
                const sh = Math.min(fh - sy, Math.round(stepY));
                if (sw >= 64 && sh >= 64) {
                    tiles.push({ sx, sy, sw, sh });
                }
            }
        }
        return tiles;
    }

    function mergeSahiDetections(rawBoxes) {
        if (rawBoxes.length <= 1) return rawBoxes;

        const sorted = [...rawBoxes].sort((a, b) => {
            const scoreA = a.score + (a.fromTile ? 0.025 : 0);
            const scoreB = b.score + (b.fromTile ? 0.025 : 0);
            return scoreB - scoreA;
        });

        const kept = [];
        for (let i = 0; i < sorted.length; i++) {
            const cand = sorted[i];
            let duplicate = false;

            for (let j = 0; j < kept.length; j++) {
                const ref = kept[j];
                const sameClass = cand.cls === ref.cls;
                const sameVehicleGroup = VEHICLE_CLASSES.has(cand.cls) && VEHICLE_CLASSES.has(ref.cls);
                if (!sameClass && !sameVehicleGroup) continue;

                const { iou, ioMin } = computeBoxOverlap(cand, ref);
                if (iou >= 0.42 || ioMin >= 0.68) {
                    duplicate = true;
                    break;
                }

                if (cand.cls === 'person' && ref.cls === 'person') {
                    const cxA = cand.vx + cand.vw / 2;
                    const cyA = cand.vy + cand.vh / 2;
                    const cxB = ref.vx + ref.vw / 2;
                    const cyB = ref.vy + ref.vh / 2;
                    const dist = Math.hypot(cxA - cxB, cyA - cyB);
                    const minDim = Math.min(cand.vw, cand.vh, ref.vw, ref.vh);
                    if (dist < minDim * 0.55) {
                        duplicate = true;
                        break;
                    }
                }
            }

            if (!duplicate) {
                kept.push(cand);
            }
        }

        return kept;
    }

    function formatLockDuration(sec) {
        const m = String(Math.floor(sec / 60)).padStart(2, '0');
        const s = String(sec % 60).padStart(2, '0');
        return `${m}:${s}`;
    }

    function drawCornerBox(ctx, x, y, w, h, color, label) {
        const corner = Math.max(6, Math.min(18, Math.min(w, h) * 0.28));
        const compact = w < 56 || h < 56;

        ctx.save();
        ctx.fillStyle = color + '18';
        ctx.fillRect(x, y, w, h);

        ctx.strokeStyle = color + '66';
        ctx.lineWidth = 1;
        ctx.strokeRect(x, y, w, h);

        ctx.strokeStyle = color;
        ctx.lineWidth = compact ? 1.8 : 2.2;
        ctx.beginPath();
        ctx.moveTo(x, y + corner); ctx.lineTo(x, y); ctx.lineTo(x + corner, y);
        ctx.moveTo(x + w - corner, y); ctx.lineTo(x + w, y); ctx.lineTo(x + w, y + corner);
        ctx.moveTo(x + w, y + h - corner); ctx.lineTo(x + w, y + h); ctx.lineTo(x + w - corner, y + h);
        ctx.moveTo(x + corner, y + h); ctx.lineTo(x, y + h); ctx.lineTo(x, y + h - corner);
        ctx.stroke();

        if (label) {
            ctx.font = compact ? 'bold 9px monospace' : 'bold 11px monospace';
            const padX = compact ? 4 : 6;
            const textW = ctx.measureText(label).width;
            const tagH = compact ? 14 : 18;
            const tagY = y > tagH + 3 ? y - tagH - 2 : y + 2;

            ctx.fillStyle = 'rgba(5, 8, 15, 0.86)';
            ctx.fillRect(x, tagY, textW + padX * 2, tagH);
            ctx.fillStyle = color;
            ctx.fillRect(x, tagY, compact ? 2 : 3, tagH);
            ctx.fillStyle = '#F8FAFC';
            ctx.fillText(label, x + padX + 1, tagY + (compact ? 10 : 13));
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

            for (let i = 0; i < trail.length; i += 3) {
                const alpha = 0.25 + (i / trail.length) * 0.65;
                ctx.fillStyle = isSearching ? `rgba(245, 158, 11, ${alpha})` : `rgba(251, 113, 133, ${alpha})`;
                ctx.beginPath();
                ctx.arc(trail[i][0], trail[i][1], 2.2, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        ctx.fillStyle = isSearching ? 'rgba(245, 158, 11, 0.10)' : 'rgba(244, 63, 94, 0.14)';
        ctx.fillRect(rx, ry, rw, rh);

        ctx.strokeStyle = color + '88';
        ctx.lineWidth = 1.2;
        if (isSearching) ctx.setLineDash([6, 4]);
        ctx.strokeRect(rx, ry, rw, rh);
        ctx.setLineDash([]);

        ctx.strokeStyle = color;
        ctx.lineWidth = 3.2;
        ctx.beginPath();
        ctx.moveTo(rx, ry + corner); ctx.lineTo(rx, ry); ctx.lineTo(rx + corner, ry);
        ctx.moveTo(rx + rw - corner, ry); ctx.lineTo(rx + rw, ry); ctx.lineTo(rx + rw, ry + corner);
        ctx.moveTo(rx + rw, ry + rh - corner); ctx.lineTo(rx + rw, ry + rh); ctx.lineTo(rx + rw - corner, ry + rh);
        ctx.moveTo(rx + corner, ry + rh); ctx.lineTo(rx, ry + rh); ctx.lineTo(rx, ry + rh - corner);
        ctx.stroke();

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
            this.frameCanvas = document.createElement('canvas');
            this.tileCanvas = document.createElement('canvas');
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
                mode: 'object',          // 'object' | 'thermal'
                engine: 'yolo',          // 'yolo' (YOLOv8n ONNX 640px) | 'coco' (MobileNetV2)
                scanMode: 'aerial_2x2',  // 'standard' | 'aerial_2x2' | 'aerial_3x2'
                filter: 'all',           // 'all' | 'person' | 'vehicle'
                minScore: 0.25,
                aerialFilter: true,
                crowdThreshold: 15,
                soundEnabled: true,
                thermalSensitivity: 'medium',
            };
            this.lastStats = {
                ready: false,
                loading: false,
                loadingText: '',
                mode: 'object',
                engine: 'yolo',
                backend: '',
                modelLabel: '',
                scanMode: 'aerial_2x2',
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
            const prevEngine = this.config.engine;
            this.config = { ...this.config, ...partial };
            if (this.running && this.config.mode === 'object' && partial.engine && partial.engine !== prevEngine) {
                this.ensureActiveEngineLoaded().catch(() => {});
            }
        }

        async ensureActiveEngineLoaded() {
            const engine = this.config.engine || 'yolo';
            if (engine === 'yolo') {
                if (YoloOnnxEngine.session) {
                    this.emit({
                        loading: false,
                        loadingText: '',
                        ready: true,
                        backend: YoloOnnxEngine.backend,
                        modelLabel: YoloOnnxEngine.modelLabel,
                        error: '',
                    });
                    return 'yolo';
                }
                this.emit({ loading: true, loadingText: 'MEMUAT YOLOv8 ONNX...', ready: false });
                try {
                    await YoloOnnxEngine.ensureLoaded((pct, text) => {
                        if (this.running) {
                            this.emit({ loading: true, loadingText: text.toUpperCase() });
                        }
                    });
                    this.emit({
                        loading: false,
                        loadingText: '',
                        ready: true,
                        backend: YoloOnnxEngine.backend,
                        modelLabel: YoloOnnxEngine.modelLabel,
                        error: '',
                    });
                    return 'yolo';
                } catch (err) {
                    // Graceful automatic fallback to MobileNetV2 so operator is never left blind
                    this.config.engine = 'coco';
                    this.emit({ loading: true, loadingText: 'FALLBACK MOBILENETV2...' });
                    await CocoModelLoader.ensureLoaded();
                    this.emit({
                        loading: false,
                        loadingText: '',
                        ready: true,
                        engine: 'coco',
                        backend: 'tfjs',
                        modelLabel: CocoModelLoader.modelBase,
                        error: '',
                    });
                    return 'coco';
                }
            }

            if (CocoModelLoader.model) {
                this.emit({
                    loading: false,
                    loadingText: '',
                    ready: true,
                    backend: 'tfjs',
                    modelLabel: CocoModelLoader.modelBase,
                    error: '',
                });
                return 'coco';
            }

            this.emit({ loading: true, loadingText: 'MEMUAT MOBILENETV2...', ready: false });
            await CocoModelLoader.ensureLoaded();
            this.emit({
                loading: false,
                loadingText: '',
                ready: true,
                backend: 'tfjs',
                modelLabel: CocoModelLoader.modelBase,
                error: '',
            });
            return 'coco';
        }

        async loadCustomYoloFile(file) {
            this.emit({ loading: true, loadingText: 'MEMUAT FILE .ONNX...' });
            const info = await YoloOnnxEngine.loadCustomFile(file, (pct, text) => {
                this.emit({ loading: true, loadingText: text.toUpperCase() });
            });
            this.config.engine = 'yolo';
            this.emit({
                loading: false,
                loadingText: '',
                ready: true,
                engine: 'yolo',
                backend: info.backend,
                modelLabel: info.modelLabel,
                error: '',
            });
            return info;
        }

        async start() {
            if (this.running) return;
            this.running = true;
            if (!this.sessionStartedAt) {
                this.resetSession();
            }

            if (this.config.mode === 'object') {
                try {
                    await this.ensureActiveEngineLoaded();
                } catch (err) {
                    this.running = false;
                    this.emit({
                        loading: false,
                        loadingText: '',
                        ready: false,
                        error: 'Gagal memuat model AI deteksi objek.',
                    });
                    return;
                }
            } else {
                this.emit({ loading: false, loadingText: '', ready: true, error: '' });
            }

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
                loadingText: '',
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

            const hits = this.lastDetections.filter((d) => px >= d.x - 8 && px <= d.x + d.w + 8 && py >= d.y - 8 && py <= d.y + d.h + 8);
            let chosen = null;
            if (hits.length > 0) {
                hits.sort((a, b) => (a.w * a.h) - (b.w * b.h));
                chosen = hits[0];
            } else {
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
            this.lastStats = {
                ...this.lastStats,
                ...patch,
                mode: this.config.mode,
                engine: this.config.engine || 'yolo',
                scanMode: this.config.scanMode || 'aerial_2x2',
            };
            this.onUpdate(this.lastStats);
        }

        scheduleNext(ms) {
            if (!this.running) return;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.tick(), ms);
        }

        async detectCanvasWithEngine(engine, canvasEl, srcW, srcH, queryFloor) {
            if (engine === 'yolo') {
                return await YoloOnnxEngine.detectSource(canvasEl, srcW, srcH, queryFloor);
            }
            const preds = await CocoModelLoader.model.detect(canvasEl, 35, queryFloor);
            return preds.map((p) => ({
                cls: p.class,
                score: p.score,
                vx: p.bbox[0],
                vy: p.bbox[1],
                vw: p.bbox[2],
                vh: p.bbox[3],
            }));
        }

        async runObjectDetection(engine, vw, vh) {
            const scanMode = this.config.scanMode || 'aerial_2x2';
            const minScore = Number(this.config.minScore || 0.25);
            const isAerial = scanMode === 'aerial_2x2' || scanMode === 'aerial_3x2';
            const queryFloor = isAerial ? Math.max(0.15, minScore - 0.05) : minScore;

            // Capture 1 consistent frame snapshot so panning never creates double boxes across tiles
            const snapW = Math.min(vw, 1280);
            const snapH = Math.round(snapW * (vh / Math.max(1, vw)));
            if (this.frameCanvas.width !== snapW || this.frameCanvas.height !== snapH) {
                this.frameCanvas.width = snapW;
                this.frameCanvas.height = snapH;
            }
            const fctx = this.frameCanvas.getContext('2d', { alpha: false });
            if (!fctx) return [];
            fctx.drawImage(this.videoEl, 0, 0, snapW, snapH);

            const scaleToVideoX = vw / snapW;
            const scaleToVideoY = vh / snapH;
            const rawBoxes = [];

            // Pass 1: Full-frame sweep (for YOLO this is already 640x640!)
            const fullPreds = await this.detectCanvasWithEngine(engine, this.frameCanvas, snapW, snapH, queryFloor);
            fullPreds.forEach((p) => {
                rawBoxes.push({
                    cls: p.cls,
                    score: p.score,
                    vx: p.vx * scaleToVideoX,
                    vy: p.vy * scaleToVideoY,
                    vw: p.vw * scaleToVideoX,
                    vh: p.vh * scaleToVideoY,
                    fromTile: false,
                });
            });

            // Pass 2: Zoomed overlapping SAHI tiles when aerial scan mode is active
            if (isAerial) {
                const cols = scanMode === 'aerial_3x2' ? 3 : 2;
                const rows = 2;
                const overlap = scanMode === 'aerial_3x2' ? 0.22 : 0.24;
                const tiles = buildSahiTiles(snapW, snapH, cols, rows, overlap);

                const tileW = engine === 'yolo' ? 640 : 480;
                const tileH = engine === 'yolo' ? 480 : 360;
                if (this.tileCanvas.width !== tileW || this.tileCanvas.height !== tileH) {
                    this.tileCanvas.width = tileW;
                    this.tileCanvas.height = tileH;
                }
                const tctx = this.tileCanvas.getContext('2d', { alpha: false });
                if (tctx) {
                    for (let i = 0; i < tiles.length; i++) {
                        if (!this.running) return [];
                        const tile = tiles[i];
                        tctx.drawImage(this.frameCanvas, tile.sx, tile.sy, tile.sw, tile.sh, 0, 0, tileW, tileH);

                        const tilePreds = await this.detectCanvasWithEngine(engine, this.tileCanvas, tileW, tileH, queryFloor);
                        const txScale = (tile.sw / tileW) * scaleToVideoX;
                        const tyScale = (tile.sh / tileH) * scaleToVideoY;
                        const baseVx = tile.sx * scaleToVideoX;
                        const baseVy = tile.sy * scaleToVideoY;

                        tilePreds.forEach((p) => {
                            rawBoxes.push({
                                cls: p.cls,
                                score: p.score,
                                vx: baseVx + p.vx * txScale,
                                vy: baseVy + p.vy * tyScale,
                                vw: p.vw * txScale,
                                vh: p.vh * tyScale,
                                fromTile: true,
                            });
                        });

                        // Yield to main thread between tiles so WebRTC video & UI stay fluid
                        await new Promise((r) => setTimeout(r, 0));
                    }
                }
            }

            // Apply aerial anti-noise & score threshold guard before NMS
            const filtered = rawBoxes.filter((b) => {
                const isPerson = b.cls === 'person';
                if (!isPerson && b.score < minScore) {
                    return false;
                }
                if (this.config.aerialFilter) {
                    if (AERIAL_NOISE_CLASSES.has(b.cls) && b.score < 0.78) {
                        return false;
                    }
                    if (isPerson && b.vh > 0 && (b.vw / b.vh) > 2.4 && b.score < 0.56) {
                        return false;
                    }
                }
                return true;
            });

            return mergeSahiDetections(filtered);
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
                    const activeEngine = await this.ensureActiveEngineLoaded();
                    if (!this.running) return;

                    const predictions = await this.runObjectDetection(activeEngine, vw, vh);
                    if (!this.running) return;

                    let people = 0;
                    let vehicles = 0;
                    let cars = 0;
                    let motorcycles = 0;
                    let heavyVehicles = 0;
                    let others = 0;
                    const dets = [];

                    predictions.forEach((pred) => {
                        const cls = pred.cls;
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

                        const x = pred.vx * scale + offsetX;
                        const y = pred.vy * scale + offsetY;
                        const w = pred.vw * scale;
                        const h = pred.vh * scale;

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
                            vx: pred.vx,
                            vy: pred.vy,
                            vw: pred.vw,
                            vh: pred.vh,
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
                    const engineTag = activeEngine === 'yolo'
                        ? (YoloOnnxEngine.customModelName ? 'YOLO-CUSTOM' : 'YOLOv8')
                        : 'MNv2';
                    const modeTag = this.config.scanMode === 'aerial_3x2'
                        ? 'SAHI 3x2'
                        : (this.config.scanMode === 'aerial_2x2' ? 'SAHI 2x2' : '640px');
                    const summaryText = `AI ${engineTag} ${modeTag} (${totalObjects}): ${people} ORANG · ${vehicles} KENDARAAN${others > 0 ? ' · ' + others + ' LAIN' : ''}${locked ? ' · LOCK ' + locked.id + ' (' + locked.label + ')' : ''}`;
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
                const isYoloWasm = (this.config.engine || 'yolo') === 'yolo' && YoloOnnxEngine.backend !== 'webgpu';
                const nextDelay = this.config.mode === 'thermal'
                    ? 110
                    : (this.config.scanMode === 'standard' ? (isYoloWasm ? 120 : 80) : (isYoloWasm ? 220 : 140));
                this.scheduleNext(nextDelay);
            }
        }
    }

    window.DroneAiVision = {
        DroneAiRunner,
        ensureModel: () => CocoModelLoader.ensureLoaded(),
        ensureYoloModel: (onProgress) => YoloOnnxEngine.ensureLoaded(onProgress),
        loadCustomYoloFile: (file, onProgress) => YoloOnnxEngine.loadCustomFile(file, onProgress),
    };
})(window);
