# Rencana Revisi: Perbaikan Total Kedap-Kedip (Flicker) di Header & Panel HUD Simulator Drone 3D

## 1. Analisis Akar Masalah (Kenapa Tombol & Panel Masih Kedap-Kedip)
Berdasarkan inspeksi langsung kedua screenshot (`Pemula | Latihan | Mode Tempur` & `MISI LATIHAN GATE`) serta audit `simulator.blade.php`, `tailwindcss-3.4.17.js`, dan `drone-fpv-simulator.js`, ditemukan **4 penyebab nyata kedap-kedip**:

1. **Tailwind Play CDN `MutationObserver` + 38 Binding `:class="..."` & `transition-colors`:**
   - File `public/js/tailwindcss-3.4.17.js` memantau setiap perubahan atribut `class` di seluruh halaman (`attributeFilter: ["class"]`) lalu menimpa ulang `<style>` di `<head>`.
   - Di `simulator.blade.php` masih ada **38 tombol/elemen** (termasuk `Mavic GPS/FPV`, `Pemula/Latihan/Mode Tempur`, `L1–L5`, `Colok Remote DJI`) yang memakai `:class="..."` + `transition-colors` — ditambah `animate-pulse` di header. Ketika class berubah atau `djiDriver` memperbarui status, tombol mengalami *mid-transition flash* (seperti `Pemula` & `Latihan` yang sama-sama terlihat setengah hijau di screenshot 1).
2. **`djiDriver` Mengganti Objek `this.djiSerial` 40–55×/Detik di Header:**
   - Setiap paket stik USB remote masuk (40 Hz), `this.djiSerial = status` mengganti seluruh objek reaktif Alpine.js dan memicu evaluasi ulang `:class` di `<header>` 40–55× per detik.
3. **Konflik GPU Layer Chromium Windows (`contain: layout style paint` + `will-change: transform` + `overflow-auto`):**
   - Kombinasi `contain: layout style paint`, `will-change: transform`, dan `overflow-y-auto` / `overflow-x-auto` pada `<header>` & `<aside>` di atas kanvas WebGL 60 FPS memicu *DirectComposition tile invalidation* (panel berkedip setiap kali angka seperti `Waktu Lap: 82.4s` berubah).
4. **Adaptive FPS Governor Me-resize Backing Buffer WebGL Berulang Kali:**
   - Di `drone-fpv-simulator.js`, fungsi adaptive FPS memanggil `renderer.setPixelRatio(...)` naik-turun tiap 2–4 detik ketika FPS berada di kisaran `52–58`, yang memaksa Chrome me-reset swapchain WebGL dan membuat panel HUD ikut berkedip.

---

## 2. Rencana Perbaikan Total (100% Bebas Kedap-Kedip)

### A. `resources/views/drone/simulator.blade.php`
1. **Ganti Semua `:class="..."` & `transition-colors` di HUD dengan Atribut `data-active="1|0"` + CSS Statis:**
   - Seluruh tombol di Header (`Mavic GPS`, `FPV Angle`, `FPV Acro`, `Pemula`, `Latihan`, `Mode Tempur`, `Colok Remote DJI`, `Setup Remote`, `SFX`) serta Panel Kiri & Kanan (`L1–L5`, `FPV/3D/LOS`, `Tripod/P-GPS/Sport`, `Angin`, `Waktu`, `Kualitas`, `Colour Grade`, `ARM/SAFE`) diubah menjadi CSS statis berbasis `[data-active="1"]` tanpa mutasi atribut `class`, tanpa `transition-colors`, dan tanpa `animate-pulse` → **`MutationObserver` Tailwind CDN tidak pernah terpicu lagi!**
2. **Bersihkan CSS `.sim-hud-layer` dari Pemicu Flicker DirectComposition:**
   - Hapus `contain: layout style paint`, `will-change: transform`, dan `transform: translate3d(0,0,0)` yang bentrok dengan `overflow-auto` di atas WebGL.
   - Tambahkan `tabular-nums` pada seluruh angka telemetri & `Waktu Lap` agar lebar teks tidak pernah bergeser 1px pun.
3. **Throttle Update UI `djiSerial` (Tetap 40 Hz ke Drone, UI cukup tiap 400ms):**
   - Stik remote tetap dikirim langsung ke `simEngine` di 40 Hz tanpa delay, sementara update teks counter `DJI USB OK (N)` di header dibatasi 2.5×/detik dengan mutasi properti selektif (bukan mengganti objek).

### B. `public/js/drone-fpv-simulator.js` (`?v=20`)
- Matikan osilasi naik-turun `renderer.setPixelRatio(...)` di Adaptive FPS Governor agar backing buffer WebGL tidak pernah di-resize berulang kali saat sedang terbang (cukup stabil mengikuti preset `Ringan`/`HD`/`Ultra`, dan hanya menurunkan sekali saja jika FPS ekstrem `< 28` saat awal).

---

## 3. Verifikasi
- `node --check public/js/drone-fpv-simulator.js`
- `php artisan view:cache`
- `php artisan test tests/Feature/DroneMonitoringTest.php --compact`
