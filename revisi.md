# Rencana Revisi: Modul Monitoring Live Drone (Multi-Drone RTMP & Custom Stream)

## 1. Tujuan Perubahan
Menambahkan modul **Monitoring Live Drone** yang terintegrasi langsung ke dalam **CCTV Command Center** tanpa mengganggu 6.745 kamera CCTV eksisting. Modul ini mendukung **DJI Mavic 2 Enterprise** (melalui fitur *RTMP Live* di **DJI Pilot**) serta berbagai jenis/merek drone tambahan di masa depan (DJI Mavic 3, Matrice, Autel, FPV/OBS, maupun link manual HLS/YouTube Live).

## 2. Arsitektur Live Stream Drone (Solusi Link Stream)
```
[Remote DJI Mavic 2 Enterprise / Drone Lain]
   │  Push RTMP (DJI Pilot -> Live Streaming -> RTMP)
   │  URL: rtmp://<SERVER_HOST>:1935/drone/<stream_key>
   ▼
[MediaMTX Media Server (Proxmox 100.11.3.55 / Lokal)]
   │  Otomatis transcoding/remux tanpa beban CPU berat ke:
   │  - HLS (.m3u8) port 8888 -> diputar mulus via HLS.js + Laravel Proxy
   │  - WebRTC (WHEP) port 8889 -> opsi ultra-low latency (< 1 detik)
   ▼
[Web CCTV Command Center -> Tab "Live Drone"]
```

## 3. Rincian Perubahan Kode & File

### A. Database & Model Baru (Terpisah & Aman dari Tabel `cameras`)
- **Migrasi Baru:** `database/migrations/2026_12_26_000001_create_drones_table.php`
  - Kolom: `id`, `drone_code` (unik, misal `DRN-001`), `name`, `drone_model` (default `DJI Mavic 2 Enterprise`), `pilot_name`, `sector_mission`, `stream_mode` (`RTMP_INGEST`, `HLS`, `WEBRTC`, `YOUTUBE_EMBED`), `stream_key` (unik untuk jalur RTMP), `custom_stream_url` (nullable, untuk link manual HLS/YouTube/WebRTC), `use_proxy` (boolean), `latitude`, `longitude`, `status` (`Standby`, `Live`, `Offline`), `notes`, `timestamps`.
- **Model Baru:** `app/Models/Drone.php`
  - Accessor otomatis: `rtmp_ingest_url` (untuk disalin ke DJI Pilot), `hls_playback_url`, `webrtc_playback_url`, dan `resolved_playback_url` (mendukung otomatis MediaMTX maupun normalisasi YouTube Live Embed / HLS custom).
- **Seeder Awal:** Menambahkan 1 unit contoh `DRN-001` (`DJI Mavic 2 Enterprise #1`) agar tampilan langsung siap uji coba.

### B. Konfigurasi & Bridge Media Server
- **Update `config/cctv.php` & `.env.example`:**
  - `DRONE_RTMP_HOST` (default `100.11.3.55`), `DRONE_RTMP_PORT` (`1935`), `DRONE_HLS_BASE_URL` (`http://100.11.3.55:8888`), `DRONE_WEBRTC_BASE_URL` (`http://100.11.3.55:8889`).
- **File Baru `mediamtx.yml`:** Konfigurasi MediaMTX siap pakai untuk menampung banyak drone sekaligus (`paths: ~^drone/`).
- **Script Baru `scripts/install-mediamtx-proxmox.sh`:** Script 1-perintah untuk memasang dan menjalankan `mediamtx` sebagai systemd service otomatis di Server Proxmox (`100.11.3.55`).

### C. Backend Controller & Routing (RBAC Admin & Viewer)
- **Controller Baru:** `app/Http/Controllers/DroneController.php`
  - `GET /api/drones` (Admin & Viewer): List semua unit drone beserta URL RTMP & playback.
  - `POST /api/drones` (Admin): Tambah unit drone baru + auto-generate `drone_code` & `stream_key`.
  - `PUT /api/drones/{drone}` (Admin): Edit detail unit, pilot, misi, link stream, koordinat, atau status.
  - `PATCH /api/drones/{drone}/status` (Admin): Ubah status cepat (`Live` / `Standby` / `Offline`).
  - `POST /api/drones/{drone}/regenerate-key` (Admin): Buat ulang stream key rahasia baru.
  - `DELETE /api/drones/{drone}` (Admin): Hapus unit drone.
- **Proxy Stream Drone:** `app/Http/Controllers/DroneStreamProxyController.php` (`GET /proxy/drone-stream/{drone}`)
  - Mem-proxy stream `.m3u8` / `.ts` milik drone (memanfaatkan `StreamProxyService` yang sudah teruji) agar bebas CORS dan tetap stabil di browser.

### D. Portal Terpisah Khusus "Monitoring Live Drone" (`/drone`)
- **Beda Halaman & Beda Portal Sepenuhnya dari CCTV (`/cctv`):**
  - Rute khusus: `GET /drone` (`route('drone.index')`) dengan view mandiri **`resources/views/drone/index.blade.php`**.
  - Data drone **tidak pernah** masuk ke daftar 6.745 CCTV, tidak masuk ke filter portal CCTV, dan tidak mengganggu tabel `cameras`.
  - Di header **CCTV Command Center (`/cctv`)**, cukup ditambahkan 1 tombol navigasi pintas **"Portal Drone"** untuk berpindah ke `/drone`, dan di header **Portal Drone (`/drone`)** ada tombol **"Portal CCTV"** untuk kembali ke `/cctv` (login/sesi tetap satu akun yang sama — Admin & Viewer).
- **Fitur Lengkap di Dalam Portal Drone (`/drone`):**
  - Grid khusus **Live Drone Wall** + layar **Fokus Utama (Director Spotlight)** + **Rekam Klip 15d** + tombol ganti mode playback (**HLS Proxy** / **WebRTC Low-Latency** / **Embed**).
  - **Kartu & Modal Konfigurasi Pilot (1-Klik Salin Link RTMP):** Menampilkan URL RTMP lengkap & Stream Key + panduan cepat khusus **DJI Mavic 2 Enterprise (DJI Pilot)**, **DJI Pilot 2 / DJI Fly**, dan **OBS/RTMP**.
  - **Peta Posisi Operasi Drone Khusus** (Leaflet terpisah khusus titik terbang drone, tidak tercampur 6.745 pin CCTV).
  - **Modal Tambah / Edit Unit Drone:** Bisa tambah unit drone apa pun tanpa batas (`DJI Mavic 2 Enterprise`, `Mavic 3`, `Matrice`, `Autel`, atau link manual `.m3u8` / YouTube Live Unlisted).

### E. Verifikasi & Automated Testing
- Membuat `tests/Feature/DroneMonitoringTest.php` (CRUD drone, RBAC Admin vs Viewer, auto-generate RTMP/HLS URL, normalisasi link YouTube Live, regenerate key).
- Menjalankan seluruh test suite (`CctvCommandCenterTest` + `DroneMonitoringTest`) + `vendor/bin/pint --dirty --format agent` + `php artisan view:cache`.
