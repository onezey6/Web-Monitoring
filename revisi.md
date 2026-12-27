# Rencana Revisi: Upgrade Grafik HD & Pergerakan Smooth Simulator Drone 3D

## 1. Analisis Akar Masalah (Kenapa Sekarang Terlihat Kaku & Kurang HD)
Berdasarkan audit `public/js/drone-fpv-simulator.js` dan `resources/views/drone/simulator.blade.php`:
1. **Rendering & Pencahayaan Masih Datar:** Belum memakai `ACESFilmicToneMapping`, `SRGBColorSpace`, environment reflection (`PMREMGenerator`), dan shadow map hanya `1024×1024` untuk area sangat lebar `280×280` (bayangan buram/kotak).
2. **Langit, Tanah & Objek Masih Polos:** Langit hanya warna solid gelap tanpa gradasi/matahari/awan; tanah hanya bidang datar satu warna + grid hijau; gedung Monas, mobil, dan drone masih tersusun dari kubus polos tanpa tekstur maupun detail siluet.
3. **HUD OSD Belum HiDPI:** Kanvas reticle/horizon dirender di resolusi 1× CSS pixel (tidak mengikuti `window.devicePixelRatio`), sehingga garis HUD tampak kurang tajam di layar HD/Retina.
4. **Pergerakan & Kamera Terasa Kaku:**
   - Input stik 40 Hz dari remote DJI maupun keyboard langsung diumpankan mentah tanpa *exponential smoothing*, memicu gerakan patah-patah.
   - Lerp kamera 3D (`lerp(..., 0.18)`) dan putaran baling-baling tidak dinormalisasi terhadap `dt` (tergantung refresh rate monitor), serta kamera langsung mengunci ke titik tengah drone tanpa *look-ahead* maupun *dynamic FOV*.
   - Mode kamera FPV di `Mavic GPS` ikut miring kaku mengikuti bodi, padahal drone Mavic 2 asli memiliki gimbal 3-axis yang menstabilkan horizon.

---

## 2. Rencana Perubahan

### A. `public/js/drone-fpv-simulator.js` (Upgrade ke `?v=3`)
1. **Pipeline Grafik HD & Pencahayaan Realistis:**
   - Aktifkan `ACESFilmicToneMapping`, `SRGBColorSpace`, soft shadow (`PCFSoftShadowMap`), dan **Dynamic Shadow Frustum** (`2048×2048` di preset `HD`/`Ultra`) yang mengikuti posisi drone agar bayangan di sekitar drone selalu tajam.
   - Tambahkan **Procedural Sky Dome + Matahari + Lapisan Awan Halus + Atmospheric Fog** serta **Environment Map (`PMREMGenerator`)** agar bodi drone & kaca gedung memantulkan warna langit secara alami.
   - Sediakan **3 Mode Suasana/Waktu** (`day` Siang Cerah sebagai default, `sunset` Sore Golden Hour, `night` Malam Taktis dengan lampu gedung & beacon menyala).
   - Upgrade **OSD HUD Canvas ke HiDPI (`devicePixelRatio`)** agar artificial horizon, kompas, dan indikator tajam di layar HD.
2. **Tekstur Prosedural HD & Model 3D Lebih Detail (100% Lokal, Anti Gagal Load):**
   - **Tekstur Canvas Anisotropik:** rumput/tanah bertekstur alami, aspal dengan marka jalan & trotoar, beton Helipad `H` lengkap dengan lampu pojok, dan fasad jendela kaca gedung bertingkat (reflektif di siang hari, bercahaya hangat di sore/malam).
   - **Model Drone Mavic 2 Enterprise HD:** bodi aerodinamis bertingkat, lengan lipat aksen karbon, kaki pendarat, **lensa gimbal 3-axis yang bergerak sesuai `gimbalPitchDeg`**, cakram baling-baling *motion-blur* transparan yang halus, halo LED navigasi, serta efek bayangan *downwash* di tanah.
   - **Arena & Lingkungan Kaya Detail:** Tugu Monas multi-tingkat dengan lidah api emas berpendar, mobil multi-bagian (bodi + kabin kaca + roda + lampu depan/rem), pepohonan & pegunungan siluet di horizon, serta Gate FPV berpendar dengan **efek partikel selebrasi** saat dilewati.
3. **Fisika & Kamera Super Smooth (`dt`-Normalized):**
   - Tambahkan **Exponential Stick Smoothing** yang responsif (halus di `Mavic GPS` & `FPV Angle`, tetap lincah di `FPV Acro`) untuk menghilangkan efek patah-patah dari input 40 Hz atau keyboard.
   - **Kamera 3D Chase Spring-Damped:** posisi kamera & *look-ahead target* halus berbasis `dt`, sedikit *banking* natural, **Dynamic FOV** halus mengikuti kecepatan (`72° → 84°`), dan anti-tembus tanah.
   - **Stabilisasi Horizon 3-Axis pada FPV `Mavic GPS`:** horizon stabil halus seperti kamera Mavic 2 asli; sedangkan `FPV Angle/Acro` tetap terasa autentik sebagai drone FPV.
   - Tambahkan *micro-hover* lembut saat melayang diam, partikel aliran udara saat melaju cepat, dan rotasi baling-baling berbasis `dt`.
4. **Preset Kualitas Grafik (`low` / `hd` / `ultra`):**
   - Menyesuaikan pixel ratio, resolusi bayangan, kepadatan awan/partikel, dan jarak pandang agar tetap 60 FPS mulus di laptop standar maupun GPU tinggi (tersimpan di `localStorage`).

### B. `resources/views/drone/simulator.blade.php`
1. Tambahkan kontrol ringkas di panel HUD sebelah kiri:
   - **Kualitas Grafik:** `Ringan` · `HD` (default) · `Ultra`
   - **Waktu / Cuaca:** `Siang` (default) · `Sore` · `Malam`
2. Bump versi script menjadi `js/drone-fpv-simulator.js?v=3`.
3. Tidak mengubah alur koneksi Remote DJI USB (`drone-dji-serial.js?v=4`), kalibrasi Web Gamepad, maupun route backend.

---

## 3. Estimasi Dampak & Verifikasi
- **File diubah:** `public/js/drone-fpv-simulator.js`, `resources/views/drone/simulator.blade.php`.
- **Kompatibilitas:** 100% mempertahankan driver remote DJI RM500/Mavic (`setSerialRemoteInput`), kalibrasi stik, dan semua mode terbang (`Mavic GPS`, `FPV Angle`, `FPV Acro`).
- **Verifikasi:**
  - `node --check public/js/drone-fpv-simulator.js`
  - `php artisan view:cache`
  - `php artisan test tests/Feature/DroneMonitoringTest.php --compact`
