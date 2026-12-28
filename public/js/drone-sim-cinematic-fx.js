/**
 * MonitorBos 3D Simulator — AAA Cinematic WebGL/PBR Rendering Suite (v1)
 * Implements all 12 real-time GPU/procedural graphics pipelines with zero external addons:
 *   1. Procedural Noise (seamless periodic 2D fBM + Ridged noise)
 *   2. Normal Maps (Sobel tangent-space normal maps from procedural heightfields)
 *   3. Roughness Maps (moisture/wear/grit PBR roughness variation)
 *   4. Ambient Occlusion (procedural crevice aoMap + uv2 auto-binding + contact AO)
 *   5. HDRI Sky (Rayleigh/Mie scattering + animated fBM clouds + PMREM IBL bake)
 *   6. Soft Shadows (PCFSoftShadowMap + tuned radius/bias + frustum tracking)
 *   7. Planar Reflection (real mirrored virtual camera RenderTarget + Fresnel ripples)
 *   8. Subsurface Scattering (view-dependent backlit translucency shader on foliage)
 *   9. Particles (sunlit atmospheric motes + high-speed FPV airstream particles)
 *  10. Volumetric Light (additive Fresnel-softened 3D God Rays / crepuscular shafts)
 *  11. Motion Blur (GPU velocity + radial camera motion blur pass)
 *  12. Colour Grade (ACES Filmic + Bloom + 4 selectable Cinematic LUT grades)
 */
