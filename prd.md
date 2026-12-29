# PRD — CCTV Command Center

---
## ZONA ATAS: SPESIFIKASI KEBUTUHAN PRODUK (BLUEPRINT AWAL)

### 1. Nama Projek & Problem Statement
- **Nama Aplikasi:** CCTV Command Center
- **Masalah yang Diselesaikan:** Memantau berbagai titik CCTV Publik (dari 5 portal berbeda) dan CCTV Pribadi Kantor (RTSP/WebRTC/MJPEG) dalam satu pusat kendali terpadu (*single dashboard*) tanpa tampilan halaman portal eksternal yang penuh iklan/sidebar, bebas duplikasi kamera antar-portal, aman di balik login Admin, serta mendukung failover sumber cadangan dan stream proxy.

### 2. Peran Pengguna
- **Admin (Single Role / Eksklusif):**
  - Wajib login untuk mengakses seluruh halaman, daftar kamera, sinkronisasi, proxy stream, dan API JSON.
  - Tidak ada registrasi publik (`/register` dinonaktifkan).
  - Akun Admin awal dibuat melalui `AdminSeeder` dengan kredensial dari `.env`.

### 3. Arsitektur & Lingkungan Kerja
- **Backend:** Laravel 11/12 (PHP 8.2+, terdeteksi PHP 8.5.12 di `C:\xampp\php\php.exe`), Eloquent ORM, `Http::` client, Queue/Job (`SyncCctvSourcesJob`), `FormRequest`, `DB::transaction()`.
- **Database:** MySQL (XAMPP) atau SQLite — menggunakan migration non-destruktif & idempoten.
- **Frontend:** Laravel Blade + Tailwind CSS + Alpine.js + HLS.js (`.m3u8`) + Universal Player (Iframe clean player, MJPEG auto-refresh, HTML5 `<video>`, WebRTC).
- **Struktur Modular:**
  - `app/Http/Controllers/`: `AuthController`, `CameraController`, `SyncController`, `StreamProxyController`
  - `app/Http/Requests/`: `LoginRequest`, `StoreCameraRequest`, `UpdateCameraRequest`, `BulkImportCameraRequest`
  - `app/Services/`: `CameraCodeService`, `CameraDeduplicationService`, `StreamProxyService`, `CctvSourceSyncService`
  - `app/Services/CctvAdapters/`: `CctvAdapterInterface`, `RtrwSiteAdapter`, `JakCctvAdapter`, `MatanyaBatamAdapter`, `CctvNusantaraAdapter`, `TrafikLiveAdapter`, `GenericAdapter`
  - `app/Jobs/`: `SyncCctvSourcesJob`
  - `app/Console/Commands/`: `SyncCctvSourcesCommand` (`php artisan cctv:sync-sources`)
  - `config/cctv.php` & `go2rtc.yaml` (contoh konfigurasi bridge RTSP kantor)

### 4. Alur Kerja Aplikasi
1. **Autentikasi:** Pengguna membuka aplikasi -> diarahkan ke `/login` (Cyber Tactical HUD, lencana `SYSTEM LOCKED // AUTH REQUIRED`, toggle password, toggle Dark/Light Mode, rate limit 5 percobaan/menit, Bcrypt, CSRF).
2. **Dashboard Monitoring:** Setelah login, Admin melihat Bento Grid KPI 4 kolom sejajar (Total Kamera Unik, Online, Offline, Duplikat Tersaring), filter tab (`Semua`, `CCTV Publik`, `CCTV Kantor`), filter Portal/Wilayah, Search Bar AJAX + pagination/lazy loading, dan pengalih Grid (`1x1`, `2x2`, `3x3`).
3. **Pemutaran Video & Auto-Failover:**
   - Auto-detect player berdasarkan tipe (`HLS` -> HLS.js, `MJPEG` -> auto-refresh image, `RTSP_BRIDGE` -> mapping ke `GO2RTC_BASE_URL`, `MP4` -> HTML5 video, `Embed`/`WebRTC` -> clean `<iframe>`).
   - Jika stream utama gagal (error/CORS/Mixed Content), otomatis mencoba proxy (`/proxy/stream/{camera}`) atau berpindah ke `backup_urls` berikutnya (**Auto-Failover**), serta menyediakan tombol "Ganti Sumber Cadangan".
