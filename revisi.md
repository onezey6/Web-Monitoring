# Rencana Revisi: Sistem Auto-Repair CCTV Offline, Fix YouTube Error 153, & Refresh Otomatis Jam 06:00 Pagi WIB

## Analisis Akar Masalah dari Screenshot & Database

1. **YouTube Error 153 (`Video player configuration error`) & Iframe Terblokir (`🚫`) pada Screenshot:**
   - Pada `CAM-202611-4984`, `4986`, `4987` (dan 27 kamera YouTube lainnya), muncul **Error 153** karena seluruh tag `<iframe>` di `camera-card.blade.php` dan `dashboard.blade.php` memakai atribut `referrerpolicy="no-referrer"`. Kebijakan YouTube Embed mewajibkan header `Referer` (`strict-origin-when-cross-origin`), sehingga `no-referrer` langsung ditolak dengan Error 153.
   - Pada `CAM-202611-4985` (`Pantauan CCTV Gunung Merapi 24 Jam`), URL tersimpan dalam format `https://www.youtube.com/watch?v=8X7gHBhD1Tw` (bukan `/embed/`), sehingga diblokir `X-Frame-Options` oleh YouTube dan muncul ikon larangan (`🚫`).
2. **CCTV Offline & Token Stream Portal Kedaluwarsa:**
   - Saat kamera berstatus `Offline`, sistem sebelumnya hanya mengecek status tanpa mekanisme **perbaikan otomatis** (normalisasi URL, uji protokol `https`/`http`, promosi jalur `backup_urls` yang hidup, atau tarik ulang URL terbaru dari portal sumber).
   - Jadwal otomatis di `routes/console.php` sebelumnya belum memiliki tugas harian pukul **06:00 WIB** dan timezone bawaan masih `UTC` (jika tidak dikunci ke `Asia/Jakarta`, jadwal `06:00` akan jalan jam 13:00 WIB).

> **Catatan Kejujuran Teknis (Technical Reality Check):**
> - Sistem **Auto-Repair** dapat memperbaiki kamera yang error karena format URL salah (YouTube `/watch`, Error 153), jalur utama mati tapi punya `backup_urls` hidup, token/URL portal yang berubah tiap pagi, atau status `Offline` palsu akibat timeout sesaat.
> - Namun, jika kamera CCTV publik milik dinas/pemda memang **sedang mati fisik di lapangan** (listrik padam/server dinas dimatikan), perangkat lunak tidak dapat menyalakannya secara paksa; kamera tersebut akan ditandai `Offline` secara akurat, ditaruh di urutan paling bawah agar tidak mengganggu pantauan, dan dicoba pulihkan lagi secara otomatis pada jadwal berikutnya.
> - Di lingkungan **Windows + XAMPP**, jadwal backend Laravel butuh dipicu oleh **Windows Task Scheduler**. Oleh karena itu, selain Laravel Scheduler dan auto-refresh langsung di web browser pukul **06:00 WIB**, kita juga menyediakan 1 script klik-ganda `aktifkan-refresh-0600.bat` agar jadwal jam 6 pagi di server lokal benar-benar berjalan otomatis.

---

## Rencana Implementasi

### 1. Fix Langsung YouTube Error 153 & URL Embed (`Camera.php`, `camera-card.blade.php`, `dashboard.blade.php`)
- Ubah atribut `referrerpolicy="no-referrer"` pada seluruh `<iframe>` player (Grid Wall, Director Deck, Mode Fokus, dan Pratinjau Pilih CCTV) menjadi `referrerpolicy="strict-origin-when-cross-origin"`.
- Tambahkan normalisasi otomatis di `Camera::getResolvedStreamUrlAttribute()` (dan helper statis `Camera::normalizeEmbedUrl()`) agar URL YouTube berformat `youtube.com/watch?v=ID`, `youtube.com/live/ID`, maupun `youtu.be/ID` otomatis menjadi `https://www.youtube.com/embed/ID?autoplay=1&mute=1&playsinline=1&rel=0`.

