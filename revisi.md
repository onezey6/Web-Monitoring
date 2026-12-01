# Rencana Animasi Login Taktis & Transisi Masuk Command Center

## Tujuan
Membuat pengalaman halaman login dan transisi masuk ke dashboard CCTV Command Center terasa sinematik, responsif, dan bergaya Command Center modern tanpa memperlambat proses login.

## Rencana Perubahan
1. **Animasi Masuk Halaman Login (`resources/views/auth/login.blade.php`):**
   - Latar belakang **Tactical Radar Grid + Sweeping Scanner Beam** lembut.
   - Animasi **staggered boot-up** saat kartu login muncul (slide-up + blur-to-sharp + laser scanline pada panel Robot CCTV PTZ).
   - **Counter roll-up** cepat pada angka total kamera saat halaman dibuka.
2. **Animasi Saat Klik Login ("Access Granted / Denied Sequence"):**
   - **Verifying:** Overlay HUD transparan dengan **reticle radar berputar**, laser pemindai vertikal, dan log status cepat (`VERIFYING CREDENTIALS...` → `SYNCING COMMAND CENTER...`).
   - **Access Granted (Login Sukses):** Reticle berubah **Emerald Glow + Ikon Gembok Terbuka + `ACCESS GRANTED`**, progress bar melesat ke `100%`, lalu **transisi shutter/zoom-in sinematik** (~0.9 detik) sebelum masuk ke dashboard.
   - **Access Denied (Password Salah):** Efek **red glitch flash + shake halus** pada kartu login dan pesan error langsung tampil tanpa reload patah.
3. **Dukungan JSON Login Aman (`app/Http/Controllers/AuthController.php`):**
   - Kembalikan JSON `{ ok: true, redirect }` / error `422` / `429` hanya ketika request mengirim `Accept: application/json`, sementara POST biasa tetap `RedirectResponse` seperti semula.
4. **Verifikasi & Push:**
   - Jalankan `php artisan view:cache`, `php artisan test tests/Feature/CctvCommandCenterTest.php`, dan `scripts/auto-push.ps1`.
