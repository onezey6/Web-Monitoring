# Rencana Implementasi 4 Fitur Operasional Ruang Kontrol (Tanpa Telegram)

## 1. Skrining Otomatis Terjadwal Sektor Prioritas (`cctv:check-health --priority`)
- Tambahkan opsi `--priority` pada `app/Console/Commands/CheckCameraHealthCommand.php` untuk mengecek seluruh kamera di sektor **Sekitar Monas**, **Sekitar DPR MPR**, **Thamrin**, dan kamera **Favorit (`is_pinned`)** secara bertahap per 20 kamera + mereset cache `cctv:kpi_summary`.
- Daftarkan jadwal otomatis tiap **30 menit** di `routes/console.php` (`Schedule::command('cctv:check-health --priority')->everyThirtyMinutes()->withoutOverlapping()`).

## 2. Rekam Klip Video Cepat (15 Detik) di Director Deck
- Tambahkan tombol **`● Rekam 15s`** (dengan penghitung mundur `REC 15s...` dan bisa dihentikan lebih cepat jika diklik lagi) di sebelah tombol `Snapshot` pada **Director Deck** (`resources/views/dashboard.blade.php`).
- Menggunakan HTML5 `video.captureStream()` + `MediaRecorder` langsung di browser dan otomatis mengunduh file `.webm` ke PC operator tanpa membebani penyimpanan server.

## 3. Multi-User & Hak Akses (`admin` vs `viewer`)
- **Migration & Model:** Tambahkan kolom `role` (`string`, default `'admin'`) pada tabel `users`, serta method `User::isAdmin(): bool`.
- **Seeder (`AdminSeeder.php` & `config/cctv.php`):** Pastikan akun `zey` berstatus `admin`, dan sediakan akun siap pakai **`viewer` / `viewer123`** (`role = 'viewer'`).
- **Proteksi API & Manajemen User:**
  - Proteksi seluruh endpoint mutasi (`store`, `update`, `destroy`, `toggleStatus`, `togglePin`, `sync`, `bulkImport`, manajemen user) agar `viewer` mendapat `403 Forbidden`.
  - Tambahkan endpoint Admin `GET /api/users`, `POST /api/users`, `DELETE /api/users/{user}` dan modal **Kelola Akun (`Admin` / `Viewer`)** di header khusus untuk `Admin`.
  - Sembunyikan tombol Tambah/Edit/Hapus/Import/Sync pada tampilan `Viewer` (tetap bisa memantau semua sektor, Director Deck, Auto-Patrol, Peta Radar, Snapshot, Rekam Klip, & TV Wall).

## 4. Mode TV Wall / Kiosk 24 Jam + Running Text Insiden
- Tambahkan endpoint `GET /api/incidents/recent` di `CameraController.php` untuk mengambil daftar insiden terbaru lintas kamera.
- Tambahkan **Mode TV Kiosk 24 Jam (`kioskMode` / `?mode=kiosk`)** beserta tombol **`TV Wall 24H`**:
  - Layar penuh 100% grid video tanpa gangguan navigasi, dengan panel jam digital + status online mengambang di kanan atas.
  - **Bottom Running Text (News Ticker)** berjalan mulus menampilkan catatan insiden terbaru (atau status operasional hijau jika tidak ada insiden kritis) yang diperbarui otomatis tiap 60 detik.
  - Auto-recover otomatis saat koneksi pulih.

## Verifikasi
- Jalankan migrasi & seeder lokal, `php artisan view:cache`, tambah pengujian lengkap ke `tests/Feature/CctvCommandCenterTest.php` (RBAC Admin vs Viewer, User Management, Priority Health Check, Recent Incidents), dan push ke GitHub via `scripts/auto-push.ps1`.
