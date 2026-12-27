/**
 * MonitorBos 3D Drone & FPV Flight Simulator Engine
 * Supports:
 *  - Mode 1: DJI Mavic 2 Enterprise GPS Mode (Self-leveling, Altitude Hold, Active Brake, Gimbal Tilt 0..-90 deg)
 *  - Mode 2: FPV Angle Mode (Manual throttle + self-level tilt limit, ideal FPV transition)
 *  - Mode 3: FPV Acro Mode (Full 6-DOF Quaternion manual angular rates + Betaflight-style Expo)
 *  - 2 3D Training Arenas: Sirkuit Gerbang FPV (10 Gates + Helipad) & Patroli Kota Monas (Buildings + Moving Vehicles)
 *  - 3 Camera Views: FPV/Gimbal Cockpit, Chase 3D Quadcopter, Ground LOS (Line of Sight)
 *  - USB Remote / Virtual Gamepad (Web Gamepad API for DJI Mavic 2 via vJoy/SimuConnector, RadioMaster, Xbox/PS) + Keyboard
 */
(function (window) {
    'use strict';

    const STORAGE_KEY = 'monitorbos_drone_sim_gamepad_v1';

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
        centeredThrottle: true, // DJI Mavic sticks spring-center on throttle; set false for FPV non-centering throttle
    };

    function clamp(v, min, max) {
        return Math.max(min, Math.min(max, v));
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
                osc.frequency.setValueAtTime(f, now + idx * 0.09);
                g.gain.setValueAtTime(0.001, now + idx * 0.09);
                g.gain.exponentialRampToValueAtTime(vol || 0.08, now + idx * 0.09 + 0.015);
                g.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.09 + 0.14);
                osc.connect(g);
                g.connect(ctx.destination);
                osc.start(now + idx * 0.09);
                osc.stop(now + idx * 0.09 + 0.15);
            });
            setTimeout(() => ctx.close().catch(() => {}), 600);
        } catch (_) {}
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
                try { this.ctx.close(); } catch (_) {}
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
            this.rafId = null;
            this.lastTime = 0;
            this.running = false;

            // World & dynamic objects
            this.worldGroup = null;
            this.droneGroup = null;
            this.rotors = [];
            this.gates = [];
            this.colliders = [];
            this.movingCars = [];
            this.beaconMesh = null;

            // Simulation Settings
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
            this.batteryPct = 100;
            this.airborne = false;
            this.crashed = false;
            this.crashMessage = '';
            this.landedScore = '';

            // Gate Race State
            this.nextGateIndex = 0;
            this.gatesPassed = 0;
            this.lapStartedAt = null;
            this.lapElapsedSec = 0;
            this.bestLapSec = null;

            // Input State
            this.keys = {};
            this.sticks = { throttle: 0, yaw: 0, pitch: 0, roll: 0 };
            this.rawGamepad = { connected: false, name: '', axes: [], buttonsCount: 0, source: 'none' };
            this.serialInput = { connected: false, name: '', axes: [] };
            this.lastTelemetryPush = 0;

            this._boundKeyDown = this.handleKeyDown.bind(this);
            this._boundKeyUp = this.handleKeyUp.bind(this);
            this._boundResize = this.handleResize.bind(this);
        }

        init() {
            if (!this.THREE || !this.containerEl) return false;
            const THREE = this.THREE;

            this.scene = new THREE.Scene();
            this.scene.background = new THREE.Color(0x0b1622);
            this.scene.fog = new THREE.FogExp2(0x0b1622, 0.0022);

            const w = Math.max(1, this.containerEl.clientWidth);
            const h = Math.max(1, this.containerEl.clientHeight);
            this.camera = new THREE.PerspectiveCamera(78, w / h, 0.15, 900);

            this.renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
            this.renderer.setSize(w, h);
            this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
            this.renderer.shadowMap.enabled = true;
            this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
            this.containerEl.innerHTML = '';
            this.containerEl.appendChild(this.renderer.domElement);

            // Lighting
            const hemi = new THREE.HemisphereLight(0xbbe6ff, 0x16241b, 0.95);
            this.scene.add(hemi);

            const sun = new THREE.DirectionalLight(0xfff4df, 1.35);
            sun.position.set(85, 140, 65);
            sun.castShadow = true;
            sun.shadow.mapSize.set(1024, 1024);
            sun.shadow.camera.near = 10;
            sun.shadow.camera.far = 360;
            const d = 140;
            sun.shadow.camera.left = -d;
            sun.shadow.camera.right = d;
            sun.shadow.camera.top = d;
            sun.shadow.camera.bottom = -d;
            this.scene.add(sun);

            this.buildDroneModel();
            this.buildArena(this.arena);
            this.resetDrone();

            window.addEventListener('keydown', this._boundKeyDown);
            window.addEventListener('keyup', this._boundKeyUp);
            window.addEventListener('resize', this._boundResize);

            this.running = true;
            this.lastTime = performance.now();
            this.loop(this.lastTime);
            return true;
        }

        buildDroneModel() {
            const THREE = this.THREE;
            this.droneGroup = new THREE.Group();
            this.rotors = [];

            const bodyMat = new THREE.MeshStandardMaterial({ color: 0x262b33, roughness: 0.4, metalness: 0.55 });
            const accentMat = new THREE.MeshStandardMaterial({ color: 0xf59e0b, roughness: 0.35, metalness: 0.3 });
            const rotorMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, transparent: true, opacity: 0.72 });

            // Fuselage (Mavic 2 Enterprise profile)
            const body = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.16, 0.64), bodyMat);
            body.castShadow = true;
            this.droneGroup.add(body);

            // Top modular beacon/spotlight bar (Mavic 2 Enterprise signature)
            const topPod = new THREE.Mesh(new THREE.BoxGeometry(0.24, 0.08, 0.22), accentMat);
            topPod.position.set(0, 0.11, -0.05);
            this.droneGroup.add(topPod);

            // Front gimbal camera sphere
            const cam = new THREE.Mesh(new THREE.SphereGeometry(0.085, 14, 14), new THREE.MeshStandardMaterial({ color: 0x0f172a, metalness: 0.85, roughness: 0.15 }));
            cam.position.set(0, -0.05, -0.34);
            this.droneGroup.add(cam);

            // 4 Diagonal Arms + Spinning Propellers + Nav LEDs
            const armOffsets = [
                { x: -0.42, z: -0.38, led: 0x22c55e, dir: 1 },
                { x: 0.42, z: -0.38, led: 0x22c55e, dir: -1 },
                { x: -0.42, z: 0.38, led: 0xf43f5e, dir: -1 },
                { x: 0.42, z: 0.38, led: 0xf43f5e, dir: 1 },
            ];

            armOffsets.forEach((a) => {
                const armLen = Math.hypot(a.x, a.z);
                const arm = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.05, armLen), bodyMat);
                arm.position.set(a.x / 2, 0.01, a.z / 2);
                arm.rotation.y = Math.atan2(a.x, a.z);
                this.droneGroup.add(arm);

                const motor = new THREE.Mesh(new THREE.CylinderGeometry(0.065, 0.065, 0.09, 12), bodyMat);
                motor.position.set(a.x, 0.05, a.z);
                this.droneGroup.add(motor);

                const led = new THREE.Mesh(
                    new THREE.SphereGeometry(0.032, 8, 8),
                    new THREE.MeshBasicMaterial({ color: a.led })
                );
                led.position.set(a.x, -0.02, a.z);
                this.droneGroup.add(led);

                const propGroup = new THREE.Group();
                propGroup.position.set(a.x, 0.11, a.z);
                const blade = new THREE.Mesh(new THREE.BoxGeometry(0.46, 0.012, 0.045), rotorMat);
                propGroup.add(blade);
                const disc = new THREE.Mesh(
                    new THREE.RingGeometry(0.16, 0.23, 20),
                    new THREE.MeshBasicMaterial({ color: 0x94a3b8, transparent: true, opacity: 0.22, side: THREE.DoubleSide })
                );
                disc.rotation.x = Math.PI / 2;
                propGroup.add(disc);
                propGroup.userData.dir = a.dir;
                this.droneGroup.add(propGroup);
                this.rotors.push(propGroup);
            });

            this.scene.add(this.droneGroup);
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
            this.beaconMesh = null;

            // Ground plane + tactical grid
            const groundColor = arenaName === 'city' ? 0x161d24 : 0x14261c;
            const ground = new THREE.Mesh(
                new THREE.PlaneGeometry(700, 700),
                new THREE.MeshStandardMaterial({ color: groundColor, roughness: 0.92 })
            );
            ground.rotation.x = -Math.PI / 2;
            ground.receiveShadow = true;
            this.worldGroup.add(ground);

            const grid = new THREE.GridHelper(600, 60, 0x22c55e, 0x1e3a2f);
            grid.position.y = 0.03;
            grid.material.opacity = 0.24;
            grid.material.transparent = true;
            this.worldGroup.add(grid);

            // Central Helipad H (Spawn & Precision Landing Target)
            const pad = new THREE.Mesh(
                new THREE.CylinderGeometry(3.8, 4.1, 0.16, 32),
                new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.7 })
            );
            pad.position.set(0, 0.08, 0);
            pad.receiveShadow = true;
            this.worldGroup.add(pad);

            const padRing = new THREE.Mesh(
                new THREE.RingGeometry(3.1, 3.55, 32),
                new THREE.MeshBasicMaterial({ color: 0xf59e0b, side: THREE.DoubleSide })
            );
            padRing.rotation.x = -Math.PI / 2;
            padRing.position.y = 0.17;
            this.worldGroup.add(padRing);

            // H Letter on Helipad
            const hMat = new THREE.MeshBasicMaterial({ color: 0xffffff });
            const hBarL = new THREE.Mesh(new THREE.BoxGeometry(0.45, 0.04, 2.8), hMat);
            hBarL.position.set(-0.9, 0.18, 0);
            const hBarR = hBarL.clone();
            hBarR.position.x = 0.9;
            const hBarM = new THREE.Mesh(new THREE.BoxGeometry(2.2, 0.04, 0.45), hMat);
            hBarM.position.set(0, 0.18, 0);
            this.worldGroup.add(hBarL, hBarR, hBarM);

            if (arenaName === 'training') {
                this.scene.background = new THREE.Color(0x0b1824);
                this.scene.fog = new THREE.FogExp2(0x0b1824, 0.0021);
                this.buildTrainingCourse();
            } else {
                this.scene.background = new THREE.Color(0x08111c);
                this.scene.fog = new THREE.FogExp2(0x08111c, 0.0019);
                this.buildCityMonasArena();
            }

            this.scene.add(this.worldGroup);
        }

        addGate(x, y, z, rotY, index, radius) {
            const THREE = this.THREE;
            const r = radius || 4.8;
            const gGroup = new THREE.Group();
            gGroup.position.set(x, y, z);
            gGroup.rotation.y = rotY;

            const ringMat = new THREE.MeshStandardMaterial({
                color: 0x38bdf8,
                emissive: 0x0284c7,
                emissiveIntensity: 0.45,
                roughness: 0.3,
            });
            const torus = new THREE.Mesh(new THREE.TorusGeometry(r, 0.28, 12, 32), ringMat);
            gGroup.add(torus);

            // Support legs to ground
            const legH = Math.max(0.5, y - r);
            if (legH > 0.5) {
                const legMat = new THREE.MeshStandardMaterial({ color: 0x334155 });
                const legL = new THREE.Mesh(new THREE.CylinderGeometry(0.18, 0.24, legH, 8), legMat);
                legL.position.set(-r * 0.72, -r - legH / 2 + 0.5, 0);
                const legR = legL.clone();
                legR.position.x = r * 0.72;
                gGroup.add(legL, legR);
            }

            this.worldGroup.add(gGroup);
            this.gates.push({
                index,
                pos: new THREE.Vector3(x, y, z),
                radius: r,
                mesh: torus,
                mat: ringMat,
                passed: false,
            });
        }

        addObstacleBox(x, y, z, w, h, d, color, emissive) {
            const THREE = this.THREE;
            const mat = new THREE.MeshStandardMaterial({
                color,
                emissive: emissive || 0x000000,
                emissiveIntensity: emissive ? 0.25 : 0,
                roughness: 0.65,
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

            // Slalom poles & observation towers for spatial depth
            for (let i = 0; i < 6; i++) {
                this.addObstacleBox(-18 - i * 11, 8, -42 - (i % 2) * 14, 1.4, 16, 1.4, 0xf59e0b);
            }
            this.addObstacleBox(36, 14, -22, 7, 28, 7, 0x334155);
            this.addObstacleBox(-36, 11, -54, 9, 22, 9, 0x1e293b);

            // Active Gate Vertical Beacon
            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.45, 0.45, 75, 12, 1, true),
                new THREE.MeshBasicMaterial({ color: 0x22c55e, transparent: true, opacity: 0.22, side: THREE.DoubleSide })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        buildCityMonasArena() {
            const THREE = this.THREE;
            // Asphalt cross avenues
            const roadMat = new THREE.MeshStandardMaterial({ color: 0x1f2730, roughness: 0.85 });
            const roadNS = new THREE.Mesh(new THREE.PlaneGeometry(20, 420), roadMat);
            roadNS.rotation.x = -Math.PI / 2;
            roadNS.position.set(0, 0.05, -80);
            const roadEW = new THREE.Mesh(new THREE.PlaneGeometry(420, 20), roadMat);
            roadEW.rotation.x = -Math.PI / 2;
            roadEW.position.set(0, 0.05, -80);
            this.worldGroup.add(roadNS, roadEW);

            // Iconic 3D Tugu Monas at (0, 0, -80)
            this.addObstacleBox(0, 3.5, -80, 16, 7, 16, 0x475569);
            this.addObstacleBox(0, 29, -80, 4.6, 46, 4.6, 0xe2e8f0);
            const flame = new THREE.Mesh(
                new THREE.ConeGeometry(2.6, 7.5, 8),
                new THREE.MeshStandardMaterial({ color: 0xf59e0b, emissive: 0xd97706, emissiveIntensity: 0.85 })
            );
            flame.position.set(0, 55.5, -80);
            this.worldGroup.add(flame);

            // Surrounding City Skyscrapers
            const buildings = [
                [-46, -42, 22, 42, 22], [46, -42, 24, 52, 20],
                [-52, -118, 26, 64, 24], [52, -118, 22, 48, 26],
                [-95, -78, 28, 36, 28], [95, -78, 28, 58, 26],
                [-48, 26, 24, 34, 20], [50, 28, 22, 40, 22],
                [0, -152, 34, 46, 20], [-95, -145, 24, 54, 24], [95, -145, 26, 44, 24],
            ];
            buildings.forEach(([x, z, w, h, d], i) => {
                const col = i % 2 === 0 ? 0x1e293b : 0x263244;
                this.addObstacleBox(x, h / 2, z, w, h, d, col);
                // Rooftop red warning beacon
                const light = new THREE.Mesh(
                    new THREE.SphereGeometry(0.65, 8, 8),
                    new THREE.MeshBasicMaterial({ color: 0xf43f5e })
                );
                light.position.set(x, h + 0.7, z);
                this.worldGroup.add(light);
            });

            // 6 Patrol Gates circling Monas & City Buildings
            this.addGate(0, 14, -36, 0, 0, 5.5);
            this.addGate(32, 24, -80, -Math.PI / 2, 1, 5.5);
            this.addGate(0, 34, -122, Math.PI, 2, 5.5);
            this.addGate(-32, 22, -80, Math.PI / 2, 3, 5.5);
            this.addGate(-28, 12, -18, -0.7, 4, 5.5);
            this.addGate(28, 12, -18, 0.7, 5, 5.5);

            // 6 Moving Vehicles on the Avenues (for Aerial Target Following practice)
            const carColors = [0x38bdf8, 0xf59e0b, 0xef4444, 0x22c55e, 0xe2e8f0, 0xa855f7];
            for (let i = 0; i < 6; i++) {
                const car = new THREE.Mesh(
                    new THREE.BoxGeometry(2.1, 1.35, 4.4),
                    new THREE.MeshStandardMaterial({ color: carColors[i], roughness: 0.4 })
                );
                car.castShadow = true;
                this.worldGroup.add(car);
                this.movingCars.push({
                    mesh: car,
                    axis: i % 2 === 0 ? 'z' : 'x',
                    lane: i % 2 === 0 ? (i < 3 ? 4.5 : -4.5) : (i < 3 ? -75.5 : -84.5),
                    pos: -140 + i * 48,
                    speed: (i % 3 === 0 ? 12 : 16) * (i < 3 ? 1 : -1),
                });
            }

            this.beaconMesh = new THREE.Mesh(
                new THREE.CylinderGeometry(0.45, 0.45, 85, 12, 1, true),
                new THREE.MeshBasicMaterial({ color: 0xf59e0b, transparent: true, opacity: 0.22, side: THREE.DoubleSide })
            );
            this.worldGroup.add(this.beaconMesh);
            this.updateGateVisuals();
        }

        updateGateVisuals() {
            this.gates.forEach((g, idx) => {
                if (idx === this.nextGateIndex) {
                    g.mat.color.setHex(0x22c55e);
                    g.mat.emissive.setHex(0x16a34a);
                    g.mat.emissiveIntensity = 0.85;
                    if (this.beaconMesh) {
                        this.beaconMesh.position.set(g.pos.x, 38, g.pos.z);
                    }
                } else if (g.passed) {
                    g.mat.color.setHex(0x475569);
                    g.mat.emissive.setHex(0x0f172a);
                    g.mat.emissiveIntensity = 0.15;
                } else {
                    g.mat.color.setHex(0x38bdf8);
                    g.mat.emissive.setHex(0x0284c7);
                    g.mat.emissiveIntensity = 0.45;
                }
            });
        }

        resetDrone() {
            this.pos.set(0, 0.45, 0);
            this.vel.set(0, 0, 0);
            this.quat.identity();
            this.yawRad = 0;
            this.pitchRad = 0;
            this.rollRad = 0;
            this.gimbalPitchDeg = this.flightMode === 'mavic_gps' ? -10 : 0;
            this.batteryPct = 100;
            this.airborne = false;
            this.crashed = false;
            this.crashMessage = '';
            this.landedScore = '';
            this.nextGateIndex = 0;
            this.gatesPassed = 0;
            this.lapStartedAt = null;
            this.lapElapsedSec = 0;
            this.gates.forEach((g) => { g.passed = false; });
            this.updateGateVisuals();
            this.syncDroneTransform();
            this.pushTelemetry(true);
        }

        setFlightMode(mode) {
            this.flightMode = mode;
            if (mode === 'mavic_gps') {
                // Smoothly recover level attitude when switching back to GPS Stabilized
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
                this.vel.multiplyScalar(Math.max(0, 1 - 6 * dt));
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
        }

        stepPhysics(dt, nowMs) {
            const THREE = this.THREE;
            if (this.crashed) {
                this.vel.multiplyScalar(0.9);
                return;
            }

            const { throttle, yaw, pitch, roll } = this.sticks;

            // Wind gust vector
            const windX = this.windLevel > 0 ? Math.sin(nowMs * 0.0007) * this.windLevel * 0.42 : 0;
            const windZ = this.windLevel > 0 ? Math.cos(nowMs * 0.0005) * this.windLevel * 0.35 : 0;

            if (this.flightMode === 'mavic_gps') {
                // Authentic DJI Mavic 2 Enterprise P-GPS / Tripod / Sport flight model
                const tierMap = {
                    tripod: { maxHoriz: 7, maxVert: 3.5, yawRate: 1.0, tilt: 0.18 },
                    normal: { maxHoriz: 16, maxVert: 6.5, yawRate: 1.85, tilt: 0.34 },
                    sport: { maxHoriz: 28, maxVert: 9.5, yawRate: 2.4, tilt: 0.52 },
                };
                const t = tierMap[this.mavicSpeedTier] || tierMap.normal;

                this.yawRad -= yaw * t.yawRate * dt;
                const fwd = new THREE.Vector3(-Math.sin(this.yawRad), 0, -Math.cos(this.yawRad));
                const right = new THREE.Vector3(Math.cos(this.yawRad), 0, -Math.sin(this.yawRad));

                const targetVx = (fwd.x * pitch + right.x * roll) * t.maxHoriz + windX * 0.25;
                const targetVz = (fwd.z * pitch + right.z * roll) * t.maxHoriz + windZ * 0.25;
                const targetVy = throttle * t.maxVert;

                // Active GPS position & altitude braking
                const accel = 4.8;
                this.vel.x += (targetVx - this.vel.x) * Math.min(1, accel * dt);
                this.vel.z += (targetVz - this.vel.z) * Math.min(1, accel * dt);
                this.vel.y += (targetVy - this.vel.y) * Math.min(1, 5.5 * dt);

                // Smooth visual bank/pitch matching acceleration
                const targetPitch = -pitch * t.tilt;
                const targetRoll = -roll * t.tilt;
                this.pitchRad += (targetPitch - this.pitchRad) * Math.min(1, 7 * dt);
                this.rollRad += (targetRoll - this.rollRad) * Math.min(1, 7 * dt);
                this.quat.setFromEuler(new THREE.Euler(this.pitchRad, this.yawRad, this.rollRad, 'YXZ'));
            } else if (this.flightMode === 'fpv_angle') {
                // FPV Angle Mode: Manual throttle + self-level attitude up to 48 deg
                const maxTilt = 0.84;
                this.yawRad -= yaw * 3.1 * dt;
                this.pitchRad += (-pitch * maxTilt - this.pitchRad) * Math.min(1, 9 * dt);
                this.rollRad += (-roll * maxTilt - this.rollRad) * Math.min(1, 9 * dt);
                this.quat.setFromEuler(new THREE.Euler(this.pitchRad, this.yawRad, this.rollRad, 'YXZ'));

                const thr01 = this.calibration.centeredThrottle
                    ? clamp(0.45 + throttle * 0.55, 0, 1)
                    : clamp((throttle + 1) * 0.5, 0, 1);

                const upVec = new THREE.Vector3(0, 1, 0).applyQuaternion(this.quat);
                const thrustAcc = thr01 * 24.5; // hover around 0.40 throttle
                this.vel.addScaledVector(upVec, thrustAcc * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.35 * dt;
                this.vel.z += windZ * 0.35 * dt;
                this.vel.multiplyScalar(Math.max(0, 1 - 0.65 * dt));
            } else {
                // FPV ACRO Mode: Full 6-DOF Quaternion manual rotation (no self-level!)
                const ratePitch = 5.4; // ~310 deg/s
                const rateRoll = 5.8;
                const rateYaw = 4.2;

                const dq = new THREE.Quaternion();
                const dEuler = new THREE.Euler(-pitch * ratePitch * dt, -yaw * rateYaw * dt, -roll * rateRoll * dt, 'YXZ');
                dq.setFromEuler(dEuler);
                this.quat.multiply(dq).normalize();

                const thr01 = this.calibration.centeredThrottle
                    ? clamp(0.44 + throttle * 0.56, 0, 1)
                    : clamp((throttle + 1) * 0.5, 0, 1);

                const upVec = new THREE.Vector3(0, 1, 0).applyQuaternion(this.quat);
                const thrustAcc = thr01 * 28.0;
                this.vel.addScaledVector(upVec, thrustAcc * dt);
                this.vel.y -= 9.81 * dt;
                this.vel.x += windX * 0.45 * dt;
                this.vel.z += windZ * 0.45 * dt;
                this.vel.multiplyScalar(Math.max(0, 1 - 0.45 * dt));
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
                if (this.airborne && Math.hypot(this.pos.x, this.pos.z) <= 3.8 && impactSpeed < 5.5) {
                    this.landedScore = 'PENDARATAN PRESISI DI HELIPAD H!';
                    playChime([660, 880, 1100], 0.08);
                }
                this.pos.y = 0.45;
                if (this.vel.y < 0) this.vel.y = 0;
                this.vel.x *= 0.78;
                this.vel.z *= 0.78;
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
                    this.pos.x > b.minX && this.pos.x < b.maxX &&
                    this.pos.y > b.minY && this.pos.y < b.maxY &&
                    this.pos.z > b.minZ && this.pos.z < b.maxZ
                ) {
                    if (this.vel.length() > 7.5 && this.flightMode !== 'mavic_gps') {
                        this.triggerCrash('TERTABRAK BANGUNAN / RINTANGAN! Tekan R untuk Reset.');
                        return;
                    }
                    // Gentle Mavic obstacle bounce
                    this.pos.addScaledVector(this.vel, -dt * 1.8);
                    this.vel.multiplyScalar(-0.35);
                }
            }

            // Gate checkpoint check
            if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const g = this.gates[this.nextGateIndex];
                if (this.pos.distanceTo(g.pos) <= g.radius + 0.9) {
                    g.passed = true;
                    this.gatesPassed += 1;
                    this.nextGateIndex += 1;
                    playChime([880, 1320], 0.07);

                    if (this.nextGateIndex >= this.gates.length) {
                        const elapsed = this.lapStartedAt ? (performance.now() - this.lapStartedAt) / 1000 : 0;
                        if (elapsed > 1 && (this.bestLapSec === null || elapsed < this.bestLapSec)) {
                            this.bestLapSec = Number(elapsed.toFixed(1));
                        }
                        playChime([784, 1046, 1318, 1568], 0.09);
                        // Start next lap loop
                        this.nextGateIndex = 0;
                        this.gates.forEach((gt) => { gt.passed = false; });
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

            // Update moving cars in City Monas arena
            this.movingCars.forEach((c) => {
                c.pos += c.speed * dt;
                if (c.pos > 160) c.pos = -160;
                if (c.pos < -160) c.pos = 160;
                if (c.axis === 'z') {
                    c.mesh.position.set(c.lane, 0.72, c.pos);
                    c.mesh.rotation.y = 0;
                } else {
                    c.mesh.position.set(c.pos, 0.72, c.lane);
                    c.mesh.rotation.y = Math.PI / 2;
                }
            });

            if (this.lapStartedAt && this.airborne) {
                this.lapElapsedSec = Number(((performance.now() - this.lapStartedAt) / 1000).toFixed(1));
            }
        }

        triggerCrash(msg) {
            this.crashed = true;
            this.crashMessage = msg;
            playChime([220, 140], 0.11);
            this.pushTelemetry(true);
        }

        syncDroneTransform() {
            this.droneGroup.position.copy(this.pos);
            this.droneGroup.quaternion.copy(this.quat);
            this.droneGroup.visible = this.cameraView !== 'fpv';

            const spinSpeed = this.crashed ? 0 : (this.airborne ? 0.85 : 0.25);
            this.rotors.forEach((r) => {
                r.rotation.y += spinSpeed * r.userData.dir;
            });

            const THREE = this.THREE;
            if (this.cameraView === 'fpv') {
                this.camera.position.copy(this.pos);
                const camQuat = this.quat.clone();
                const tiltDeg = this.flightMode === 'mavic_gps' ? this.gimbalPitchDeg : this.fpvUptiltDeg;
                const tiltQuat = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(1, 0, 0), (tiltDeg * Math.PI) / 180);
                camQuat.multiply(tiltQuat);
                this.camera.quaternion.copy(camQuat);
            } else if (this.cameraView === 'chase') {
                const backOffset = new THREE.Vector3(0, 1.45, 3.8).applyQuaternion(this.quat);
                const targetCamPos = this.pos.clone().add(backOffset);
                targetCamPos.y = Math.max(0.8, targetCamPos.y);
                this.camera.position.lerp(targetCamPos, 0.18);
                this.camera.lookAt(this.pos);
            } else {
                // LOS: Pilot standing next to Helipad watching the drone
                this.camera.position.set(0, 2.2, 11);
                this.camera.lookAt(this.pos);
            }
        }

        drawOsdHud() {
            if (!this.osdCanvasEl) return;
            const rect = this.containerEl.getBoundingClientRect();
            const w = Math.max(1, Math.round(rect.width));
            const h = Math.max(1, Math.round(rect.height));
            if (this.osdCanvasEl.width !== w || this.osdCanvasEl.height !== h) {
                this.osdCanvasEl.width = w;
                this.osdCanvasEl.height = h;
            }
            const ctx = this.osdCanvasEl.getContext('2d');
            if (!ctx) return;
            ctx.clearRect(0, 0, w, h);

            const euler = new this.THREE.Euler().setFromQuaternion(this.quat, 'YXZ');
            const pitchDeg = (euler.x * 180) / Math.PI;
            const rollRad = euler.z;
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;

            const cx = w / 2;
            const cy = h / 2;

            // 1. Artificial Horizon & Pitch Ladder (center cockpit)
            ctx.save();
            ctx.translate(cx, cy);
            ctx.rotate(-rollRad);

            const pxPerDeg = 3.2;
            ctx.strokeStyle = 'rgba(74, 222, 128, 0.65)';
            ctx.fillStyle = 'rgba(74, 222, 128, 0.85)';
            ctx.font = 'bold 10px monospace';
            ctx.lineWidth = 1.5;

            for (let deg = -30; deg <= 30; deg += 10) {
                const y = (deg + pitchDeg) * pxPerDeg;
                if (Math.abs(y) > h * 0.24) continue;
                const halfW = deg === 0 ? 78 : 34;
                const gap = deg === 0 ? 18 : 14;
                if (deg < 0) ctx.setLineDash([4, 3]);
                else ctx.setLineDash([]);

                ctx.beginPath();
                ctx.moveTo(-halfW, y); ctx.lineTo(-gap, y);
                ctx.moveTo(gap, y); ctx.lineTo(halfW, y);
                ctx.stroke();

                if (deg !== 0) {
                    ctx.fillText(String(deg), halfW + 5, y + 3);
                    ctx.fillText(String(deg), -halfW - 22, y + 3);
                }
            }
            ctx.setLineDash([]);
            ctx.restore();

            // Fixed center aircraft reticle
            ctx.save();
            ctx.strokeStyle = '#F59E0B';
            ctx.lineWidth = 2;
            ctx.beginPath();
            ctx.moveTo(cx - 18, cy); ctx.lineTo(cx - 6, cy); ctx.lineTo(cx - 6, cy + 5);
            ctx.moveTo(cx + 18, cy); ctx.lineTo(cx + 6, cy); ctx.lineTo(cx + 6, cy + 5);
            ctx.stroke();
            ctx.fillStyle = '#F59E0B';
            ctx.beginPath(); ctx.arc(cx, cy, 2, 0, Math.PI * 2); ctx.fill();
            ctx.restore();

            // 2. Top Compass Heading Tape
            ctx.save();
            const tapeW = Math.min(300, w * 0.4);
            ctx.fillStyle = 'rgba(3, 10, 7, 0.60)';
            ctx.fillRect(cx - tapeW / 2, 14, tapeW, 24);
            ctx.strokeStyle = 'rgba(74, 222, 128, 0.45)';
            ctx.strokeRect(cx - tapeW / 2, 14, tapeW, 24);
            ctx.fillStyle = '#86EFAC';
            ctx.font = 'bold 12px monospace';
            ctx.textAlign = 'center';
            const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
            const card = dirs[Math.round(hdgDeg / 45) % 8];
            ctx.fillText(`HDG ${String(hdgDeg).padStart(3, '0')}° ${card}`, cx, 30);
            ctx.restore();

            // 3. Directional Arrow Toward Next Gate (if gate off-center)
            if (this.gates.length > 0 && this.nextGateIndex < this.gates.length) {
                const gPos = this.gates[this.nextGateIndex].pos.clone();
                const distM = Math.round(this.pos.distanceTo(gPos));
                const proj = gPos.project(this.camera);
                const sx = (proj.x * 0.5 + 0.5) * w;
                const sy = (-proj.y * 0.5 + 0.5) * h;

                if (proj.z < 1 && sx > 40 && sx < w - 40 && sy > 40 && sy < h - 40) {
                    ctx.save();
                    ctx.strokeStyle = '#4ADE80';
                    ctx.lineWidth = 1.6;
                    ctx.strokeRect(sx - 18, sy - 18, 36, 36);
                    ctx.font = 'bold 10px monospace';
                    ctx.fillStyle = '#86EFAC';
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
                    ctx.moveTo(12, 0); ctx.lineTo(-8, -7); ctx.lineTo(-4, 0); ctx.lineTo(-8, 7);
                    ctx.closePath();
                    ctx.fill();
                    ctx.restore();
                }
            }
        }

        pushTelemetry(force) {
            const now = performance.now();
            if (!force && now - this.lastTelemetryPush < 80) return;
            this.lastTelemetryPush = now;

            const euler = new this.THREE.Euler().setFromQuaternion(this.quat, 'YXZ');
            const hdgDeg = ((Math.round((-euler.y * 180) / Math.PI) % 360) + 360) % 360;

            this.onStateUpdate({
                arena: this.arena,
                flightMode: this.flightMode,
                mavicSpeedTier: this.mavicSpeedTier,
                cameraView: this.cameraView,
                fpvUptiltDeg: this.fpvUptiltDeg,
                windLevel: this.windLevel,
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
            this.syncDroneTransform();
            this.renderer.render(this.scene, this.camera);
            this.drawOsdHud();
            this.sound.update(this.sticks.throttle, this.vel.length(), this.airborne);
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
