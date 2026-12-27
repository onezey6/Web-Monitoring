# Rencana Revisi: Penambahan Mode Tempur (FPV Kamikaze & Mavic Tactical Drop)

## 1. Tujuan
Menambahkan **Mode Tempur (Combat Simulation)** di samping **Mode Latihan (4 Level Pemandangan)** pada Simulator Drone & FPV 3D, terinspirasi dari taktik operasional drone FPV modern:
- **Serangan FPV Kamikaze (Direct Impact Strike):** Tukikkan drone FPV bersenjata langsung menghantam target lapis baja/radar → ledakan 3D + efek *Signal Lost* singkat → otomatis meluncurkan drone FPV cadangan berikutnya.
- **Serangan Mavic Tactical Drop (Opsional):** Saat terbang stabil (`Mavic GPS`) dan kamera gimbal diarahkan ke bawah (`-90°`), pilot juga bisa menjatuhkan munisi gravitasi (`[G]`) tepat ke atas target menggunakan indikator bidikan jatuh.

---

## 2. Rencana Fitur & Komponen

### A. `public/js/drone-fpv-simulator.js` (`?v=6`)
1. **Arena Khusus Level Tempur (`combat` — Zona Operasi Lembah & Konvoi):**
   - **Pemandangan Medan Tempur (60 FPS, GPU Instancing):** Lembah tanah berbatu, jalur jalan logistik, parit pertahanan & barikade beton, kawah bekas ledakan, perbukitan terjal, dan pepohonan kering/pinus instanced.
   - **12 Target Mekanis 3D (Statis & Bergerak):**
     - **3 Tank Tempur (MBT)** — lambung baja, roda rantai, turet & laras meriam (`+250 poin`).
     - **2 Truk Radar / EW Jammer** — piringan radar berputar; memancarkan **efek gangguan sinyal (static noise)** halus di kamera FPV jika didekati sebelum dihancurkan (`+300 poin`).
     - **2 Peluncur Roket (SAM)** di posisi bukit (`+250 poin`).
     - **3 Truk Konvoi Logistik Bergerak** melaju menyusuri jalan lembah (`+200 poin`).
     - **2 Bunker Komando & Depot Amunisi** dengan efek ledakan besar (`+350 poin`).
2. **Mekanik Tempur Lengkap:**
   - **Sakelar `SAFE` / `ARMED [F]`:** Saat `ARMED`, tabrakan ke target musuh (atau tombol detonate manual `[X]` di dekat target) memicu **Kamikaze Impact**! Saat impact: bola api 3D + gelombang kejut (*shockwave ring*) + percikan puing + target berubah jadi rongsokan hangus berasap + layar FPV menampilkan **`SIGNAL LOST // TARGET DESTROYED`** selama ~1.6 detik lalu otomatis meluncurkan drone FPV cadangan baru dari titik peluncuran.
   - **Tactical Bomb Drop `[G]`:** Melepaskan munisi gravitasi dari bawah drone dengan lintasan fisika jatuh bebas & ledakan radius di titik jatuh (dilengkapi **reticle bidikan jatuh** di OSD saat gimbal menghadap bawah).
   - **Audio Ledakan Synthesized (Web Audio):** Efek dentuman ledakan realistis saat `SFX ON`.
   - **OSD Tempur Taktis (Zero-Blur, 60 FPS):**
     - Penanda berlian merah/oranye di setiap target aktif lengkap dengan jenis (`TANK`, `RADAR`, `KONVOI`, `SAM`, `BUNKER`) & jarak dalam meter.
     - Indikator status **`ARMED`** / **`SAFE`**, indikator **`EW JAMMING`** bila mendekati truk radar aktif, serta garis *scanline* / *static noise* singkat saat Kamikaze menghantam target.
   - **Progres Misi & Gelombang:** Hitung Target Hancur (`X / 12`), Sisa Drone FPV (`10` unit), Total Skor, dan **Wave / Gelombang Berikutnya** saat seluruh 12 target berhasil dihancurkan.

### B. `resources/views/drone/simulator.blade.php`
1. **Sakelar Utama di Bar Atas:** Tombol cepat **`Mode Latihan`** vs **`Mode Tempur`** (berwarna merah taktis) sehingga pengguna bisa berpindah instan antara 4 level latihan pemandangan dan medan tempur kamikaze.
2. **Panel Kanan Dinamis saat Mode Tempur:**
   - Mengganti kartu `MISI LATIHAN GATE` menjadi **`MISI TEMPUR FPV`**: menampilkan Gelombang (Wave), Target Hancur (`X / 12`), Sisa Drone FPV, Total Skor, serta tombol aksi cepat **`ARM / SAFE [F]`**, **`Drop Munisi [G]`**, dan **`Detonate [X]`**.
   - Banner **`MISI TEMPUR BERHASIL!`** dengan tombol **`Gelombang Berikutnya →`** dan **`Ulang Misi`**.
   - Overlay singkat **`SIGNAL LOST // IMPACT CONFIRMED`** saat kamikaze meledak sebelum drone cadangan meluncur otomatis.
3. Bump versi script ke `js/drone-fpv-simulator.js?v=6`.

---

## 3. Verifikasi & Kompatibilitas
- Seluruh 4 level Mode Latihan (`L1–L4`), koneksi Remote DJI USB (`drone-dji-serial.js?v=4`), kalibrasi stik, preset `Ringan`/`HD`/`Ultra`, mode `Siang`/`Sore`/`Malam`, dan 60 FPS GPU Instancing tetap terjaga 100%.
- Verifikasi: `node --check public/js/drone-fpv-simulator.js`, `php artisan view:cache`, dan `php artisan test tests/Feature/DroneMonitoringTest.php --compact`.