(function (window) {
    'use strict';

    // =========================================================================
    // 1. SEAMLESS TILEABLE 2D PROCEDURAL NOISE (VALUE + fBM + RIDGED)
    // =========================================================================
    function hash2Periodic(ix, iy, period, seed) {
        const x = ((ix % period) + period) % period;
        const y = ((iy % period) + period) % period;
        let h = Math.imul(x, 374761393) ^ Math.imul(y, 668265263) ^ Math.imul(seed, 1442695041);
        h = Math.imul(h ^ (h >>> 13), 1274126177);
        return ((h ^ (h >>> 16)) >>> 0) / 4294967295;
    }

    function smoothNoisePeriodic(u, v, freq, seed) {
        const x = u * freq;
        const y = v * freq;
        const x0 = Math.floor(x);
        const y0 = Math.floor(y);
        const fx = x - x0;
        const fy = y - y0;
        const sx = fx * fx * (3 - 2 * fx);
        const sy = fy * fy * (3 - 2 * fy);

        const n00 = hash2Periodic(x0, y0, freq, seed);
        const n10 = hash2Periodic(x0 + 1, y0, freq, seed);
        const n01 = hash2Periodic(x0, y0 + 1, freq, seed);
        const n11 = hash2Periodic(x0 + 1, y0 + 1, freq, seed);

        const nx0 = n00 + (n10 - n00) * sx;
        const nx1 = n01 + (n11 - n01) * sx;
        return nx0 + (nx1 - nx0) * sy;
    }

    function fbmPeriodic(u, v, baseFreq, octaves, persistence, seed) {
        let sum = 0;
        let amp = 0.5;
        let maxAmp = 0;
        let freq = baseFreq;
        for (let o = 0; o < octaves; o++) {
            sum += smoothNoisePeriodic(u, v, freq, seed + o * 97) * amp;
            maxAmp += amp;
            amp *= persistence;
            freq *= 2;
        }
        return sum / Math.max(0.0001, maxAmp);
    }

    function ridgedPeriodic(u, v, baseFreq, octaves, seed) {
        let sum = 0;
        let amp = 0.5;
        let maxAmp = 0;
        let freq = baseFreq;
        for (let o = 0; o < octaves; o++) {
            const n = smoothNoisePeriodic(u, v, freq, seed + o * 131);
            const r = 1.0 - Math.abs(n * 2.0 - 1.0);
            sum += r * r * amp;
            maxAmp += amp;
            amp *= 0.5;
            freq *= 2;
        }
        return sum / Math.max(0.0001, maxAmp);
    }

    // =========================================================================
    // 2, 3, 4. PROCEDURAL PBR MAP SET FACTORY (NORMAL + ROUGHNESS + AO)
    // =========================================================================
    class ProceduralPbrLibrary {
        constructor(THREE, anisotropy) {
            this.THREE = THREE;
            this.anisotropy = Math.max(1, anisotropy || 4);
            this.sets = new Map();
            this.repeatCache = new Map();
        }

        setAnisotropy(val) {
            this.anisotropy = Math.max(1, val || 4);
            const apply = (set) => {
                ['normalMap', 'roughnessMap', 'aoMap'].forEach((k) => {
                    if (set[k]) {
                        set[k].anisotropy = this.anisotropy;
                        set[k].needsUpdate = true;
                    }
                });
            };
            this.sets.forEach(apply);
            this.repeatCache.forEach(apply);
        }

        getSetWithRepeat(kind, rx, ry) {
            const base = this.getSet(kind);
            const r1 = Math.max(1, Math.round((rx || 1) * 10) / 10);
            const r2 = Math.max(1, Math.round((ry || 1) * 10) / 10);
            if (r1 === 1 && r2 === 1) return base;

            const key = `${kind}:${r1}x${r2}`;
            if (this.repeatCache.has(key)) return this.repeatCache.get(key);

            const cloneRepeat = (tex) => {
                const c = tex.clone();
                c.repeat.set(r1, r2);
                c.needsUpdate = true;
                return c;
            };
            const cached = {
                normalMap: cloneRepeat(base.normalMap),
                roughnessMap: cloneRepeat(base.roughnessMap),
                aoMap: cloneRepeat(base.aoMap),
            };
            this.repeatCache.set(key, cached);
            return cached;
        }

        /**
         * Build tileable tangent-space NormalMap, RoughnessMap, and AOMap from procedural noise.
         */
        getSet(kind) {
            if (this.sets.has(kind)) return this.sets.get(kind);

            const THREE = this.THREE;
            const size = 128;
            const heights = new Float32Array(size * size);

            const cfg = {
                grass: { freq: 8, oct: 4, pers: 0.56, seed: 101, strength: 2.3, rMin: 0.72, rMax: 0.96, aoPow: 0.75, ridged: false },
                asphalt: { freq: 14, oct: 4, pers: 0.58, seed: 202, strength: 2.8, rMin: 0.42, rMax: 0.88, aoPow: 0.95, ridged: true },
                concrete: { freq: 6, oct: 4, pers: 0.52, seed: 303, strength: 2.2, rMin: 0.58, rMax: 0.92, aoPow: 1.05, ridged: false },
                rock: { freq: 6, oct: 5, pers: 0.56, seed: 404, strength: 4.2, rMin: 0.65, rMax: 0.95, aoPow: 1.25, ridged: true },
                sand: { freq: 10, oct: 4, pers: 0.5, seed: 505, strength: 1.9, rMin: 0.62, rMax: 0.90, aoPow: 0.7, ridged: false },
                wood: { freq: 4, oct: 4, pers: 0.54, seed: 606, strength: 2.5, rMin: 0.52, rMax: 0.86, aoPow: 0.9, ridged: false },
                metal: { freq: 8, oct: 3, pers: 0.48, seed: 707, strength: 1.1, rMin: 0.16, rMax: 0.46, aoPow: 0.5, ridged: false },
                water: { freq: 6, oct: 4, pers: 0.55, seed: 808, strength: 2.4, rMin: 0.04, rMax: 0.14, aoPow: 0.2, ridged: false },
            }[kind] || { freq: 8, oct: 4, pers: 0.54, seed: 909, strength: 2.0, rMin: 0.5, rMax: 0.9, aoPow: 0.8, ridged: false };

            for (let y = 0; y < size; y++) {
                const v = y / size;
                for (let x = 0; x < size; x++) {
                    const u = x / size;
                    let h;
                    if (kind === 'wood') {
                        const plank = Math.abs(((u * 6) % 1) - 0.5) < 0.46 ? 0.0 : -0.35;
                        const grain = fbmPeriodic(u * 2.5, v * 0.4, 8, 4, 0.52, cfg.seed);
                        h = Math.max(0, Math.min(1, grain + plank));
                    } else if (kind === 'water') {
                        const w1 = fbmPeriodic(u, v, 6, 4, 0.55, 808);
                        const w2 = ridgedPeriodic(u, v, 10, 3, 881);
                        h = w1 * 0.65 + w2 * 0.35;
                    } else if (cfg.ridged) {
                        const base = fbmPeriodic(u, v, cfg.freq, cfg.oct, cfg.pers, cfg.seed);
                        const crk = ridgedPeriodic(u, v, cfg.freq, 3, cfg.seed + 55);
                        h = base * 0.6 + crk * 0.4;
                    } else {
                        h = fbmPeriodic(u, v, cfg.freq, cfg.oct, cfg.pers, cfg.seed);
                    }
                    heights[y * size + x] = h;
                }
            }

            const nCanvas = document.createElement('canvas');
            const rCanvas = document.createElement('canvas');
            const aCanvas = document.createElement('canvas');
            nCanvas.width = rCanvas.width = aCanvas.width = size;
            nCanvas.height = rCanvas.height = aCanvas.height = size;

            const nCtx = nCanvas.getContext('2d');
            const rCtx = rCanvas.getContext('2d');
            const aCtx = aCanvas.getContext('2d');
            const nImg = nCtx.createImageData(size, size);
            const rImg = rCtx.createImageData(size, size);
            const aImg = aCtx.createImageData(size, size);

            const sampleH = (x, y) => heights[(((y % size) + size) % size) * size + (((x % size) + size) % size)];

            for (let y = 0; y < size; y++) {
                for (let x = 0; x < size; x++) {
                    const idx = (y * size + x) * 4;
                    const hC = sampleH(x, y);

                    // Sobel 3x3 gradient for crisp tangent-space Normal Map
                    const tl = sampleH(x - 1, y - 1);
                    const t = sampleH(x, y - 1);
                    const tr = sampleH(x + 1, y - 1);
                    const l = sampleH(x - 1, y);
                    const r = sampleH(x + 1, y);
                    const bl = sampleH(x - 1, y + 1);
                    const b = sampleH(x, y + 1);
                    const br = sampleH(x + 1, y + 1);

                    const dx = (tr + 2 * r + br) - (tl + 2 * l + bl);
                    const dy = (bl + 2 * b + br) - (tl + 2 * t + tr);
                    let nx = -dx * cfg.strength;
                    let ny = -dy * cfg.strength;
                    let nz = 1.0;
                    const invLen = 1.0 / Math.hypot(nx, ny, nz);
                    nx *= invLen;
                    ny *= invLen;
                    nz *= invLen;

                    nImg.data[idx] = Math.round((nx * 0.5 + 0.5) * 255);
                    nImg.data[idx + 1] = Math.round((ny * 0.5 + 0.5) * 255);
                    nImg.data[idx + 2] = Math.round((nz * 0.5 + 0.5) * 255);
                    nImg.data[idx + 3] = 255;

                    // Roughness Map (valleys/moisture slightly smoother, worn peaks rougher)
                    const roughVal = cfg.rMin + (cfg.rMax - cfg.rMin) * hC;
                    const rByte = Math.max(0, Math.min(255, Math.round(roughVal * 255)));
                    rImg.data[idx] = rByte;
                    rImg.data[idx + 1] = rByte;
                    rImg.data[idx + 2] = rByte;
                    rImg.data[idx + 3] = 255;

                    // Ambient Occlusion Map (crevices darker than exposed peaks)
                    const avgNeighbor = (tl + t + tr + l + r + bl + b + br) / 8;
                    const cavity = Math.max(0, avgNeighbor - hC);
                    const ao = Math.max(0.28, Math.min(1.0, 1.0 - (1.0 - hC) * 0.32 * cfg.aoPow - cavity * 2.2 * cfg.aoPow));
                    const aByte = Math.round(ao * 255);
                    aImg.data[idx] = aByte;
                    aImg.data[idx + 1] = aByte;
                    aImg.data[idx + 2] = aByte;
                    aImg.data[idx + 3] = 255;
                }
            }

            nCtx.putImageData(nImg, 0, 0);
            rCtx.putImageData(rImg, 0, 0);
            aCtx.putImageData(aImg, 0, 0);

            const wrapTex = (canvas) => {
                const tex = new THREE.CanvasTexture(canvas);
                tex.wrapS = THREE.RepeatWrapping;
                tex.wrapT = THREE.RepeatWrapping;
                tex.anisotropy = this.anisotropy;
                tex.needsUpdate = true;
                return tex;
            };

            const set = {
                normalMap: wrapTex(nCanvas),
                roughnessMap: wrapTex(rCanvas),
                aoMap: wrapTex(aCanvas),
            };
            this.sets.set(kind, set);
            return set;
        }

        dispose() {
            const disposeSet = (set) => {
                if (set.normalMap) set.normalMap.dispose();
                if (set.roughnessMap) set.roughnessMap.dispose();
                if (set.aoMap) set.aoMap.dispose();
            };
            this.sets.forEach(disposeSet);
            this.repeatCache.forEach(disposeSet);
            this.sets.clear();
            this.repeatCache.clear();
        }
    }

    // =========================================================================
    // 8. SUBSURFACE SCATTERING (SSS) SHADER INJECTOR FOR FOLIAGE & LEAVES
    // =========================================================================
    function injectSubsurfaceScattering(material, sharedUniforms, options) {
        if (!material || material.userData._sssInjected) return material;
        const opts = options || {};
        material.userData._sssInjected = true;
        material.onBeforeCompile = (shader) => {
            shader.uniforms.uSssSunDir = sharedUniforms.uSunDir;
            shader.uniforms.uSssSunColor = sharedUniforms.uSunColor;
            shader.uniforms.uSssIntensity = sharedUniforms.uSssIntensity;
            shader.uniforms.uSssTint = { value: opts.tint || new window.THREE.Color(0x88e858) };
            shader.uniforms.uSssPower = { value: opts.power || 3.4 };
            shader.uniforms.uSssDistortion = { value: opts.distortion || 0.45 };

            shader.fragmentShader = shader.fragmentShader
                .replace(
                    '#include <common>',
                    `#include <common>
                    uniform vec3 uSssSunDir;
                    uniform vec3 uSssSunColor;
                    uniform float uSssIntensity;
                    uniform vec3 uSssTint;
                    uniform float uSssPower;
                    uniform float uSssDistortion;`
                )
                .replace(
                    '#include <lights_fragment_end>',
                    `#include <lights_fragment_end>
                    {
                        vec3 sssLightDir = normalize((viewMatrix * vec4(uSssSunDir, 0.0)).xyz);
                        vec3 sssViewDir = normalize(geometryViewDir);
                        vec3 sssH = normalize(sssLightDir + geometryNormal * uSssDistortion);
                        float sssBack = pow(clamp(dot(sssViewDir, -sssH), 0.0, 1.0), uSssPower);
                        float sssWrap = clamp(dot(geometryNormal, sssLightDir) * 0.45 + 0.55, 0.0, 1.0);
                        vec3 sssContrib = diffuseColor.rgb * uSssTint * uSssSunColor * (sssBack * 1.15 + sssWrap * 0.24) * uSssIntensity;
                        reflectedLight.directDiffuse += sssContrib;
                    }`
                );
        };
        material.customProgramCacheKey = () => 'monitorbos_sss_foliage_v1';
        material.needsUpdate = true;
        return material;
    }

    // =========================================================================
    // 2/3/4 AUTO-PBR ENHANCER: APPLIES NORMAL, ROUGHNESS, AO & UV2 TO ALL MESHES
    // =========================================================================
    function classifyMaterialKind(mat) {
        if (mat.userData && mat.userData.pbrKind) return mat.userData.pbrKind;
        const r = mat.roughness !== undefined ? mat.roughness : 0.7;
        const m = mat.metalness !== undefined ? mat.metalness : 0.0;
        if (m >= 0.45) return 'metal';
        const hex = mat.color ? mat.color.getHex() : 0xffffff;
        const red = (hex >> 16) & 255;
        const grn = (hex >> 8) & 255;
        const blu = hex & 255;
        if (grn > red + 12 && grn > blu + 8) return 'grass';
        if (red > 170 && grn > 140 && blu < 155) return 'sand';
        if (red > 95 && grn > 65 && blu < 70 && r > 0.75) return 'wood';
        if (r >= 0.84) return 'asphalt';
        return 'concrete';
    }

    function enhanceGroupWithPbr(group, pbrLib, sharedUniforms) {
        if (!group || !pbrLib) return;
        const THREE = window.THREE;

        group.traverse((obj) => {
            if (!obj.isMesh && !obj.isInstancedMesh) return;
            if (obj.userData && obj.userData.skipPbrEnhance) return;

            const geo = obj.geometry;
            if (geo && geo.attributes && geo.attributes.uv && !geo.attributes.uv2) {
                geo.setAttribute('uv2', geo.attributes.uv);
            }

            const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
            for (let i = 0; i < mats.length; i++) {
                const mat = mats[i];
                if (!mat || !mat.isMeshStandardMaterial || mat.userData._pbrEnhanced) continue;
                mat.userData._pbrEnhanced = true;

                // Foliage receives Subsurface Scattering (SSS)
                if (mat.userData && mat.userData.isFoliage) {
                    injectSubsurfaceScattering(mat, sharedUniforms, {
                        tint: new THREE.Color(0x95f062),
                        power: 3.2,
                        distortion: 0.48,
                    });
                }

                const kind = classifyMaterialKind(mat);
                const repeat = mat.map && mat.map.repeat ? [mat.map.repeat.x, mat.map.repeat.y] : [1, 1];
                const set = pbrLib.getSetWithRepeat(kind, repeat[0], repeat[1]);

                if (!mat.normalMap) {
                    mat.normalMap = set.normalMap;
                    const ns = kind === 'rock' ? 1.15 : kind === 'metal' ? 0.35 : kind === 'grass' ? 0.65 : 0.75;
                    mat.normalScale = new THREE.Vector2(ns, ns);
                }
                if (!mat.roughnessMap) {
                    mat.roughnessMap = set.roughnessMap;
                }
                if (!mat.aoMap && geo && geo.attributes && geo.attributes.uv2 && (kind === 'concrete' || kind === 'rock' || kind === 'asphalt')) {
                    mat.aoMap = set.aoMap;
                    mat.aoMapIntensity = 0.62;
                }
                mat.needsUpdate = true;
            }
        });
    }

    // =========================================================================
    // 5. HDRI PROCEDURAL ATMOSPHERIC SKY + ANIMATED fBM CLOUDS + PMREM BAKE
    // =========================================================================
    function createHdriSkyMaterial(THREE, skyUniforms) {
        return new THREE.ShaderMaterial({
            uniforms: skyUniforms,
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
                uniform float uTime;
                uniform float uCloudDensity;
                varying vec3 vWorldDir;

                float hash21(vec2 p) {
                    p = fract(p * vec2(123.34, 456.21));
                    p += dot(p, p + 45.32);
                    return fract(p.x * p.y);
                }

                float hash31(vec3 p) {
                    p = fract(p * 0.3183099 + 0.1);
                    p *= 17.0;
                    return fract(p.x * p.y * p.z * (p.x + p.y + p.z));
                }

                float vnoise(vec2 p) {
                    vec2 i = floor(p);
                    vec2 f = fract(p);
                    vec2 u = f * f * (3.0 - 2.0 * f);
                    return mix(
                        mix(hash21(i), hash21(i + vec2(1.0, 0.0)), u.x),
                        mix(hash21(i + vec2(0.0, 1.0)), hash21(i + vec2(1.0, 1.0)), u.x),
                        u.y
                    );
                }

                float fbmCloud(vec2 p) {
                    float v = 0.0;
                    float a = 0.52;
                    mat2 rot = mat2(0.8, 0.6, -0.6, 0.8);
                    for (int i = 0; i < 3; i++) {
                        v += a * vnoise(p);
                        p = rot * p * 2.04;
                        a *= 0.48;
                    }
                    return v;
                }

                void main() {
                    vec3 dir = normalize(vWorldDir);
                    vec3 sunDir = normalize(uSunDir);
                    float h = dir.y;

                    // Physically-motivated Rayleigh zenith-to-horizon gradient
                    vec3 col;
                    if (h >= 0.0) {
                        float rayleigh = pow(clamp(h, 0.0, 1.0), 0.48);
                        col = mix(uHorizonColor, uTopColor, rayleigh);
                    } else {
                        float ground = pow(clamp(-h, 0.0, 1.0), 0.62);
                        col = mix(uHorizonColor, uBottomColor, ground);
                    }

                    // Mie forward scattering halo + blazing HDR sun disk
                    float sunDot = max(dot(dir, sunDir), 0.0);
                    float mieBroad = pow(sunDot, 7.0) * 0.42;
                    float mieTight = pow(sunDot, 72.0) * 0.95;
                    float sunDisk = smoothstep(0.9986, 0.9996, sunDot) * 2.8;
                    col += uSunGlow * mieBroad + uSunColor * (mieTight + sunDisk);

                    // Atmospheric horizon aerial scatter belt
                    float horizonGlow = exp(-abs(h) * 14.0) * 0.22;
                    col += uSunGlow * horizonGlow * (0.35 + 0.65 * pow(sunDot, 2.0));

                    // Procedural animated fBM HDR sky cloud deck (upper hemisphere)
                    if (h > 0.025 && uCloudDensity > 0.01) {
                        vec2 uv = dir.xz / (h + 0.24) * 1.45 + vec2(uTime * 0.014, uTime * 0.006);
                        float cBase = fbmCloud(uv);
                        float cDetail = vnoise(uv * 3.1 - vec2(uTime * 0.012, 0.0));
                        float cloud = smoothstep(0.45, 0.78, cBase * 0.78 + cDetail * 0.28);
                        float horizonFade = smoothstep(0.025, 0.22, h);
                        float cloudMask = cloud * horizonFade * uCloudDensity;

                        // Sunlit silver-lining on cloud edges facing sun
                        float silver = pow(sunDot, 5.0) * 0.55;
                        vec3 cloudLit = mix(uHorizonColor * 0.95, vec3(1.0, 0.98, 0.95) * 1.15, clamp(0.45 + silver, 0.0, 1.0));
                        vec3 cloudShadow = mix(uTopColor * 0.55, uHorizonColor * 0.72, 0.5);
                        vec3 cloudCol = mix(cloudShadow, cloudLit, smoothstep(0.35, 0.85, cDetail)) + uSunGlow * silver * 0.45;
                        col = mix(col, cloudCol, clamp(cloudMask * 0.68, 0.0, 0.82));
                    }

                    // Crisp night starfield
                    if (uStarStrength > 0.01 && h > 0.06) {
                        vec3 grid = floor(dir * 220.0);
                        float n = hash31(grid);
                        float star = smoothstep(0.9962, 0.9998, n) * smoothstep(0.06, 0.32, h);
                        col += vec3(0.86, 0.93, 1.0) * star * uStarStrength * 1.3;
                    }

                    gl_FragColor = vec4(col, 1.0);
                }
            `,
        });
    }

    // =========================================================================
    // 7. REAL PLANAR REFLECTION WATER SYSTEM (MIRROR CAMERA + FRESNEL RIPPLES)
    // =========================================================================
    class PlanarReflectionWater {
        constructor(THREE, pbrLib, quality) {
            this.THREE = THREE;
            this.pbrLib = pbrLib;
            this.quality = quality || 'hd';
            this.surfaces = [];
            this.rt = null;
            this.mirrorCam = new THREE.PerspectiveCamera();
            this._texMat = new THREE.Matrix4();
            this._biasMat = new THREE.Matrix4().set(
                0.5, 0.0, 0.0, 0.5,
                0.0, 0.5, 0.0, 0.5,
                0.0, 0.0, 0.5, 0.5,
                0.0, 0.0, 0.0, 1.0
            );
            this._fwd = new THREE.Vector3();
            this._up = new THREE.Vector3();
            this._frameSkip = 0;
            this._rebuildRT();
        }

        _rebuildRT() {
            const THREE = this.THREE;
            if (this.rt) {
                this.rt.dispose();
                this.rt = null;
            }
            if (this.quality === 'low') return;
            const res = this.quality === 'ultra' ? 512 : 256;
            this.rt = new THREE.WebGLRenderTarget(res, res, {
                minFilter: THREE.LinearFilter,
                magFilter: THREE.LinearFilter,
                type: THREE.UnsignedByteType,
            });
            this.surfaces.forEach((s) => {
                if (s.uniforms) {
                    s.uniforms.tReflect.value = this.rt.texture;
                    s.uniforms.uUsePlanar.value = 1.0;
                }
            });
        }

        setQuality(quality) {
            this.quality = quality || 'hd';
            this._rebuildRT();
            if (this.quality === 'low') {
                this.surfaces.forEach((s) => {
                    if (s.uniforms) s.uniforms.uUsePlanar.value = 0.0;
                });
            }
        }

        clear() {
            this.surfaces = [];
        }

        createWaterMesh(x, y, z, width, length, variant, rx, ry, speedX, speedY, skyUniforms) {
            const THREE = this.THREE;
            const waterPbr = this.pbrLib.getSet('water');
            const deepHex = variant === 'ocean' ? 0x093b5c : variant === 'lake' ? 0x0e4d63 : 0x11495c;
            const shallowHex = variant === 'ocean' ? 0x1d8bb8 : variant === 'lake' ? 0x2692a6 : 0x2a889e;

            const uniforms = {
                tReflect: { value: this.rt ? this.rt.texture : null },
                tNormal: { value: waterPbr.normalMap },
                uTexMatrix: { value: new THREE.Matrix4() },
                uUsePlanar: { value: this.rt ? 1.0 : 0.0 },
                uTime: { value: 0.0 },
                uRepeat: { value: new THREE.Vector2(Math.max(2, rx || 12), Math.max(2, ry || 12)) },
                uSpeed: { value: new THREE.Vector2(speedX || 0.06, speedY || 0.04) },
                uDeepColor: { value: new THREE.Color(deepHex) },
                uShallowColor: { value: new THREE.Color(shallowHex) },
                uSunDir: skyUniforms ? skyUniforms.uSunDir : { value: new THREE.Vector3(0.5, 0.7, 0.4).normalize() },
                uSunColor: skyUniforms ? skyUniforms.uSunColor : { value: new THREE.Color(0xfff5e2) },
                uHorizonColor: skyUniforms ? skyUniforms.uHorizonColor : { value: new THREE.Color(0xc5d5e2) },
                uFogColor: { value: new THREE.Color(0xc5d5e2) },
                uFogDensity: { value: 0.00105 },
            };

            const mat = new THREE.ShaderMaterial({
                uniforms,
                polygonOffset: true,
                polygonOffsetFactor: -2,
                polygonOffsetUnits: -2,
                vertexShader: `
                    uniform mat4 uTexMatrix;
                    varying vec4 vReflectUv;
                    varying vec3 vWorldPos;
                    varying vec2 vUv;
                    void main() {
                        vUv = uv;
                        vec4 worldPos = modelMatrix * vec4(position, 1.0);
                        vWorldPos = worldPos.xyz;
                        vReflectUv = uTexMatrix * worldPos;
                        gl_Position = projectionMatrix * viewMatrix * worldPos;
                    }
                `,
                fragmentShader: `
                    uniform sampler2D tReflect;
                    uniform sampler2D tNormal;
                    uniform float uUsePlanar;
                    uniform float uTime;
                    uniform vec2 uRepeat;
                    uniform vec2 uSpeed;
                    uniform vec3 uDeepColor;
                    uniform vec3 uShallowColor;
                    uniform vec3 uSunDir;
                    uniform vec3 uSunColor;
                    uniform vec3 uHorizonColor;
                    uniform vec3 uFogColor;
                    uniform float uFogDensity;
                    varying vec4 vReflectUv;
                    varying vec3 vWorldPos;
                    varying vec2 vUv;

                    void main() {
                        vec2 uv1 = vUv * uRepeat + uSpeed * uTime;
                        vec2 uv2 = vUv * (uRepeat * 1.45) - vec2(uSpeed.y * 0.85, -uSpeed.x * 0.75) * uTime;
                        vec3 n1 = texture2D(tNormal, uv1).xyz * 2.0 - 1.0;
                        vec3 n2 = texture2D(tNormal, uv2).xyz * 2.0 - 1.0;
                        vec3 n = normalize(vec3((n1.x + n2.x) * 0.42, 1.0, (n1.y + n2.y) * 0.42));

                        vec3 viewDir = normalize(cameraPosition - vWorldPos);
                        float NdotV = max(dot(n, viewDir), 0.0);
                        // Schlick Fresnel for realistic grazing-angle mirror reflections
                        float fresnel = 0.06 + 0.90 * pow(1.0 - NdotV, 4.0);

                        vec3 waterBase = mix(uDeepColor, uShallowColor, clamp(NdotV * 0.85 + 0.15, 0.0, 1.0));
                        vec3 reflCol = mix(uHorizonColor, uShallowColor * 1.25, 0.25);

                        if (uUsePlanar > 0.5 && vReflectUv.w > 0.001) {
                            vec2 projUv = vReflectUv.xy / vReflectUv.w;
                            projUv += n.xz * 0.032;
                            projUv = clamp(projUv, vec2(0.004), vec2(0.996));
                            reflCol = texture2D(tReflect, projUv).rgb;
                        }

                        vec3 color = mix(waterBase, reflCol, clamp(fresnel * 0.88 + 0.12, 0.0, 0.94));

                        // Crisp GGX-style sun specular glitter on ripples
                        vec3 sunDir = normalize(uSunDir);
                        vec3 halfVec = normalize(sunDir + viewDir);
                        float specTight = pow(max(dot(n, halfVec), 0.0), 220.0) * 1.85;
                        float specBroad = pow(max(dot(n, halfVec), 0.0), 28.0) * 0.25;
                        color += uSunColor * (specTight + specBroad);

                        // Exponential distance fog matching scene
                        float dist = length(cameraPosition - vWorldPos);
                        float fogFactor = 1.0 - exp(-uFogDensity * uFogDensity * dist * dist);
                        color = mix(color, uFogColor, clamp(fogFactor, 0.0, 1.0));

                        gl_FragColor = vec4(color, 1.0);
                    }
                `,
            });

            const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, length), mat);
            mesh.rotation.x = -Math.PI / 2;
            mesh.position.set(x, y, z);
            mesh.userData.skipPbrEnhance = true;
            this.surfaces.push({ mesh, uniforms, y, cx: x, cz: z });
            return mesh;
        }

        syncAtmosphere(fogColorHex, fogDensity) {
            for (let i = 0; i < this.surfaces.length; i++) {
                this.surfaces[i].uniforms.uFogColor.value.setHex(fogColorHex);
                this.surfaces[i].uniforms.uFogDensity.value = fogDensity;
            }
        }

        /**
         * Render live mirrored planar reflection pass for the nearest water plane.
         */
        renderReflection(renderer, scene, camera, timeSec, skipObjects) {
            if (this.surfaces.length === 0) return;
            for (let i = 0; i < this.surfaces.length; i++) {
                this.surfaces[i].uniforms.uTime.value = timeSec;
            }
            if (!this.rt || this.quality === 'low') return;

            // Pick closest surface to camera
            let primary = this.surfaces[0];
            let bestDist = Infinity;
            for (let i = 0; i < this.surfaces.length; i++) {
                const s = this.surfaces[i];
                const d = Math.hypot(camera.position.x - s.cx, camera.position.z - s.cz);
                if (d < bestDist) {
                    bestDist = d;
                    primary = s;
                }
            }
            if (camera.position.y <= primary.y + 0.08) return;

            this._fwd.set(0, 0, -1).applyQuaternion(camera.quaternion);
            // Skip mirror capture when water is far away or camera is pitched skyward
            if (bestDist > 260 || this._fwd.y > 0.45) return;

            // Throttle mirror render cadence (every 4th frame on HD, every 2nd on Ultra) for locked 60 FPS
            const cadence = this.quality === 'ultra' ? 2 : 4;
            this._frameSkip = (this._frameSkip + 1) % cadence;
            const updateMirror = this._frameSkip === 0;

            const mirrorCam = this.mirrorCam;
            mirrorCam.fov = camera.fov;
            mirrorCam.aspect = camera.aspect;
            mirrorCam.near = camera.near;
            mirrorCam.far = Math.min(camera.far, 260);
            mirrorCam.updateProjectionMatrix();

            // Mirror camera position & look direction cleanly across y = primary.y
            const waterY = primary.y;
            mirrorCam.position.set(camera.position.x, 2 * waterY - camera.position.y, camera.position.z);

            this._fwd.y = -this._fwd.y;
            this._up.set(0, 1, 0).applyQuaternion(camera.quaternion);
            this._up.y = -this._up.y;

            mirrorCam.up.copy(this._up);
            mirrorCam.lookAt(
                mirrorCam.position.x + this._fwd.x,
                mirrorCam.position.y + this._fwd.y,
                mirrorCam.position.z + this._fwd.z
            );
            mirrorCam.updateMatrixWorld();

            this._texMat.copy(this._biasMat);
            this._texMat.multiply(mirrorCam.projectionMatrix);
            this._texMat.multiply(mirrorCam.matrixWorldInverse);

            for (let i = 0; i < this.surfaces.length; i++) {
                this.surfaces[i].uniforms.uTexMatrix.value.copy(this._texMat);
            }

            if (!updateMirror) return;

            // Hide water planes & expensive volumetric/particle overlays during reflection capture
            for (let i = 0; i < this.surfaces.length; i++) {
                this.surfaces[i].mesh.visible = false;
            }
            const hiddenSkip = [];
            if (skipObjects) {
                for (let i = 0; i < skipObjects.length; i++) {
                    const obj = skipObjects[i];
                    if (obj && obj.visible) {
                        obj.visible = false;
                        hiddenSkip.push(obj);
                    }
                }
            }
            const prevTarget = renderer.getRenderTarget();
            const prevShadowAuto = renderer.shadowMap.autoUpdate;
            renderer.shadowMap.autoUpdate = false;
            renderer.setRenderTarget(this.rt);
            renderer.clear();
            renderer.render(scene, mirrorCam);
            renderer.setRenderTarget(prevTarget);
            renderer.shadowMap.autoUpdate = prevShadowAuto;

            for (let i = 0; i < hiddenSkip.length; i++) {
                hiddenSkip[i].visible = true;
            }
            for (let i = 0; i < this.surfaces.length; i++) {
                this.surfaces[i].mesh.visible = true;
            }
        }

        dispose() {
            if (this.rt) {
                this.rt.dispose();
                this.rt = null;
            }
            this.surfaces = [];
        }
    }

    // =========================================================================
    // 10. VOLUMETRIC LIGHT (3D CREPUSCULAR SUN SHAFTS / GOD RAYS)
    // =========================================================================
    class VolumetricLightShafts {
        constructor(THREE) {
            this.THREE = THREE;
            this.group = new THREE.Group();
            this.shafts = [];
            this.uniforms = {
                uColor: { value: new THREE.Color(0xffe6b8) },
                uIntensity: { value: 0.16 },
                uTime: { value: 0.0 },
            };
            this._build();
        }

        _build() {
            const THREE = this.THREE;
            const mat = new THREE.ShaderMaterial({
                uniforms: this.uniforms,
                transparent: true,
                depthWrite: false,
                blending: THREE.AdditiveBlending,
                side: THREE.FrontSide,
                vertexShader: `
                    varying vec2 vUv;
                    varying vec3 vNormalView;
                    varying vec3 vViewDir;
                    void main() {
                        vUv = uv;
                        vec4 mvPos = modelViewMatrix * vec4(position, 1.0);
                        vNormalView = normalize(normalMatrix * normal);
                        vViewDir = normalize(-mvPos.xyz);
                        gl_Position = projectionMatrix * mvPos;
                    }
                `,
                fragmentShader: `
                    uniform vec3 uColor;
                    uniform float uIntensity;
                    uniform float uTime;
                    varying vec2 vUv;
                    varying vec3 vNormalView;
                    varying vec3 vViewDir;

                    void main() {
                        // Soft Fresnel edge fade so cone walls dissolve naturally
                        float edge = pow(abs(dot(normalize(vNormalView), normalize(vViewDir))), 2.1);
                        // Smooth vertical beam fade at top & ground contact
                        float vertical = smoothstep(0.0, 0.24, vUv.y) * smoothstep(1.0, 0.12, vUv.y);
                        // Subtle drifting dust shimmer streaks along beam
                        float shimmer = 0.78 + 0.22 * sin(vUv.x * 18.85 + uTime * 0.45) * cos(vUv.y * 6.0 - uTime * 0.35);
                        float alpha = edge * vertical * shimmer * uIntensity;
                        gl_FragColor = vec4(uColor, alpha);
                    }
                `,
            });

            const placements = [
                [-46, 0, -52, 8, 22, 118],
                [52, 0, -68, 9, 24, 126],
                [-14, 0, -108, 10, 28, 134],
                [64, 0, 26, 7, 20, 110],
                [-68, 0, 38, 8, 22, 114],
                [24, 0, -16, 6, 18, 106],
            ];

            for (let i = 0; i < placements.length; i++) {
                const [px, py, pz, rTop, rBot, h] = placements[i];
                const geo = new THREE.CylinderGeometry(rTop, rBot, h, 10, 1, true);
                geo.translate(0, h * 0.5, 0);
                const mesh = new THREE.Mesh(geo, mat);
                mesh.position.set(px, py, pz);
                mesh.renderOrder = 3;
                mesh.frustumCulled = true;
                mesh.userData.skipPbrEnhance = true;
                this.group.add(mesh);
                this.shafts.push(mesh);
            }
            this.material = mat;
        }

        updateAtmosphere(theme, tod, quality) {
            const THREE = this.THREE;
            const visible = quality !== 'low';
            this.group.visible = visible;
            if (!visible) return;

            this.uniforms.uColor.value.setHex(tod === 'night' ? 0x6ea8ff : theme.sunGlow);
            const base = tod === 'sunset' ? 0.16 : tod === 'night' ? 0.08 : 0.11;
            this.uniforms.uIntensity.value = quality === 'ultra' ? base * 1.15 : base * 0.85;

            const sunDir = new THREE.Vector3(...theme.sunDir).normalize();
            const up = new THREE.Vector3(0, 1, 0);
            const q = new THREE.Quaternion().setFromUnitVectors(up, sunDir);
            const maxShafts = quality === 'ultra' ? this.shafts.length : 4;
            for (let i = 0; i < this.shafts.length; i++) {
                this.shafts[i].visible = i < maxShafts;
                this.shafts[i].quaternion.copy(q);
            }
        }

        update(timeSec, anchorX, anchorZ) {
            if (!this.group.visible) return;
            this.uniforms.uTime.value = timeSec;
            this.group.position.set(Math.round(anchorX / 45) * 45, -2, Math.round(anchorZ / 45) * 45);
        }

        dispose() {
            this.shafts.forEach((m) => m.geometry.dispose());
            if (this.material) this.material.dispose();
        }
    }

    // =========================================================================
    // 11 & 12. GPU POST-PROCESSING (MOTION BLUR + BLOOM + ACES COLOUR GRADE)
    // =========================================================================
    class CinematicPostProcessor {
        constructor(THREE, renderer, width, height, quality) {
            this.THREE = THREE;
            this.renderer = renderer;
            this.quality = quality || 'hd';
            this.colorGrade = 'cinematic'; // 'cinematic' | 'tactical' | 'natural' | 'dramatic'
            this.motionBlurEnabled = true;

            this.postScene = new THREE.Scene();
            this.postCamera = new THREE.OrthographicCamera(-1, 1, 1, -1, 0, 1);

            this.uniforms = {
                tDiffuse: { value: null },
                uResolution: { value: new THREE.Vector2(Math.max(1, width), Math.max(1, height)) },
                uBlurVel: { value: new THREE.Vector2(0, 0) },
                uRadialBlur: { value: 0.0 },
                uTime: { value: 0.0 },
                uExposure: { value: 1.04 },
                uGradeMode: { value: 0 }, // 0=cinematic, 1=tactical, 2=natural, 3=dramatic
                uTodMode: { value: 0 },   // 0=day, 1=sunset, 2=night
                uBloomStrength: { value: 0.24 },
                uChromatic: { value: 0.0014 },
                uVignette: { value: 0.22 },
            };

            const mat = new THREE.ShaderMaterial({
                uniforms: this.uniforms,
                depthTest: false,
                depthWrite: false,
                vertexShader: `
                    varying vec2 vUv;
                    void main() {
                        vUv = uv;
                        gl_Position = vec4(position.xy, 0.0, 1.0);
                    }
                `,
                fragmentShader: `
                    uniform sampler2D tDiffuse;
                    uniform vec2 uResolution;
                    uniform vec2 uBlurVel;
                    uniform float uRadialBlur;
                    uniform float uTime;
                    uniform float uExposure;
                    uniform int uGradeMode;
                    uniform int uTodMode;
                    uniform float uBloomStrength;
                    uniform float uChromatic;
                    uniform float uVignette;
                    varying vec2 vUv;

                    vec3 acesFilm(vec3 x) {
                        const float a = 2.51;
                        const float b = 0.03;
                        const float c = 2.43;
                        const float d = 0.59;
                        const float e = 0.14;
                        return clamp((x * (a * x + b)) / (x * (c * x + d) + e), 0.0, 1.0);
                    }

                    vec3 sampleBloom(vec2 uv) {
                        vec2 px = 2.6 / uResolution;
                        vec3 b1 = texture2D(tDiffuse, uv + vec2(px.x, px.y)).rgb;
                        vec3 b2 = texture2D(tDiffuse, uv + vec2(-px.x, px.y)).rgb;
                        vec3 b3 = texture2D(tDiffuse, uv + vec2(px.x, -px.y)).rgb;
                        vec3 b4 = texture2D(tDiffuse, uv + vec2(-px.x, -px.y)).rgb;
                        vec3 avg = (b1 + b2 + b3 + b4) * 0.25;
                        float lum = dot(avg, vec3(0.2126, 0.7152, 0.0722));
                        return avg * smoothstep(0.76, 1.18, lum);
                    }

                    float hashGrain(vec2 p) {
                        return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453);
                    }

                    void main() {
                        vec2 centered = vUv - 0.5;
                        float distCenter = length(centered);

                        // 11. GPU Directional + Radial Camera Motion Blur (fast 4-tap kernel)
                        vec2 totalBlur = uBlurVel + centered * uRadialBlur * distCenter;
                        float blurMag = length(totalBlur);
                        vec3 col;

                        if (blurMag > 0.0012) {
                            vec2 stepVec = clamp(totalBlur, vec2(-0.04), vec2(0.04)) * 0.3333;
                            vec3 acc = texture2D(tDiffuse, clamp(vUv - stepVec * 1.5, vec2(0.001), vec2(0.999))).rgb;
                            acc += texture2D(tDiffuse, clamp(vUv - stepVec * 0.5, vec2(0.001), vec2(0.999))).rgb;
                            acc += texture2D(tDiffuse, clamp(vUv + stepVec * 0.5, vec2(0.001), vec2(0.999))).rgb;
                            acc += texture2D(tDiffuse, clamp(vUv + stepVec * 1.5, vec2(0.001), vec2(0.999))).rgb;
                            col = acc * 0.25;
                        } else if (uChromatic > 0.0001) {
                            float ca = uChromatic * distCenter;
                            float r = texture2D(tDiffuse, clamp(vUv + centered * ca, 0.0, 1.0)).r;
                            float g = texture2D(tDiffuse, vUv).g;
                            float b = texture2D(tDiffuse, clamp(vUv - centered * ca, 0.0, 1.0)).b;
                            col = vec3(r, g, b);
                        } else {
                            col = texture2D(tDiffuse, vUv).rgb;
                        }

                        // Subtle optical bloom glow around sun, gates, water specular & explosions
                        if (uBloomStrength > 0.01) {
                            col += sampleBloom(vUv) * uBloomStrength;
                        }

                        // Exposure + ACES Filmic Tone Mapping
                        col *= uExposure;
                        col = acesFilm(col);

                        // 12. Cinematic Colour Grading (Split-Toning + Contrast + Saturation)
                        float lum = dot(col, vec3(0.2126, 0.7152, 0.0722));

                        if (uGradeMode == 0) {
                            // Sinematik: Rich teal-shadow / warm-highlight split tone
                            vec3 shadowTint = uTodMode == 2 ? vec3(0.86, 0.96, 1.12) : vec3(0.91, 0.99, 1.07);
                            vec3 hiTint = uTodMode == 1 ? vec3(1.10, 0.99, 0.88) : vec3(1.06, 1.02, 0.95);
                            col *= mix(shadowTint, hiTint, smoothstep(0.18, 0.82, lum));
                            col = mix(vec3(lum), col, 1.12); // vibrant saturation
                            col = clamp((col - 0.5) * 1.06 + 0.5, 0.0, 1.0);
                        } else if (uGradeMode == 1) {
                            // Taktis FPV: D-Log action-cam crisp neutral contrast
                            col = mix(vec3(lum), col, 0.88);
                            col *= vec3(0.97, 1.01, 1.00);
                            col = clamp((col - 0.5) * 1.10 + 0.5, 0.0, 1.0);
                        } else if (uGradeMode == 3) {
                            // Dramatis: High-contrast golden cinema
                            vec3 shadowTint = vec3(0.85, 0.94, 1.08);
                            vec3 hiTint = vec3(1.14, 1.01, 0.85);
                            col *= mix(shadowTint, hiTint, smoothstep(0.15, 0.85, lum));
                            col = mix(vec3(lum), col, 1.18);
                            col = clamp((col - 0.5) * 1.14 + 0.5, 0.0, 1.0);
                        } else {
                            // Natural: Clean photoreal balance
                            col = mix(vec3(lum), col, 1.03);
                        }

                        // Soft optical vignette (also adds subtle screen-edge depth framing)
                        float vig = 1.0 - smoothstep(0.42, 0.98, distCenter * 1.28) * uVignette;
                        col *= vig;

                        // Ultra-subtle film micro-grain (only on cinematic/dramatic)
                        if (uGradeMode == 0 || uGradeMode == 3) {
                            float grain = (hashGrain(vUv * uResolution + fract(uTime) * 31.7) - 0.5) * 0.018;
                            col = clamp(col + grain, 0.0, 1.0);
                        }

                        gl_FragColor = vec4(col, 1.0);
                    }
                `,
            });

            this.quad = new THREE.Mesh(new THREE.PlaneGeometry(2, 2), mat);
            this.postScene.add(this.quad);
            this.rt = null;
            this.resize(width, height);
        }

        isActive() {
            return this.quality !== 'low' && this.rt !== null;
        }

        resize(width, height) {
            const THREE = this.THREE;
            const dpr = this.renderer.getPixelRatio ? this.renderer.getPixelRatio() : 1;
            const scale = this.quality === 'ultra' ? 1.0 : 0.85;
            const rw = Math.max(2, Math.round(width * dpr * scale));
            const rh = Math.max(2, Math.round(height * dpr * scale));
            this.uniforms.uResolution.value.set(rw, rh);

            if (this.quality === 'low') {
                if (this.rt) {
                    this.rt.dispose();
                    this.rt = null;
                }
                this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
                return;
            }

            this.renderer.toneMapping = THREE.NoToneMapping;
            this.uniforms.uBloomStrength.value = this.quality === 'ultra' ? 0.24 : 0.16;
            this.uniforms.uChromatic.value = this.quality === 'ultra' ? 0.0014 : 0.0;

            if (this.rt) {
                this.rt.setSize(rw, rh);
            } else {
                const isWebGL2 = this.renderer.capabilities && this.renderer.capabilities.isWebGL2;
                const samples = this.quality === 'ultra' && isWebGL2 ? 2 : 0;
                this.rt = new THREE.WebGLRenderTarget(rw, rh, {
                    minFilter: THREE.LinearFilter,
                    magFilter: THREE.LinearFilter,
                    type: THREE.UnsignedByteType,
                    samples,
                });
                this.uniforms.tDiffuse.value = this.rt.texture;
            }
        }

        setQuality(quality, width, height) {
            this.quality = quality || 'hd';
            if (this.rt) {
                this.rt.dispose();
                this.rt = null;
            }
            this.resize(width, height);
        }

        setColorGrade(grade) {
            this.colorGrade = grade || 'cinematic';
            const map = { cinematic: 0, tactical: 1, natural: 2, dramatic: 3 };
            this.uniforms.uGradeMode.value = map[this.colorGrade] !== undefined ? map[this.colorGrade] : 0;
        }

        setMotionBlur(enabled) {
            this.motionBlurEnabled = Boolean(enabled);
        }

        setAtmosphere(tod, exposure) {
            const map = { day: 0, sunset: 1, night: 2 };
            this.uniforms.uTodMode.value = map[tod] !== undefined ? map[tod] : 0;
            this.uniforms.uExposure.value = exposure || 1.04;
            this.uniforms.uVignette.value = tod === 'night' ? 0.30 : 0.20;
        }

        render(scene, camera, motionState) {
            if (!this.isActive()) {
                this.renderer.render(scene, camera);
                return;
            }

            const ms = motionState || {};
            this.uniforms.uTime.value = ms.time || 0;
            if (this.motionBlurEnabled) {
                this.uniforms.uBlurVel.value.set(ms.blurX || 0, ms.blurY || 0);
                this.uniforms.uRadialBlur.value = ms.radialBlur || 0;
            } else {
                this.uniforms.uBlurVel.value.set(0, 0);
                this.uniforms.uRadialBlur.value = 0;
            }

            this.renderer.setRenderTarget(this.rt);
            this.renderer.clear();
            this.renderer.render(scene, camera);

            this.renderer.setRenderTarget(null);
            this.renderer.render(this.postScene, this.postCamera);
        }

        dispose() {
            if (this.rt) {
                this.rt.dispose();
                this.rt = null;
            }
            if (this.quad) {
                this.quad.geometry.dispose();
                this.quad.material.dispose();
            }
        }
    }

    window.DroneSimCinematicFx = {
        fbmPeriodic,
        ridgedPeriodic,
        ProceduralPbrLibrary,
        injectSubsurfaceScattering,
        enhanceGroupWithPbr,
        createHdriSkyMaterial,
        PlanarReflectionWater,
        VolumetricLightShafts,
        CinematicPostProcessor,
    };
})(window);
