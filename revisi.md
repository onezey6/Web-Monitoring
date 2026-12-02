# Rencana Revisi: Integrasi Penuh "CCTV Pilihan" di Aksi Cepat & Semua Mode Tampilan

## Tujuan
Saat operator memilih kamera di mode **`PILIH CCTV` (Aksi Cepat Pilih Kamera CCTV)**, semua kamera yang sudah dipilih tersebut bisa **langsung tampil serentak** melalui satu tombol/filter **`CCTV Pilihan`** di seluruh fitur tampilan (**Grid Wall**, **Director Deck**, **Peta Radar**, **Command Center**, dan **TV Wall 24H**) maupun langsung di dalam mode **`PILIH CCTV`** sendiri.

---

## Rencana Perubahan

### 1. Backend (`AuthController.php`, `CameraController.php`)
- **Naikkan batas pilihan menjadi 32 kamera** (`selected_camera_ids` max `32` pada `POST /preferences` dan `GET /api/cameras?ids=...`) agar operator dapat menggabungkan beberapa sektor sekaligus tanpa mentok di 16.
- **Dukungan `ids=...` pada `GET /api/cameras/map-points`:** Peta Radar dapat langsung mem-plot khusus kamera-kamera dari `CCTV Pilihan`.

### 2. Filter & Tab Aksi Cepat **`CCTV Pilihan`** di Seluruh Dashboard (`dashboard.blade.php`)
- **Tab Kategori Atas:** Tambahkan **`CCTV Pilihan (N)`** di bar kategori (`Semua | CCTV Publik | CCTV Kantor | Favorit | CCTV Pilihan (N) | Sekitar Monas | Sekitar DPR MPR | Thamrin`).
- **Bar `SEKTOR CEPAT` & Left Command Rail:** Tambahkan tombol cepat **`CCTV Pilihan (N)`** di posisi terdepan.
- **Tampil Otomatis di Semua Mode:** Saat filter **`CCTV Pilihan`** aktif:
  - **`GRID`:** Langsung menampilkan **semua** kamera yang dipilih sekaligus (lintas sektor/daerah).
  - **`DIRECTOR`:** Program Monitor & Filmstrip langsung memuat kamera pilihan (mendukung **Auto-Patrol** khusus kamera pilihan).
  - **`PETA RADAR`:** Langsung mem-plot titik GPS kamera pilihan saja.
  - **`COMMAND CENTER` & `TV WALL 24H`:** Langsung menampilkan layar penuh kamera pilihan dengan grid adaptif.

### 3. Peningkatan Mode **`PILIH CCTV` (Aksi Cepat Pilih Kamera CCTV)**
- **Aksi Cepat Pilih Massal per Filter/Sektor:**
  - Tombol **`+ Pilih Semua Online (Filter Ini)`** dan **`+ Pilih Halaman Ini`** agar bisa langsung memasukkan banyak kamera dari sektor yang dipilih (misal Sekitar Monas / DPR MPR / Thamrin / CCTV Kantor) dalam 1 klik.
- **Tampil Langsung Semua Kamera Pilihan:**
  - Tambahkan tombol sakelar langsung di dalam panel **`PILIH CCTV`**:
    - **`Tampil di Grid (N)`** → langsung buka semua kamera terpilih di Grid Wall (`category = 'Pilihan'`).
    - **`Tampil di Director (N)`** → langsung buka semua kamera terpilih di Director Deck + Filmstrip.
    - **`Tampilkan di Command Center (N)`** → langsung masuk layar penuh Command Center.
    - **`Tampilkan di TV Wall 24H`** → langsung masuk mode TV Wall 24 Jam.
  - Tambahkan tombol **`Pratinjau Grid Pilihan`** agar operator bisa langsung melihat **semua kamera pilihan tampil live sekaligus** tanpa harus keluar dari alur `PILIH CCTV`.

---

## File yang Akan Diubah
- `app/Http/Controllers/AuthController.php`
- `app/Http/Controllers/CameraController.php`
- `resources/views/dashboard.blade.php`
- `tests/Feature/CctvCommandCenterTest.php`

## Verifikasi
- Tambah pengujian PHPUnit untuk batas 32 kamera pilihan dan filter `GET /api/cameras/map-points?ids=...`.
- Jalankan `vendor/bin/pint --dirty`, `php artisan view:cache`, validasi JS syntax, dan full `php artisan test --compact`.
