# Rencana Fitur Auto-Patrol Director Deck dengan Skrining Kamera Aktif

## Tujuan
Membuat **Auto-Patrol** melakukan **skrining kamera aktif (`Online`)** terlebih dahulu sebelum patroli dimulai, lalu memutar dan mengganti kamera aktif tersebut satu per satu secara otomatis di fitur **Director Deck**.

## Rencana Perubahan
1. **Skrining Kamera Aktif Sebelum Auto-Patrol (`resources/views/dashboard.blade.php`)**
   - Tambahkan state `patrolScreening: false` agar tombol Auto-Patrol di sidebar & Director Deck menampilkan status *"Menskrining..."* saat pengecekan berjalan.
   - Saat `togglePatrol()` diaktifkan:
     1. Panggil `POST /api/cameras/health-check` sesuai filter/sektor yang sedang aktif untuk menyaring kamera yang benar-benar `Online` / aktif.
     2. Set filter `filters.status = 'Online'` dan muat ulang daftar kamera (`fetchCameras(1)`), sehingga hanya kamera aktif yang masuk antrean Director Deck.
     3. Jika belum berada di **Director Deck**, otomatis beralih ke mode `director` (`switchMode('director')`) dan memutar kamera aktif pertama.
     4. Jika tidak ada kamera aktif yang lolos skrining, tampilkan notifikasi dan batalkan aktivasi Auto-Patrol.
2. **Rotasi Auto-Patrol di Director Deck (`resources/views/dashboard.blade.php`)**
   - Setiap interval `30 Detik` / `60 Detik` habis:
     - Di mode `director`, Auto-Patrol memanggil rotasi kamera aktif berikutnya (`advanceDirectorPatrol()`): pindah ke kamera `Online` berikutnya di filmstrip; jika sudah di akhir halaman dan `meta.last_page > 1`, otomatis lanjut ke halaman berikutnya.
   - Di luar mode `director` (misal user pindah manual ke Grid Wall saat patrol aktif), tetap lanjut ganti halaman seperti biasa.
3. **Verifikasi (`tests/Feature/CctvCommandCenterTest.php`)**
   - Pastikan test `view:cache` dan seluruh feature test lulus.
