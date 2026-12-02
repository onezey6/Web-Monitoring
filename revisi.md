# Rencana Revisi: Prioritas Otomatis CCTV Nyala di Depan, Yang Mati di Paling Akhir, & Pulih Otomatis Saat Nyala Kembali

## Akar Masalah dari Screenshot
1. **YouTube `Playback on other websites has been disabled` tidak terdeteksi Offline:**
   - Hasil uji langsung terhadap 27 kamera YouTube via endpoint resmi YouTube `oembed` menunjukkan **9 kamera** (`CAM-202611-4987` Basecamp Natas Angin `HTTP 401`, plus 8 kamera lain `HTTP 403/400`) memang diblokir embed-nya oleh pemilik video, sedangkan **18 kamera YouTube lain (`HTTP 200`)** bisa diputar normal.
   - Karena `CameraHealthService` & `CameraRepairService` belum memakai pengecekan YouTube `oembed`, ke-9 kamera yang diblokir tersebut tetap dianggap `Online`.
2. **Urutan Tampilan Masih Berdasarkan `id DESC` (Terbaru Masuk), Bukan Stream Terverifikasi Nyala:**
   - Karena `CAM-202611-4987` (`Embed` YouTube yang diblokir) berada di urutan ID teratas saat kamera DPR di atasnya offline, kamera tersebut selalu muncul sebagai kamera pertama (`ON AIR`) di Director Deck & halaman 1 Grid Wall, menutupi ribuan kamera HLS CCTV asli yang sebenarnya menyala.
3. **Regex Normalisasi YouTube untuk `live_stream?channel=`:**
   - Dua kamera (`CAM-202611-1047` & `1152`) memakai format `youtube-nocookie.com/embed/live_stream?channel=...` yang harus dipertahankan utuh oleh `Camera::normalizeEmbedUrl()`.

---

## Rencana Implementasi

### 1. Verifikasi Nyata YouTube oEmbed & Stream Live (`Camera.php`, `CameraHealthService.php`, `CameraRepairService.php`)
- **Perbaikan `Camera::normalizeEmbedUrl()`:** pertahankan URL `embed/live_stream?channel=...` tanpa merusak parameter `channel`.
- **Cek YouTube oEmbed di `CameraHealthService` & `CameraRepairService`:**
  - Untuk setiap kamera YouTube (`/embed/{VIDEO_ID}`), cek via `https://www.youtube.com/oembed?url=https://www.youtube.com/watch?v={VIDEO_ID}&format=json`:
    - `HTTP 200` → **`Online`** (benar-benar bisa diputar di web).
    - `HTTP 401 / 403 / 404` → **`Offline`** (video tidak tersedia atau embed dinonaktifkan pemilik — otomatis turun ke halaman paling akhir).
    - Jika suatu hari pemilik mengaktifkannya kembali saat cek berkala / jadwal **06:00 WIB**, status otomatis naik kembali menjadi **`Online`** dan tampil lagi di bagian depan.
- **Verifikasi Konten HLS (`.m3u8`):** saat probe HLS, pastikan respons benar-benar valid (`200-399`, tidak mengembalikan halaman error HTML 404/empty) agar kamera yang benar-benar nyala diberi tanda `last_checked_at` terverifikasi.

### 2. Urutan Otomatis: CCTV Nyala di Paling Depan, Mati di Paling Akhir (`CameraController.php`)
- Perbarui urutan query di `CameraController::index()` (untuk semua mode non-`Pilihan`):
  1. **`status = 'Online'` di depan (0), `status = 'Offline'` selalu di paling akhir (1)**.
  2. **`is_pinned DESC`** (kamera favorit tetap paling atas).
  3. **Prioritas kamera terverifikasi nyala:**
     - **Prioritas 1:** Kamera **HLS / MP4 / RTSP_BRIDGE** berstatus `Online` yang **sudah terverifikasi hidup (`last_checked_at IS NOT NULL`)**.
     - **Prioritas 2:** Kamera **HLS / MP4 / RTSP_BRIDGE** `Online` lainnya.
     - **Prioritas 3:** Kamera **MJPEG** `Online`.
     - **Prioritas 4:** Kamera **Embed / WebRTC** `Online` (termasuk YouTube yang lolos oEmbed `200 OK`).
  4. **`last_checked_at DESC`, `id DESC`**.
- Dengan urutan ini, setiap kamera yang **mati/error langsung turun ke halaman paling akhir**, dan **begitu nyala kembali langsung otomatis muncul lagi di jajaran depan**.

### 3. Auto-Skip Kamera Gagal di Director Deck & Tombol "Cari CCTV Nyala" (Bisa Dipakai Admin & Viewer) (`dashboard.blade.php`, `CameraController.php`)
- **Director Deck Auto-Skip:** jika stream video (`HLS`/`MP4`) pada monitor utama `ON AIR` tetap gagal diputar bahkan setelah fallback proxy, Director Deck otomatis melompat ke kamera nyala berikutnya dan memberi notifikasi singkat, sehingga layar `ON AIR` selalu menampilkan CCTV yang menyala.
- **Tombol Cepat `Cari CCTV Nyala`** (dapat digunakan **Admin maupun Viewer** melalui endpoint terverifikasi server `POST /api/cameras/health-check`):
  - Sekali klik langsung memverifikasi batch kamera (termasuk YouTube oEmbed + kamera HLS di sektor aktif), menaruh semua yang nyala di halaman depan, dan memindahkan yang mati ke halaman terakhir.
- **Skrining Awal Database Lokal:** langsung jalankan verifikasi ke-27 kamera YouTube + batch kamera HLS utama (Monas, DPR MPR, Thamrin, Jakarta, Bandung, Malang, Batam, Bali) agar begitu dashboard di-refresh, tampilan depan langsung dipenuhi CCTV yang benar-benar menyala.

---

## File yang Akan Diubah
- `app/Models/Camera.php`
- `app/Services/CameraHealthService.php`
- `app/Services/CameraRepairService.php`
- `app/Http/Controllers/CameraController.php`
- `resources/views/dashboard.blade.php`
- `tests/Feature/CctvCommandCenterTest.php`

## Verifikasi
- Tambah pengujian PHPUnit untuk:
  1. Deteksi YouTube `oembed` (`HTTP 401` → `Offline` turun ke bawah; `HTTP 200` → `Online` naik kembali ke atas).
  2. Prioritas urutan: kamera terverifikasi `Online` (HLS) muncul paling depan, kamera `Offline` selalu di paling akhir, dan naik kembali setelah pulih `Online`.
  3. Proteksi URL YouTube `embed/live_stream?channel=...`.
- Jalankan skrining lokal, `vendor/bin/pint --dirty`, `php artisan view:cache`, validasi JS syntax, dan full `php artisan test --compact`.
