# Rencana Penghapusan Fitur Fokus Ops (Command Mode)

## Tujuan
Menghapus fitur **Fokus Ops** (`commandMode`) dari CCTV Command Center agar tampilan dan kode lebih sederhana serta hanya memakai layout dashboard standar.

## Ruang Lingkup Perubahan
1. **`resources/views/dashboard.blade.php`**
   - Hapus tombol **Fokus Ops** pada header desktop, mobile drawer, dan sidebar rail.
   - Hapus top bar / bottom sector bar khusus `commandMode` beserta seluruh kondisi `:class="commandMode ? ..."` dan `x-show="!commandMode"`.
   - Hapus state `commandMode`, parameter URL `?mode=command`, method `enterCommandMode()` / `exitCommandMode()`, listener `fullscreenchange`, dan shortcut `Escape` untuk `commandMode`.
2. **`resources/views/components/camera-card.blade.php`**
   - Hapus seluruh kondisi `commandMode` (overlay `FOKUS`, class `lg:col-span-2`, tinggi full-height, dan kontrol video kondisional) agar kartu kamera selalu memakai tampilan standar.
3. **`tests/Feature/CctvCommandCenterTest.php`**
   - Perbarui test `test_cctv_route_command_mode_and_16_per_page_pagination_work` (hapus pengecekan `?mode=command` dan `COMMAND CENTER`, pertahankan test route `/cctv` & pagination 16 kamera/halaman).

## Verifikasi
- Jalankan `php artisan view:cache`
- Jalankan `php artisan test tests/Feature/CctvCommandCenterTest.php`
