# Rencana Input 17 CCTV & Fitur Sektor Cepat "Sekitar DPR MPR"

## Tujuan
Menambahkan **17 kamera unik** (18 link, 1 URL duplikat `502506_..._CCTV-01` otomatis digabung) ke sektor baru **Sekitar DPR MPR**, serta menyediakan tombol filter cepat **Sekitar DPR MPR** seperti **Sekitar Monas** dan **Thamrin**.

## Daftar 17 Kamera (`region = 'Sekitar DPR MPR'`)
1. **Bendungan Hilir 005** — `HLS` (`cctv.molecool.id`, `use_proxy = true`)
2. **Jl. Jend. Gatot Subroto C13 CCTV-02 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
3. **JPO Jl. Gatot Subroto 7 CCTV-01 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
4. **Jl. Gerbang Pemuda C04 CCTV-01 (Satpol PP)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
5. **Jl. Jend. Gatot Subroto C13 CCTV-01 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
6. **Jl. Jend. Gatot Subroto C14 CCTV-01 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
7. **Jl. Jend. Gatot Subroto C14 CCTV-02 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
8. **Jl. Gerbang Pemuda C02 CCTV-01 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
9. **Jl. Gerbang Pemuda C02 CCTV-02 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
10. **Jl. Gerbang Pemuda C03 CCTV-01 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
11. **Jl. Gerbang Pemuda C03 CCTV-02 (Polda)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
12. **Jl. Jend. Gatot Subroto C11 CCTV-01 (Satpol PP)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
13. **Jl. Gerbang Pemuda C04 CCTV-02 (Satpol PP)** — `Embed` (`dki-jkt.balitower.co.id:7028`)
14. **Gelora 034** (`balitower-m-1974`) — `HLS` (`cctvnusantara.com`, `use_proxy = true`)
15. **Gelora 033** (`balitower-m-2046`) — `HLS` (`cctvnusantara.com`, `use_proxy = true`)
16. **Gelora 035** (`balitower-m-1975`) — `HLS` (`cctvnusantara.com`, `use_proxy = true`)
17. **Gelora 026** (`balitower-m-1263`) — `HLS` (`cctvnusantara.com`, `use_proxy = true`)

## Rencana Perubahan
1. **Backend (`app/Http/Controllers/CameraController.php`):**
   - Tambahkan cabang filter kategori `'Sekitar DPR MPR'` di `buildFilteredQuery()` (`region = 'Sekitar DPR MPR'` atau nama/lokasi mengandung `DPR` / `MPR`).
2. **Frontend (`resources/views/dashboard.blade.php`):**
   - Tambahkan tombol cepat **`Sekitar DPR MPR`** di Sidebar, Tab Kategori atas, bar `SEKTOR CEPAT` normal, bar sektor Command Center, dan fungsi `quickSector()`.
3. **Database, Snapshot & Verifikasi:**
   - Input/upsert 17 kamera ke database lokal, export `database/data/cameras_snapshot.json.gz`, tambahkan test untuk filter `Sekitar DPR MPR` di `tests/Feature/CctvCommandCenterTest.php`, jalankan `view:cache` & `php artisan test`, lalu push ke GitHub via `auto-push.ps1`.