4. **Input Universal & Bulk Import:**
   - Modal Tambah/Edit Kamera menerima semua format valid (HLS, MP4/WebM, MJPEG, WebRTC, URL Embed, raw `<iframe>` yang otomatis diekstrak `src`-nya secara aman, dan `rtsp://`), hanya memblokir payload XSS (`javascript:`, `data:text/html`).
   - Modal Import Cepat JSON / Bulk URL untuk input massal apabila portal sumber membatasi akses/Cloudflare.
5. **Sinkronisasi & Deduplikasi 3 Lapis:**
   - Dijalankan via `php artisan cctv:sync-sources` atau tombol "Sinkronkan Sumber CCTV" (AJAX + Queue).
   - Setiap kamera baru/sinkronisasi melewati `CameraDeduplicationService` (Normalisasi URL -> Fuzzy Match nama >= 85% di region sama -> Jarak GPS Haversine < 50m). Jika duplikat, URL digabung ke `backup_urls` kamera eksisting.

### 5. Desain Basis Data
- **Tabel `cameras`:**
  - `id` (BigIncrements)
  - `camera_code` (String, Unique, format `CAM-YYYYMM-XXX`)
  - `fingerprint` (String, Unique/Indexed)
  - `name` (String, max 150)
  - `normalized_name` (String, Indexed)
  - `category` (Enum: `Publik`, `Kantor`)
  - `region` (String, Nullable)
  - `source_portal` (String)
  - `stream_type` (String: `HLS`, `Embed`, `MJPEG`, `WebRTC`, `MP4`, `RTSP_BRIDGE`, `Custom`)
  - `stream_url` (Text)
  - `backup_urls` (JSON, Nullable — array `{source_portal, stream_type, stream_url}`)
  - `use_proxy` (Boolean, default `false`)
  - `latitude` (Decimal 10,7, Nullable)
  - `longitude` (Decimal 10,7, Nullable)
  - `location` (String, max 200)
  - `status` (Enum: `Online`, `Offline`, default `Online`)
  - `last_checked_at` (Timestamp, Nullable)
  - `timestamps`
- **Tabel `user_preferences`:**
  - `id`, `user_id` (ForeignId `cascadeOnDelete`), `active_theme` (`dark`/`light`, default `dark`), `default_grid` (`1x1`/`2x2`/`3x3`, default `2x2`), `timestamps`

### 6. Aturan Validasi & Logika Khusus
- **`CameraCodeService`:** `CAM-YYYYMM-XXX` menggunakan `MAX + 1` pada bulan berjalan di dalam `DB::transaction()` + `lockForUpdate()`.
- **`StreamProxyService`:** Wajib `auth`, validasi bahwa URL target berasal dari tabel `cameras` (`stream_url` atau `backup_urls`) untuk mencegah SSRF ke jaringan internal sembarangan, meneruskan playlist `.m3u8` (rewriting segment URL agar juga melewati proxy jika relatif/lintas origin) & segmen `.ts` dengan header CORS bersih.
- **Anti-XSS Input:** Ekstraksi aman atribut `src` dari tag `<iframe>`, tolak skema `javascript:` dan `data:text/html`.
- **UI Anti-Freeze & Caching:** Client-side caching di Alpine.js, Optimistic UI, `preventDefault()` + failure handler pada seluruh form/tombol, tanpa `alert()`/`confirm()`.

### 7. Rencana Antarmuka (Cyber Tactical HUD + Dual Theme)
- Tipografi: `Space Grotesk` & `JetBrains Mono`.
- Dark Mode (default): `#05080F` grid obsidian, frosted glass, aksen Cyan `#00F0FF`, Emerald `#10B981`, Crimson `#EF4444`, braket sudut HUD, efek TV Static saat offline.
- Light Mode: `#F1F5F9` / `#FFFFFF` kontras tajam, persist ke `user_preferences` & `localStorage`.
- Mobile-First: Navbar ringkas + overflow drawer di mobile, Bento Grid KPI 4 kolom sejajar, ikon SVG inline minimalis (tanpa emoji berlebihan).

