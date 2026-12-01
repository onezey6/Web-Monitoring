# Rencana Perbaikan Loading Lambat & Error Stream CCTV

## Hasil Diagnosa Akar Masalah
1. **16 Kamera `dki-jkt.balitower.co.id:7028/.../embed.html` Gagal / Lambat di Browser:**
   - Port `7028` memiliki sertifikat SSL tidak lengkap (`unable to get local issuer certificate`), sehingga diblokir browser di dalam `<iframe>`, ditambah tiap iframe memuat 7 bundle JS berat.
   - **Solusi:** Ubah seluruh URL `balitower.co.id.../embed.html` menjadi native HLS `.../index.m3u8` (`stream_type = 'HLS'`, `use_proxy = true`) yang terbukti merespons `HTTP 200` cepat lewat proxy server.
2. **Token `Bendungan Hilir 005` (`cctv.molecool.id`) Kedaluwarsa (`403 Unauthorized`):**
   - Token Flussonic bawaan hanya berlaku 1 jam.
   - **Solusi:** Ganti ke endpoint dinamis `https://cctvnusantara.com/api/stream?id=balitower-m-1546` (Bendungan Hilir, token diperbarui otomatis).
3. **Timer Anti-Freeze Terlalu Cepat Memutus Stream Saat Cold-Start (`dashboard.blade.php`):**
   - Manifest cold-start `cctvnusantara.com` butuh ~7 detik + segmen 8 detik, tetapi `stallTimer` (12 detik) & `startWatchdog` (16 detik) keburu me-restart player sebelum video sempat tampil (loop loading berulang).
   - **Solusi:**
     - Di `createHlsPlayer`: ubah `liveSyncDurationCount: 1` & `startFragPrefetch: true` agar video langsung jalan di segmen pertama (tidak menunggu 3×8 = 24 detik buffer).
     - Beri jeda bertahap (*stagger* `120ms` per kartu) saat memuat 16 kamera di Grid agar tidak menyerbu server di milidetik yang sama.
     - Naikkan batas `stallTimer` awal ke `25 detik` dan jalankan `freezeStrikes` hanya setelah video berstatus `live`.
4. **Optimasi Kecepatan Proxy (`app/Services/StreamProxyService.php`):**
   - Stream langsung chunk `.ts` tanpa mem-buffer seluruh file di memori PHP, cache `.m3u8` selama 2 detik, dan sesuaikan `connectTimeout(6)->timeout(20)`.
5. **Kapasitas Worker Server Proxmox (`php8.4-fpm`):**
   - Default Ubuntu `pm.max_children = 5` membuat kamera ke-6 s/d ke-16 mengantre. Nanti disertakan 1 perintah Proxmox untuk menaikkan `pm.max_children = 40`.
