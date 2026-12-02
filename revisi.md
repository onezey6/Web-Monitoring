# Rencana Revisi: Perbaikan Akun Viewer & Mode Aksi Cepat Pilih CCTV untuk Command Center

## Analisis Akar Masalah

### 1. Kendala Pembuatan & Login Akun Viewer
Berdasarkan pemeriksaan langsung pada database `database/database.sqlite`, `AuthController.php`, `UserManagementController.php`, `User.php`, `auth/login.blade.php`, dan `dashboard.blade.php`, ditemukan beberapa akar masalah:
1. **Ketidaksinkronan Kolom `username` & Pencarian Login:**
   - Tabel `users` memiliki kolom `username` (berindeks `UNIQUE`), namun `UserManagementController::store()` tidak mengisinya dan `AuthController::login()` hanya mencari `LOWER(email)` atau `LOWER(name)` dengan `->first()` (tidak memeriksa `username` dan tidak memeriksa kandidat lain jika ada nama/username yang sama).
2. **Validasi, Pembuatan, & Umpan Balik Modal Kelola Akun Kurang Informatif:**
   - Di database lokal saat ini hanya ada 3 akun (`Command Center Admin`, `zey`, dan `viewer` bawaan seeder dengan sandi default `viewer123`). Jika Admin mencoba membuat username `viewer` lagi atau terkena error validasi, **modal Kelola Akun tidak menampilkan kotak pesan error/sukses di dalam modal** (hanya toast singkat di pojok bawah).
   - Belum ada fitur **Reset Password / Edit Role** untuk akun yang sudah ada, belum ada **ringkasan kredensial (Username + Password + tombol Salin)** setelah akun berhasil dibuat, dan input username dengan format email/karakter khusus berpotensi menghasilkan slug email yang tidak rapi.
   - `email_verified_at` belum masuk ke atribut `#[Fillable]` di `User.php` sehingga selalu tersimpan `NULL` pada akun baru.
3. **Penanganan Error Login & Label UI (`auth/login.blade.php`):**
   - Form login AJAX hanya membaca `data.errors.email[0]` sehingga error validasi pada `password` atau status `419` (CSRF kedaluwarsa) tertutupi pesan generik.
   - Teks label & error login masih hanya menyebut `"Admin"`, membingungkan saat login memakai akun `Viewer`.
4. **Temuan Lintas-Modul (RBAC Viewer di Dashboard):**
   - Beberapa tombol khusus Admin masih muncul pada sesi Viewer dan memicu error `403 Forbidden` jika diklik: tombol **Tambah** di header mobile, **Sematkan / Set Offline / Form Insiden** di Mode Fokus, **Form Catat Insiden** di modal insiden, dan **Set Offline/Online** pada kartu kamera.

> **Catatan Sinkronisasi Multi-PC:** Karena `database/database.sqlite` tidak ikut disinkronkan ke GitHub (hanya `cameras_snapshot.json.gz`), akun yang dibuat di PC A tidak otomatis muncul di PC B. Setelah perbaikan ini, akun Viewer bisa dibuat, direset password-nya, dan langsung dites login dengan mudah di masing-masing perangkat.

---

### 2. Kebutuhan Fitur Baru: Mode Aksi Cepat Pilih CCTV untuk Command Center
Saat ini Mode **Command Center** hanya menampilkan kamera berdasarkan halaman filter aktif (16 kamera teratas dari 1 sektor/filter), sehingga operator belum bisa memilih sendiri kamera-kamera tertentu lintas sektor/wilayah untuk dipantau bersama di Command Center.

---

## Rencana Implementasi

### Bagian A — Perbaikan Menyeluruh Pembuatan & Login Akun Viewer
1. **Model & Controller (`app/Models/User.php`, `app/Http/Controllers/UserManagementController.php`):**
   - Lengkapi `#[Fillable(['name', 'username', 'email', 'password', 'role', 'email_verified_at'])]` pada `User.php`.
   - Perkuat `UserManagementController::store()`:
     - Normalisasi username/nama, cek duplikasi pada `name`, `username`, dan `email` secara case-insensitive dengan pesan error bahasa Indonesia yang jelas.
     - Simpan kolom `username` (jika kolom tersedia di tabel) secara aman dan pastikan generator email fallback tetap valid meski nama berisi simbol/angka.
     - Gunakan cast `'hashed'` milik model `User` secara bersih (tanpa double-hash) serta trim aman bila diperlukan.
   - Tambahkan endpoint **`PUT /api/users/{user}` (`UserManagementController::update`)** agar Admin dapat **mengubah Role (`admin`/`viewer`) atau Reset Password** akun yang sudah ada langsung dari modal Kelola Akun (termasuk akun `viewer` bawaan).
2. **Autentikasi (`app/Http/Controllers/AuthController.php`, `resources/views/auth/login.blade.php`):**
   - Perbarui pencarian akun di `AuthController::login()` agar mencocokkan `LOWER(email)`, `LOWER(name)`, dan `LOWER(username)` (jika kolom ada), serta memverifikasi password terhadap seluruh kandidat yang cocok agar tidak salah pilih baris.
   - Perbarui teks label & pesan error menjadi ramah **Admin & Viewer** (`Username / Email (Admin / Viewer)`).
   - Perbaiki penanganan error AJAX di `auth/login.blade.php` agar menampilkan pesan error spesifik (`password`, `email`, `419` sesi kedaluwarsa -> auto-reload).
