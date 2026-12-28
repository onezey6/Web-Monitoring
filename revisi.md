# Rencana Revisi: Fix Panel HUD Transparan, Boost FPS (dari 9 FPS → Lancar), & Sinkronisasi Mode Tempur

## 1. Diagnosis dari Screenshot `monitorbos.id/drone/simulator`
Dari tangkapan layar yang dikirim, terdeteksi **3 hal penting**:
1. **Mode Tempur Belum Muncul di `monitorbos.id`:** Halaman di server produksi masih memuat build sebelumnya (`c1238d5` / `?v=5`), belum menarik commit `4e4f92a` (`?v=6`) yang berisi tombol **`Mode Tempur`**.
2. **Panel HUD Kiri, Kanan & Bawah Jadi Transparan Tembus Pandang:** Class warna arbitrary `bg-[#060d14]/82` belum dikompilasi ke bundle CSS Vite (`public/build`), sehingga panel tidak memiliki latar gelap dan teks sulit dibaca di atas Helipad putih & langit siang.
3. **FPS Masih Terbaca `9 FPS`:** Ditemukan 2 beban tersembunyi yang belum tertangani:
   - **`drone-dji-serial.js` memicu re-render Alpine.js DOM ~55×/detik** setiap kali paket USB remote masuk (`DJI USB OK (267)`).
   - **Refleksi PBR `PMREMGenerator` (`scene.environment`)** aktif di semua preset (termasuk `HD` dan `Ringan`), sehingga GPU terintegrasi laptop / software WebGL harus menghitung lookup CubeUV PBR pada setiap pixel layar!

---

## 2. Rencana Perbaikan

### A. `public/js/drone-dji-serial.js` (`?v=5`)
- Pisahkan jalur data stik (langsung ke engine 3D di 40 Hz tanpa biaya DOM) dari pembaruan status UI Alpine.js (dibatasi maksimal **4×/detik / 250ms**), sehingga koneksi USB Remote DJI tidak lagi memperlambat browser.

### B. `public/js/drone-fpv-simulator.js` (`?v=7`)
- **Nonaktifkan `PMREM` (`scene.environment = null`) di preset `Ringan` & `HD`** (hanya aktif di **`Ultra`**) — memangkas beban fragment shader GPU hingga **~55%** sementara tekstur Real-HD tetap terang & tajam.
- **Tuning Ulang Preset untuk Laptop GPU Terintegrasi:**
  - **`Ringan`:** DPR `0.85×`, tanpa shadow map, tanpa partikel, 4 awan → target lancar di semua laptop (bahkan tanpa GPU diskrit).
  - **`HD` (Default):** DPR `1.0×` (resolusi native tajam), shadow ringan `512×512` frustum rapat `50m`, 8 awan, 24 partikel.
  - **`Ultra`:** DPR `1.5×`, `PMREM` aktif, shadow `2048×2048`, 18 awan, 80 partikel.
- **Auto-FPS Turbo:** Jika setelah 3 detik FPS di mode `HD` tetap `< 20 FPS`, otomatis menurunkan shadow ke mode `Ringan` agar langsung mulus tanpa perlu klik manual.

### C. `resources/views/drone/simulator.blade.php` + `npm run build`
- Pasang latar gelap solid eksplisit (`style="background-color: rgba(6, 13, 20, 0.88)"` untuk Mode Latihan dan `rgba(22, 7, 12, 0.90)` untuk Mode Tempur) agar seluruh panel HUD kiri, kanan, dan stik bawah selalu tajam terbaca.
- Tambahkan tombol pintas **`TEMPUR`** juga di panel kanan sejajar `L1 L2 L3 L4` selain tombol **`Mode Tempur`** di bar atas agar langsung terlihat jelas.
- Jalankan **`npm run build`** agar seluruh class Tailwind baru ikut terkompilasi ke `public/build/`, lalu bump versi script ke `drone-dji-serial.js?v=5` dan `drone-fpv-simulator.js?v=7`.
