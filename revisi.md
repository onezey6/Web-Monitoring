# Rencana Revisi: Halaman Login "Dual Sentinel Eye (2 Mata)" + Background Bergantian (BG 1 ↔ BG 3)

## 1. Tujuan
Memperbarui halaman `/login` (`resources/views/auth/login.blade.php`) menjadi:
1. **Animasi Dual Sentinel Eye (2 Mata):** Sepasang mata sensor optik Cyan–Emerald dengan vektor lirikan independen mengikuti kursor mouse, kedip alami bersamaan, kedua kelopak menutup rapat saat mengetik sandi (mode privasi), dan **mata kanan mengintip separuh** saat tombol lihat sandi ditekan.
2. **Background Animasi Otomatis Bergantian (BG 1 ↔ BG 3):**
   - **Layer BG 1 (Jaringan Node Radar):** Canvas *surveillance node mesh* yang bergerak & terhubung otomatis + gelombang sonar melingkar.
   - **Layer BG 3 (Orbital HUD + Matrix):** Canvas hujan data telemetri vertikal + cincin orbit HUD berputar.
   - Keduanya otomatis **bergantian halus (*cross-fade* 1 detik) setiap 8 detik**, disertai tombol indikator kecil di pojok atas agar pengguna juga bisa mengganti manual kapan saja, tetap ringan 60fps dan mendukung Dark/Light Mode.

## 2. Berkas yang Akan Diubah
- **`resources/views/auth/login.blade.php`** (tanpa menyentuh backend autentikasi, CSRF, maupun rate limiter).

## 3. Verifikasi
- Menjalankan `php artisan view:cache`, full `php artisan test`, sinkronisasi ke `prd.md`, membersihkan `revisi.md`, lalu **Commit & Push** otomatis ke GitHub (`origin/main`).
