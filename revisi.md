# Rencana Revisi: Pemasangan Logo Opsi 7 (Tactical Shield Drone + CCTV) ke Favicon Tab Browser & Halaman Web

## 1. Tujuan
Mengubah ikon bola dunia standar browser di tab (`SYSTEM LOCKED // MONITORBOS...`) menjadi **Logo Nomor 7 (Tactical Shield: Drone + CCTV)** yang tajam, serta memasang aset logo resmi yang seragam di seluruh antarmuka web **MONITORBOS**.

---

## 2. Rencana Implementasi

### A. Aset Logo & Favicon Resmi dari Opsi 7 (`public/`)
1. **`public/images/monitorbos-emblem.svg`:** Versi emblem perisai heksagonal murni (latar transparan, cropped rapi tanpa teks kecil) untuk dipakai di navbar, halaman Login, dan header laporan cetak A4.
2. **`public/images/monitorbos-logo.svg`:** Versi lengkap (emblem + wordmark `MONITORBOS // CCTV & DRONE COMMAND`, latar transparan) untuk kebutuhan branding/cetak.
3. **Paket Favicon Multi-Browser (`public/`):**
   - `public/favicon.svg` — Favicon vector SVG tajam (otomatis jernih di Chrome, Edge, Firefox modern).
   - `public/favicon-32x32.png` & `public/favicon-192x192.png` — Render PNG resolusi presisi untuk browser & PWA/bookmark.
   - `public/apple-touch-icon.png` (`180×180`) — Ikon saat disimpan ke layar utama HP (iOS/Android).
   - `public/favicon.ico` — Multi-size ICO (`16×16`, `32×32`, `48×48`) sebagai fallback klasik Chrome/Edge/Windows agar 100% langsung mengganti ikon bola dunia lama.

### B. Pemasangan di Layout & Halaman Web (`resources/views/`)
1. **`resources/views/layouts/app.blade.php`:** Pasang tag `<link rel="icon">` (`.svg`, `.png`, `.ico`, & `apple-touch-icon`) dengan cache-buster `?v=7` di dalam `<head>` agar otomatis tampil di tab browser seluruh halaman (**Login, Dashboard CCTV, Live Drone, Simulator, TV Wall, & Share Link**).
2. **`resources/views/drone/report-print.blade.php`:** Pasang `<link rel="icon">` yang sama + emblem Opsi 7 di kop laporan cetak A4.
3. **`resources/views/auth/login.blade.php`:** Tampilkan emblem **Logo Nomor 7** di samping judul `MONITORBOS COMMAND CENTER`.
4. **`resources/views/dashboard.blade.php` & `resources/views/drone/index.blade.php`:** Pasang emblem **Logo Nomor 7** di kiri atas navbar utama agar identitas merek seragam di seluruh command center.

---

## 3. Verifikasi
- Pastikan seluruh file favicon (`favicon.svg`, `favicon.ico`, `favicon-32x32.png`, `apple-touch-icon.png`) dan `public/images/monitorbos-emblem.svg` valid & ter-render tajam (cek visual hasil render PNG).
- `php artisan view:cache`
- `php artisan test --compact` (pastikan semua test eksisting tetap lulus 100%).