3. **UI Modal Kelola Akun & Penyelarasan RBAC Viewer (`resources/views/dashboard.blade.php`, `resources/views/components/camera-card.blade.php`):**
   - Tambahkan kotak notifikasi **Error & Sukses + Kartu Kredensial Siap Salin** langsung di dalam modal Kelola Akun saat akun Viewer/Admin selesai dibuat.
   - Tambahkan tombol **Reset Password / Ubah Role** per baris akun di daftar Kelola Akun.
   - Sembunyikan seluruh tombol mutasi khusus Admin dari sesi Viewer (header mobile, kartu kamera, Mode Fokus, dan form tambah insiden) agar Viewer bebas dari error `403`.

---

### Bagian B — Mode Aksi Cepat Pilih CCTV (`PILIH CCTV`) untuk Command Center
1. **Database & Preferensi Akun (Non-Destruktif):**
   - Migrasi baru: tambah kolom JSON nullable `selected_camera_ids` pada tabel `user_preferences`.
   - Perbarui `app/Models/UserPreference.php` (fillable + cast `array`) dan `AuthController::updatePreferences()` agar dapat menyimpan hingga **16 ID kamera pilihan** per akun (berfungsi untuk **Admin maupun Viewer**).
2. **Backend API (`app/Http/Controllers/CameraController.php`):**
   - Perbarui `GET /api/cameras` agar mendukung parameter `ids=1,5,12,...` untuk mengambil tepat kamera-kamera pilihan lintas wilayah/portal sekaligus mempertahankan urutan pilihan operator.
   - Kirim `initialSelectedCameraIds` dari `CameraController::dashboard()` ke Blade.
3. **Antarmuka Mode `PILIH CCTV` & Aksi Cepat (`resources/views/dashboard.blade.php`, `resources/views/components/camera-card.blade.php`):**
   - **Tab Mode Baru `PILIH CCTV`** di bilah Mode Switcher utama (`DIRECTOR` | `GRID` | `PETA RADAR` | **`PILIH CCTV`**), Left Command Rail, dan Mobile Drawer.
   - **Layar Aksi Cepat Pilih Kamera (`viewMode === 'selector'`):**
     - Katalog kartu/daftar kamera super ringan (tidak memutar 16 stream serentak sehingga sangat cepat), mendukung **Search, Filter Sektor Cepat, Wilayah, Portal, dan Status Online** langsung dari backend.
     - Setiap kamera memiliki tombol 1-klik **`+ Pilih`** / **`✓ Terpilih`** serta tombol **`Pratinjau`** untuk mengecek live video kamera secara cepat di mini preview sebelum dimasukkan ke Command Center.
     - **Panel Antrean Pantauan Command Center (`N / 16 Terpilih`):** menampilkan urutan kamera pilihan lintas sektor, tombol naik/turun urutan, hapus satuan, kosongkan semua, dan 2 tombol peluncur utama:
       - **`Tampilkan di Command Center (N Kamera)`** -> langsung membuka Command Center layar penuh dengan grid adaptif (`1×1` s.d. `4×4`) yang **hanya menampilkan kamera pilihan**.
       - **`Tampilkan di TV Wall 24H`** -> langsung membuka TV Wall Kiosk 24 Jam dengan kamera pilihan.
   - **Aksi Cepat 1-Klik di Semua Mode Lain:**
     - Tambahkan tombol cepat **`+ Command` / `✓ Terpilih`** pada kartu kamera di **Grid Wall**, toolbar **Director Deck**, kartu **Filmstrip**, dan popup **Peta Radar**, ditambah **Floating Bar** ringkas saat ada kamera terpilih agar operator bisa langsung klik **"Buka Command Center (N)"** dari mana saja.
   - **Kontrol di Dalam Mode Command Center:**
     - Tambahkan tombol sakelar cepat **`Pantauan Pilihan (N)` / `Semua Sektor`** dan tombol **`Ubah Pilihan CCTV`** pada top bar Command Center agar operator dapat mengganti kamera pilihan tanpa repot.

---

## File yang Akan Diubah / Ditambahkan
- `database/migrations/2026_12_02_080000_add_selected_camera_ids_to_user_preferences_table.php` *(baru, non-destruktif)*
- `app/Models/User.php`
- `app/Models/UserPreference.php`
- `app/Http/Controllers/UserManagementController.php`
- `app/Http/Controllers/AuthController.php`
- `app/Http/Controllers/CameraController.php`
- `routes/web.php`
- `resources/views/auth/login.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/components/camera-card.blade.php`
- `tests/Feature/CctvCommandCenterTest.php`

## Rencana Verifikasi
- Jalankan migrasi database lokal (`php artisan migrate`).
- Tambah pengujian otomatis PHPUnit untuk:
  1. Pembuatan akun Viewer lewat `POST /api/users` lalu langsung **login nyata (`POST /login`)** dan mengakses dashboard & API kamera.
  2. Reset password & ubah role via `PUT /api/users/{user}`, serta login menggunakan `username`, `name`, maupun `email`.
  3. Penyimpanan `selected_camera_ids` di `/preferences` (oleh Admin dan Viewer) serta filter `GET /api/cameras?ids=...` yang menjaga urutan pilihan.
- Jalankan `php artisan view:cache` dan full suite `php artisan test`.
