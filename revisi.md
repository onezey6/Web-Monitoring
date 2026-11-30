# Rencana Revisi (`revisi.md`) — Percepat Loading Web CCTV Command Center

## 1. Penyebab Web Terasa Lama Saat Dibuka
1. **Script CDN Blocking di `<head>` (`layouts/app.blade.php`):** `hls.min.js`, `leaflet.js`, dan `leaflet.markercluster.js` dimuat tanpa atribut `defer`, sehingga browser menahan tampilan halaman sampai seluruh file eksternal dari `unpkg.com` / `cdn.jsdelivr.net` selesai diunduh.
2. **Query KPI Berulang pada Setiap Request (`/api/cameras`):** `CameraController@index` menghitung ulang 5 agregasi + membaca seluruh `backup_urls` (3.653 baris) setiap kali filter/halaman diganti.
3. **Antrean Single-Thread `php artisan serve` di Windows:** Saat 16 kamera memuat `/proxy/stream/{id}` bersamaan pada `php artisan serve` (1 worker di Windows), request halaman `/cctv` dan `/api/cameras` ikut mengantre di belakang stream proxy.

---

## 2. Rencana Perbaikan
1. **[MODIFY] `resources/views/layouts/app.blade.php`**
   - Menambahkan `defer` pada `hls.min.js`, `leaflet.js`, dan `leaflet.markercluster.js` agar render halaman tidak tertahan script eksternal.
2. **[MODIFY] `app/Http/Controllers/CameraController.php`**
   - Meng-cache ringkasan KPI (`Cache::remember('cctv_kpi_summary', 30, ...)`) agar `/api/cameras` merespons jauh lebih cepat, serta menginvalidasi cache saat tambah/edit/hapus/toggle/sync kamera.
3. **[VERIFY & INFO SERVER MULTI-THREAD]**
   - Memverifikasi PHPUnit (`13/13 PASSED`), `artisan view:cache`, push ke GitHub, dan menyarankan akses via **Apache XAMPP** (`http://localhost/web%20monitoring/public/cctv`) agar mendukung banyak koneksi video serentak tanpa antrean single-thread.

---
Status: **MENUNGGU PERSETUJUAN (`OKE TERAPKAN`)**