### 8. Kriteria Pengujian
- Login rate limiting (5x/menit), blokir akses tanpa login ke semua rute & API, tidak ada rute `/register`.
- Penomoran `CAM-YYYYMM-XXX` berurutan tanpa tabrakan.
- Deduplikasi 3 lapis menggabungkan kamera duplikat ke `backup_urls` dan menampilkan log ringkasan.
- Universal input menerima HLS, MJPEG, MP4, WebRTC, `<iframe>` mentah, dan `rtsp://`.
- Proxy `/proxy/stream/{camera}` menolak URL luar DB dan meneruskan stream dengan aman.

---
## ZONA BAWAH: MASTER CONTEXT & LOGIKA SISTEM TERKINI (LIVING CONTEXT)
- **Status Arsitektur:** Terimplementasi & Terverifikasi (Laravel 13.44 / PHP 8.5.12 + Blade + Tailwind CSS + Alpine.js + HLS.js + Leaflet MarkerCluster).
- **Skema Aktif:** `cameras` (dengan `is_pinned`), `camera_incidents`, `user_preferences` (dengan `custom_presets` & `selected_camera_ids` JSON), `users` (dengan `role`: `admin`/`viewer` & `username`).
- **Aturan Deduplikasi Aktif:** Secara default (`CCTV_MERGE_DISTINCT_URLS=false`), **Layer 1** menyaring URL identik maupun cermin channel lintas-format/lintas-portal (`/embed.html` vs `/index.m3u8`, `go2rtc ?src=`, `baliprov ?id=`, mirror `.stream` Jogja) via `extractCanonicalChannelKey()` agar tidak muncul kartu double (`php artisan cctv:clean-mirrors` mempertahankan stream terbaik `HLS > MP4 > Embed` serta memperbaiki nama generik `Index`/`Playlist`); sedangkan sudut kamera berbeda langsung tampil sebagai kartu mandiri di dashboard (`php artisan cctv:split-backups`).
- **Fitur Command Center:** Left Command Rail (collapsible), Grid Video Wall padat (`1x1`, `2x2`, `3x3`, `4x4`, `5x5`) + pemilih **Tampil/Hal** (`8`–`16` kamera), **Broadcast Director Deck** (`● ON AIR` + Filmstrip + Rekam Klip 15s + **Preset Pantauan Kustom** + **Export Laporan Insiden CSV**), **Mode Aksi Cepat Pilih CCTV (`PILIH CCTV`) & Tab `CCTV Pilihan`** (pemilihan **tanpa batas maksimal** lintas sektor/daerah, tombol aksi cepat `+ Pilih Semua Online (Filter Ini)` / `+ Pilih Semua Sektor` via `POST /api/cameras/select-filtered`, Pratinjau Live ringan, pencarian & pengurutan antrean, penyimpanan persisten per akun di `user_preferences.selected_camera_ids`, filter `category=Pilihan` berpaginasi pada `GET /api/cameras` dan `GET /api/cameras/map-points` agar seluruh kamera terpilih langsung tampil di **Grid Wall**, **Director Deck**, **Peta Radar**, **Command Center**, dan **TV Wall 24H**), **Fokus Ops Workstation** (layar fokus besar + navigasi `Prev`/`Next` & keyboard `←`/`→`/`Esc`, Snapshot PNG, Pin Favorit, Paksa Proxy, Set Status, Fullscreen, daftar Pindah Kamera Cepat, serta Log Insiden langsung di samping video), Peta Radar GPS Interaktif (OpenStreetMap + Dark Mode filter), Auto-Patrol 30s/60s, Cek Kesehatan Stream terjadwal (`cctv:check-health` tiap 15 menit & `--priority` tiap 30 menit), **Auto-Repair CCTV Offline & Refresh Harian 06:00 WIB** (`CameraRepairService`, `cctv:repair-offline`, normalisasi YouTube Embed anti Error 153, `POST /api/cameras/repair-offline`, auto-refresh browser 06:00 WIB, dan `aktifkan-refresh-0600.bat`), Multi-User RBAC (`Admin` & `Viewer` dengan Kelola Akun lengkap + Reset Password/Edit Role), serta Mode Hemat Bandwidth (`IntersectionObserver` + Click-to-Play).
- **Pengujian:** Full PHPUnit Suite **28/28 tests PASSED (212 assertions)** (`CctvCommandCenterTest` + `ExampleTest` + `Unit`).
- **Log Pembaruan:**
  - Grid default `4x4` (`xl:grid-cols-4`, **16 Kamera / Hal** dengan opsi `8`, `12`, `16`) dan rute `/cctv` selesai diterapkan.
  - **Mode Command Center** (`/cctv?mode=command` & tombol header `Command Center`) dengan layout **Adaptive Grid** (`1×1` s.d. `4×4` otomatis sesuai jumlah kamera aktif tanpa slot kosong), **Top Command Telemetry Bar** (tidak menutupi video), full-width workspace (`max-w-[1800px]` di mode normal, `h-screen` penuh di mode command), border status dinamis + badge live berdenyut (`● LIVE`, `⟳ LOADING`, `⚠ GANGGUAN`, `⟳ RECONNECT`), **Auto-Patrol 30s/60s**, dan **Auto-Heal / Auto-Reconnect HLS** selesai diterapkan.
  - **Halaman Login Robot CCTV PTZ (Opsi 4):** Memperbarui `AuthController::showLogin()` (mengirimkan statistik nyata jumlah kamera & portal dari database) dan `resources/views/auth/login.blade.php` dengan layout *Split-Screen* responsif (Dark/Light Mode) serta animasi **Robot CCTV PTZ** interaktif (berputar mengikuti kursor, mendongak menjauh + LED merah saat mengetik password, dan menoleh kembali saat melihat password). Verifikasi: `artisan view:cache` sukses & PHPUnit `14/14 tests PASSED (103 assertions)`.
  - **Dashboard Broadcast Director Deck (Opsi 8) & Optimasi Stream:** Menambahkan mode default baru `director` pada `resources/views/dashboard.blade.php` (**1 Program Monitor Utama `● ON AIR`**, **Panel Director Deck**, dan **Filmstrip Kamera**), memutus render 16 stream Grid di background menggunakan `<template x-if="viewMode === 'grid'">` agar hanya 1 stream aktif yang berjalan saat mode Director/Fokus/Peta, melengkapi invalidasi cache KPI di `CameraController`, dan memasang `connectTimeout(4)` di `StreamProxyService`. Verifikasi: `artisan view:cache` sukses & PHPUnit `15/15 tests PASSED (107 assertions)`.
  - **Paket Keamanan, Sync Anti-Bentrok, Export Insiden CSV & Preset Pantauan:** Memindahkan kredensial hardcoded operator dari `AdminSeeder` ke `.env` (`OPERATOR_*`), memperbaiki `ImportCameraSnapshotCommand` agar anti-bentrok `camera_code`, mendaftarkan jadwal `cctv:check-health` tiap 15 menit di `routes/console.php`, membuat `buka-xampp.bat`, menambahkan fitur **Export Laporan Insiden CSV** (`/api/incidents/export`, UTF-8 BOM + proteksi injeksi formula CSV) & **Preset Pantauan Kustom** (`user_preferences.custom_presets`), serta merapikan `ExampleTest.php`. Verifikasi: Full `php artisan test` **19/19 tests PASSED (119 assertions)**.
  - **Halaman Login Dual Sentinel Eye (2 Mata) & Background Bergantian (BG 1 ↔ BG 3):** Memperbarui `resources/views/auth/login.blade.php` dengan karakter **Dual Sentinel Cyber Eyes** (pelacakan pupil kiri & kanan independen mengikuti kursor, kedipan berkala, kedua mata menutup saat mengetik password, dan mata kanan mengintip saat klik icon lihat password) serta latar belakang animasi layar penuh yang otomatis bergantian (*cross-fade* halus tiap 8 detik + tombol ganti manual) antara **BG 1 (Surveillance Node Mesh + Sonar)** dan **BG 3 (Orbital HUD Rings + Matrix Telemetry Rain)**, lengkap dengan dukungan Dark/Light Mode & `prefers-reduced-motion`. Verifikasi: `artisan view:cache` sukses & Full `php artisan test` **20/20 tests PASSED (122 assertions)**.
  - **Perbaikan Akun Viewer (Create/Edit/Reset Password/Login) & Mode Aksi Cepat Pilih CCTV Tanpa Batas:** Menyelaraskan kolom `username` dan `email_verified_at` pada `User`, menambahkan `PUT /api/users/{user}` untuk reset password/ubah role, memperbaiki pencocokan multi-kandidat `email`/`name`/`username` di `AuthController::login()` & error AJAX `auth/login.blade.php`, merapikan RBAC tombol Admin-only pada sesi Viewer, menambahkan migrasi `user_preferences.selected_camera_ids` **tanpa batas maksimal**, endpoint bulk-select `POST /api/cameras/select-filtered`, filter `category=Pilihan` berpaginasi di `GET /api/cameras` dan `GET /api/cameras/map-points`, tab **`CCTV Pilihan (N)`** di bar Kategori/Sektor Cepat/Director Deck, serta **Mode `PILIH CCTV`** (`viewMode === 'selector'`) untuk langsung menampilkan semua kamera terpilih di Grid Wall, Director Deck, Peta Radar, Command Center, dan TV Wall 24H. Verifikasi: `pint` bersih, `artisan view:cache` sukses, JS syntax OK, dan Full `php artisan test` **26/26 tests PASSED (184 assertions)**.
  - **Fix YouTube Error 153, Sistem Auto-Repair CCTV Offline, & Refresh Otomatis Jam 06:00 WIB:** Mengubah `referrerpolicy` seluruh iframe embed menjadi `strict-origin-when-cross-origin`, menambahkan normalisasi otomatis URL YouTube (`watch`/`live`/`youtu.be` → `/embed/`) di `Camera::normalizeEmbedUrl()`, membangun `CameraRepairService` + command `cctv:repair-offline` + endpoint Admin `POST /api/cameras/repair-offline` (normalisasi URL, uji ulang stream + fallback `http`/`https`, promosi `backup_urls` yang hidup, dan opsi `--sync` refresh sumber portal web), menambahkan tombol **`Fix Offline`** di sidebar/mobile & **`Perbaiki Kamera Ini`** di kartu offline, serta menjadwalkan refresh harian **06:00 WIB** pada `routes/console.php`, auto-refresh web browser di `dashboard.blade.php`, dan installer Windows Task Scheduler (`aktifkan-refresh-0600.bat`). Verifikasi: `cctv:repair-offline --all-youtube` memperbaiki URL DB, `pint` bersih, `schedule:list` terverifikasi `06:00 WIB`, dan Full `php artisan test` **27/27 tests PASSED (198 assertions)**.
  - **Prioritas Otomatis CCTV Nyala di Depan, Offline Paling Akhir, & Deteksi YouTube oEmbed:** Menambahkan verifikasi YouTube `oembed` (`HTTP 200` = `Online`, `401`/`403`/`404` = `Offline`) pada `CameraHealthService` & `CameraRepairService`, mempertahankan URL `embed/live_stream?channel=...` di `Camera::normalizeEmbedUrl()`, memperbarui urutan default `CameraController::index()` agar kamera **terverifikasi nyala (HLS/MP4/RTSP) tampil paling depan**, kamera **Offline selalu di paling akhir** (dan otomatis naik lagi saat pulih `Online`), menambahkan **Auto-Skip** pada Director Deck saat stream gagal putar, serta tombol **`Cari CCTV Nyala`** (untuk Admin & Viewer). Verifikasi: `pint` bersih, `view:cache` & JS syntax OK, skrining lokal YouTube & HLS sukses, dan Full `php artisan test` **28/28 tests PASSED (212 assertions)**.
  - **Simulator Drone 3D Real-HD Multi-Level (Mode Latihan 4 Level + Mode Tempur FPV Kamikaze) 60 FPS & Remote DJI USB Serial:** Memperbaiki driver Web Serial DUML (`public/js/drone-dji-serial.js?v=4`) untuk polling `0x06/0x01` 40Hz (6-ch RM500 & 8-ch Mavic 2/RC-N1, CRC16, abaikan `0xF5`), dan meningkatkan engine 3D (`public/js/drone-fpv-simulator.js?v=6`) + HUD (`resources/views/drone/simulator.blade.php`) dengan `ACESFilmicToneMapping`, `SRGBColorSpace`, refleksi langit `PMREMGenerator`, **GPU Instancing (`THREE.InstancedMesh`)** untuk seluruh hutan, penghapusan `ctx.shadowBlur` & `backdrop-blur-md` + **indikator Live FPS**, shadow `PCFShadowMap` texel-snapped (`Ringan`/`HD`/`Ultra`), Sky Dome + 3 suasana (`Siang`/`Sore`/`Malam`), *exponential stick smoothing*, kamera 3D *spring-damped* + *dynamic FOV*, stabilisasi horizon gimbal 3-axis pada FPV `Mavic GPS`, **Mode Latihan 4 Level Progresif** (**Lv.1 Taman & Hanggar**, **Lv.2 Kota Monas & Sungai**, **Lv.3 Teluk Pantai & Mercusuar**, **Lv.4 Lembah Gunung & Turbin**), serta **Mode Tempur FPV (`combat`)** dengan sakelar `Latihan ↔ Mode Tempur`, serangan **FPV Kamikaze** (`ARMED [F]` + impact / detonasi `[X]` → ledakan bola api 3D, gelombang kejut, asap hitam rongsokan, efek analog `SIGNAL LOST // IMPACT CONFIRMED`, auto-deploy drone baru), **Mavic Tactical Bomb Drop (`[G]`)** dengan reticle `CCIP` saat gimbal menghadap bawah, 12 target mekanis 3D (3 Tank MBT, 2 Truk Radar EW dengan gangguan *static jamming* saat didekati, 2 SAM Launcher, 3 Konvoi Bergerak, 2 Bunker & Depot Amunisi), efek suara ledakan Web Audio, serta progres gelombang (*Wave*). Verifikasi: `node --check` OK, `artisan view:cache` sukses, dan `DroneMonitoringTest` **14/14 tests PASSED (152 assertions)**.
  - **Identitas Resmi Logo MONITORBOS (Opsi 7 — Tactical Shield Drone + CCTV) & Paket Favicon Multi-Browser:** Menyimpan aset vektor resmi (`public/images/monitorbos-emblem.svg`, `public/images/monitorbos-logo.svg`) dan paket favicon lengkap (`public/favicon.svg`, `public/favicon.ico` multi-size 16/32/48px, `public/favicon-32x32.png`, `public/favicon-192x192.png`, `public/apple-touch-icon.png`), memasang tag `<link rel="icon">` (`?v=7`) pada `resources/views/layouts/app.blade.php` & `resources/views/drone/report-print.blade.php` agar ikon tab browser tampil tajam di seluruh halaman, serta memasang emblem perisai di halaman Login (`auth/login.blade.php`), Navbar Dashboard CCTV (`dashboard.blade.php`), Navbar Live Drone (`drone/index.blade.php`), dan kop Laporan Cetak A4 (`drone/report-print.blade.php`). Verifikasi: `artisan view:cache` sukses & Full PHPUnit Suite **57/57 tests PASSED (530 assertions)**.
  - **Fix Total Kedap-Kedip (Flicker) Header & Panel HUD Simulator Drone 3D (`?v=20`):** Menghilangkan seluruh 38 binding `:class="..."`, `transition-colors`, dan `animate-pulse` di HUD `resources/views/drone/simulator.blade.php` menjadi CSS statis berbasis `[data-active="1"]` / `[data-connected="1"]` agar `MutationObserver` Tailwind Play CDN tidak pernah menimpa ulang `<style>` selama terbang; membersihkan properti `contain: layout style paint` & `will-change: transform` pemicu flicker DirectComposition; menambahkan `tabular-nums`; men-throttle update teks DOM `djiSerial` ke 400ms (input stik tetap 40 Hz); serta menghentikan osilasi `renderer.setPixelRatio` di `public/js/drone-fpv-simulator.js?v=20`. Verifikasi: `node --check` OK, `artisan view:cache` sukses, dan `DroneMonitoringTest` **14/14 tests PASSED (164 assertions)**.
