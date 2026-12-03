# Rencana Upgrade Peta Radar (Multi-Layer Maps Terbaru + Pertahankan Tampilan Lama)

## Tujuan
Menambahkan pilihan peta terbaru (**Google Maps**, **Satelit Hybrid HD**, **Dark Modern NOC**) pada fitur **Peta Radar** tanpa menghapus tampilan peta lama (**Radar Lama OSM**).

## Rencana Perubahan
1. **`resources/views/layouts/app.blade.php`:**
   - Batasi filter CSS `invert(...)` hanya untuk class `#tactical-map.map-style-classic .leaflet-tile-pane` agar tampilan peta lama tetap 100% identik, sementara peta terbaru (Google Maps, Satelit Hybrid, Dark Modern) tampil tajam dengan warna asli.
2. **`resources/views/dashboard.blade.php`:**
   - Tambahkan state `mapStyle` (tersimpan di `localStorage`, default `'google'` atau bisa diganti kapan saja dengan 1 klik) dan tombol pemilih gaya peta pada bar atas **Peta Radar**:
     - **Google Maps (Terbaru)** — peta jalan & gedung paling update
     - **Satelit Hybrid (HD)** — foto udara satelit + label jalan
     - **Dark Modern (NOC)** — peta gelap HD asli (CartoDB Dark Matter)
     - **Radar Lama (OSM)** — tampilan lama tetap tersedia utuh
   - Perbarui `updateMapTileLayer()` untuk mengganti tile layer secara instan tanpa kehilangan posisi zoom maupun pin kamera.
3. **Verifikasi & Push:**
   - Jalankan `php artisan view:cache`, `php artisan test tests/Feature/CctvCommandCenterTest.php`, dan push ke GitHub via `scripts/auto-push.ps1`.