### 2. Mesin Auto-Repair CCTV Offline (`CameraRepairService` + Command + API)
- **Service baru `app/Services/CameraRepairService.php`:**
  - Memperbaiki kamera `Offline` (atau 1 kamera tertentu) melalui 4 langkah bertahap:
    1. **Normalisasi & Perbaikan URL:** perbaiki format YouTube embed, bersihkan spasi, dan simpan URL yang diperbaiki ke database.
    2. **Uji Ulang Jalur Utama (`stream_url`):** cek konektivitas (termasuk fallback `http://` ↔ `https://` dan toleransi portal anti-bot seperti `cctvnusantara`/`99apps`). Jika merespons, pulihkan ke `Online`.
    3. **Auto-Failover Permanen ke `backup_urls`:** jika jalur utama mati namun salah satu jalur cadangan hidup, promosikan jalur cadangan tersebut menjadi `stream_url` utama (simpan URL lama di `backup_urls`) dan ubah status menjadi `Online`.
    4. **Opsi Refresh Portal Web (`--sync`):** tarik ulang daftar stream terbaru dari seluruh portal web (`CctvSourceSyncService::syncAll()`) untuk memperbarui URL/token kamera yang berubah, lalu uji ulang kamera yang masih `Offline`.
  - Reset cache `cctv:kpi_summary` dan catat ringkasan hasil perbaikan terakhir ke cache (`cctv:last_repair_summary`).
- **Artisan Command baru `app/Console/Commands/RepairOfflineCamerasCommand.php` (`php artisan cctv:repair-offline`):**
  - Mendukung opsi `--limit=100`, `--sync` (tarik ulang sumber portal web terlebih dahulu), dan `--all-youtube` (perbaiki seluruh URL YouTube di database).
- **Endpoint API Admin (`routes/web.php` & `CameraController.php`):**
  - `POST /api/cameras/repair-offline` — memperbaiki batch kamera offline (bisa juga dikirim `camera_id` untuk memperbaiki 1 kamera spesifik, atau `sync: true` untuk sekaligus refresh sumber web).

### 3. Refresh Otomatis Setiap Jam 06:00 Pagi WIB (Server + Web Browser + Windows Task)
- **Laravel Scheduler (`routes/console.php`):**
  - Daftarkan jadwal harian tepat **06:00 WIB**:
    `Schedule::command('cctv:repair-offline --sync --limit=200')->dailyAt('06:00')->timezone('Asia/Jakarta')->withoutOverlapping();`
- **Auto-Refresh Web Browser Pukul 06:00 WIB (`resources/views/dashboard.blade.php`):**
  - Pada loop jam dashboard (`updateClock()`), deteksi pergantian hari tepat pukul **06:00 WIB** (sekali per tanggal, dicatat di `localStorage` agar tidak loop):
    - Menampilkan notifikasi toast bahwa refresh harian 06:00 WIB berjalan,
    - Jika login sebagai Admin, memanggil `/api/cameras/repair-offline` (dengan refresh sumber), lalu me-reload halaman secara bersih agar memori stream HLS browser kembali segar untuk pantauan 24 jam.
    - Jika login sebagai Viewer / TV Wall 24H, otomatis me-reload halaman bersih pukul 06:00 WIB agar data kamera terbaru & stream kembali segar.
- **Tombol UI `Perbaiki Offline`:**
  - Tambahkan tombol **`Perbaiki Offline`** di Left Command Rail & Mobile Drawer (khusus Admin) serta tombol **`Perbaiki Kamera Ini`** pada overlay kartu kamera yang berstatus Offline.
- **Installer Jadwal Windows (`scripts/setup-daily-refresh-0600.ps1` + `aktifkan-refresh-0600.bat`):**
  - Script 1-klik untuk mendaftarkan tugas harian jam **06:00 pagi** di Windows Task Scheduler agar menjalankan `php artisan cctv:repair-offline --sync --limit=200` otomatis bahkan jika browser tidak dibuka.

---

## File yang Akan Diubah / Ditambahkan
- `app/Models/Camera.php`
- `app/Services/CameraRepairService.php` *(baru)*
- `app/Console/Commands/RepairOfflineCamerasCommand.php` *(baru)*
- `app/Http/Controllers/CameraController.php`
- `routes/web.php`
- `routes/console.php`
- `resources/views/components/camera-card.blade.php`
- `resources/views/dashboard.blade.php`
- `scripts/setup-daily-refresh-0600.ps1` *(baru)*
- `aktifkan-refresh-0600.bat` *(baru)*
- `tests/Feature/CctvCommandCenterTest.php`

## Verifikasi
- Tambah pengujian PHPUnit untuk normalisasi YouTube Embed (anti Error 153 / `/watch`), auto-repair promosi `backup_urls` yang hidup, endpoint `POST /api/cameras/repair-offline` (Admin bisa, Viewer 403), dan command `php artisan cctv:repair-offline`.
- Jalankan `php artisan cctv:repair-offline --all-youtube` pada DB lokal, `vendor/bin/pint --dirty`, `php artisan view:cache`, validasi JS syntax, dan full `php artisan test --compact`.
