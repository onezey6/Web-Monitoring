# Rencana Revisi: Pemandangan Realistis & Objek Unik Multi-Level (Level 1 s.d. Level 4)

## 1. Tujuan & Masalah yang Diselesaikan
Saat ini Simulator Drone & FPV 3D baru memiliki 2 arena (Latihan Gate & Kota Monas) dengan variasi objek dan pemandangan yang masih terbatas di Level 2 dan belum ada level lanjutan. Pengguna meminta agar **Level 2 dan level-level selanjutnya memiliki pemandangan yang kaya serta objek 3D yang beragam dan hidup**.

---

## 2. Rencana Dunia & Objek Multi-Level (4 Level Progresif)

### Level 1 — Sirkuit Latihan & Taman Terbuka (`training`) *(Disempurnakan)*
- **Pemandangan & Objek Baru:** Tambah perbukitan hijau lembut di tepi lapangan, **danau kecil berkilau**, **hanggar drone / tenda posko**, **kubah radar**, dan **windsock (kantong angin)** yang arah kibarnya bereaksi terhadap pengaturan angin (`0`/`4`/`9 m/s`).
- Tetap mempertahankan 10 Gate FPV + Helipad H utama.

### Level 2 — Patroli Kota, Taman Monas & Sungai (`city`) *(Upgrade Besar)*
- **Pemandangan & Objek Baru:**
  - **Sungai / Kanal Kota** dengan permukaan air berkilau & **Jembatan Sungai** melengkung yang bisa diterbangi dari atas maupun bawah.
  - **Taman Monas** diperkaya dengan **kolam air mancur (fountain) animasi partikel air**, jalur plaza melingkar, serta deretan **pohon palem & taman boulevard**.
  - **Arsitektur Gedung Lebih Beragam:** variasi gedung bertingkat (*stepped skyscraper*), **Helipad Atap Gedung** (bisa dicoba mendarat di puncak gedung!), **papan videotron/billboard kota bercahaya**, dan menara telekomunikasi.
  - **8 Gate Patroli Kota** & **8 Kendaraan bergerak** di jalur boulevard + jembatan.

### Level 3 — Teluk Pantai, Dermaga & Mercusuar (`coastal`) *(Level Baru!)*
- **Pemandangan & Objek Unik:**
  - **Hamparan Laut Biru** bertekstur ombak animasi lembut + pantulan matahari, garis **pantai berpasir keemasan**, dan **pulau-pulau karang tropis** dengan **pohon kelapa/palem**.
  - **Mercusuar (Lighthouse)** tinggi bergaris merah-putih di ujung tanjung dengan **sorot lampu mercusuar yang berputar 360°**.
  - **Dermaga Kayu & Pelabuhan Kontainer** (tumpukan kontainer warna-warni + **crane pelabuhan** tinggi).
  - **Kapal Kargo & Perahu Patroli bergerak** melintasi teluk, ditambah **Anjungan Helipad Terapung (Offshore Helipad)** di tengah laut.
  - **8 Gate Pesisir:** melewati dermaga, memutari mercusuar, dan meluncur rendah di atas permukaan air.

### Level 4 — Lembah Pegunungan, Jembatan Gantung & Turbin Angin (`mountain`) *(Level Baru!)*
- **Pemandangan & Objek Unik:**
  - **Pegunungan 3D Berlapis** (bukit hijau berlereng + puncak batu berkabut) mengelilingi lembah, lengkap dengan **Danau Pegunungan** jernih dan **Air Terjun Tebing** dengan animasi partikel kabut air.
  - **Jembatan Gantung Merah Ikonik** (menara baja kembar + kabel suspensi + dek jalan + mobil melintas) yang bisa diterbangi dari atas maupun kolong jembatan.
  - **4 Turbin Angin Raksasa (PLTB)** di punggung bukit dengan baling-baling berputar halus (kecepatan putar ikut meningkat jika angin dinaikkan!).
  - **Hutan Pinus Lebat**, pondok kayu pengamat, dan stasiun radar puncak gunung.
  - **8 Gate Ngarai & Pegunungan** yang menantang ketinggian dan manuver.

---

## 3. Sistem Progres Level & UI (`resources/views/drone/simulator.blade.php`)
1. Perbarui pemilih arena di bar atas menjadi **Level 1 s.d. Level 4** (juga tetap tampil rapi di layar mobile/laptop).
2. Tambahkan badge/info **Nama Level & Landmark** di panel kanan (`MISI LATIHAN GATE`).
3. Tambahkan **Banner Selebrasi "LEVEL SELESAI!"** otomatis setiap kali seluruh gate di level saat ini tuntas dilewati, dilengkapi tombol cepat **`Lanjut ke Level Berikutnya →`** (plus opsi tetap terbang / ulang lap).
4. Bump versi script menjadi `js/drone-fpv-simulator.js?v=4`.

---

## 4. File Diubah & Verifikasi
- **File diubah:** `public/js/drone-fpv-simulator.js`, `resources/views/drone/simulator.blade.php`.
- **Kompatibilitas:** Koneksi Remote DJI USB (`drone-dji-serial.js?v=4`), kalibrasi stik, preset `Ringan`/`HD`/`Ultra`, mode `Siang`/`Sore`/`Malam`, dan seluruh assertion di `DroneMonitoringTest` tetap terjaga 100%.
- **Verifikasi:** `node --check public/js/drone-fpv-simulator.js`, `php artisan view:cache`, dan `php artisan test tests/Feature/DroneMonitoringTest.php --compact`.
