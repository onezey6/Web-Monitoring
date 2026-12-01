# Rencana Input 7 CCTV Balitower ke Sektor Sekitar Monas

## Daftar Kamera (Sumber: cctvnusantara.com)
1. `balitower-m-500` — **Gambir 019** (`-6.17926, 106.82295`)
2. `balitower-m-2027` — **Tugu Tani** (`-6.18332, 106.834896`)
3. `balitower-m-795` — **Gambir 027** (`-6.180505, 106.821487`)
4. `balitower-m-96` — **Gambir 013** (`-6.17926, 106.82295`)
5. `balitower-m-87` — **Gambir 004** (`-6.180505, 106.821487`)
6. `balitower-m-2474` — **JPO Kementerian Pariwisata 002** (`-6.179496, 106.822979`)
7. `balitower-m-2473` — **JPO Kementerian Pariwisata 001** (`-6.179496, 106.822979`)

## Rencana Perubahan
1. **Input Database + Snapshot (`cctv:export-snapshot`):**
   - Simpan/upsert ke-7 kamera dengan `region = 'Sekitar Monas'`, `category = 'Publik'`, `stream_type = 'HLS'`, `use_proxy = true`, dan `status = 'Online'`.
   - Export ulang `database/data/cameras_snapshot.json.gz` agar server Proxmox otomatis mengimpor ke-7 kamera ini.
2. **Dukungan Proxy & Health Check (`app/Services/StreamProxyService.php`, `app/Services/CameraHealthService.php`):**
   - Tambahkan header `Referer: https://cctvnusantara.com/` & `Origin: https://cctvnusantara.com` saat mengakses stream `cctvnusantara.com` / `cctv.99apps.id` agar tidak diblokir 403 saat diputar maupun saat skrining Auto-Patrol.
3. **Verifikasi & Push:**
   - Jalankan `php artisan test tests/Feature/CctvCommandCenterTest.php` dan `scripts/auto-push.ps1`.
