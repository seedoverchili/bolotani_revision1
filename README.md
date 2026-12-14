# Bolo Tani

Bolo Tani adalah marketplace agribisnis dengan panel admin untuk meninjau pengajuan produk. Pedagang mengirim produk berstatus `pending`. Admin dapat menerima pengajuan pending menjadi `approved` atau menolaknya dengan menghapus produk. Admin juga dapat menghapus lapak beserta produk dan fotonya. Marketplace menampilkan produk yang disetujui dari lapak yang juga disetujui. Ketersediaan produk dapat ditanyakan ke penjual melalui WhatsApp.

## Menggunakan versi ini

Ekstrak proyek di folder baru atau terapkan patch dari folder Git yang berisi `artisan`. Jika menjalankan salinan baru, pasang dependensi memakai `composer install` serta `npm ci` dan `npm run build`. File `.env.example` menyediakan template untuk konfigurasi lokal.

### Database yang sudah diimpor

Jika memakai database MySQL hasil impor `bolotani.sql`, pertahankan `.env` lokal, terutama `APP_KEY`, koneksi database dan pengaturan Mailtrap. Pembaruan ini bisa langsung memakai skema yang sudah ada. Nama migration di dump lama bisa berbeda dari proyek, sehingga jangan menjalankan migration atau seeder pada database hasil impor hanya untuk memasang pembaruan ini.

Untuk membuat **database demo baru**, gunakan konfigurasi database kosong. Buat kunci dengan `php artisan key:generate` jika belum ada, lalu jalankan `php artisan migrate` dan `php artisan db:seed` di database demo tersebut. Jalankan `php artisan storage:link` untuk menampilkan berkas produk dari penyimpanan publik.

## Alur bagian admin

| Aksi | File awal | Hasil |
| --- | --- | --- |
| Buka halaman masuk | [routes/admin.php](routes/admin.php) | GET `/admin/masuk` menampilkan `resources/views/admin/login.blade.php`. |
| Kirim formulir masuk | [AuthController admin](app/Http/Controllers/Admin/AuthController.php) | POST memvalidasi formulir, lalu Laravel Auth mencari akun admin dan mencocokkan sandinya. |
| Keluar dari panel admin | [Layout dashboard](resources/views/components/layouts/dash.blade.php) | Formulir POST memakai `admin.logout`. Sesi berakhir dan browser kembali ke `/admin/masuk`. |
| Minta tautan pemulihan | [AuthController admin](app/Http/Controllers/Admin/AuthController.php) dan [profil mailer](config/mail.php) | Broker membuat token dan mailer mengirim tautan. Halaman memakai pesan umum yang sama untuk setiap alamat. |
| Buka detail lapak | [DashboardController admin](app/Http/Controllers/Admin/DashboardController.php) | Informasi lapak ditampilkan untuk membantu admin memeriksa produknya. |
| Terima produk | [ProductModerationController admin](app/Http/Controllers/Admin/ProductModerationController.php) | PATCH mengubah status produk yang masih pending menjadi approved. |
| Tolak produk | [Detail pedagang](resources/views/admin/tenant.blade.php) | DELETE menghapus produk pending dan fotonya setelah konfirmasi. |
| Hapus lapak | [Dashboard admin](resources/views/admin/dashboard.blade.php) | DELETE menghapus lapak, produk, dan fotonya setelah konfirmasi. Akun pedagang tetap tercatat. |
| Lihat hasil di marketplace | [Marketplace Livewire](app/Livewire/Marketplace.php) | Komponen menyaring produk dan lapak berdasarkan status persetujuan. |

Untuk Mailtrap Email Sandbox, isi `MAIL_MAILER=mailtrap`, `MAILTRAP_USERNAME`, dan `MAILTRAP_PASSWORD` di `.env` lokal. Sesuaikan `APP_URL` dengan alamat dan port yang dipakai di browser. Setelah mengubah konfigurasi, jalankan `php artisan config:clear`.

## Catatan perapian

1. Sisa merge di rute web, konfigurasi Composer, lockfile dan file tes dihapus. Marketplace Livewire menjadi rute beranda.
2. Aktivasi akun penjual memakai tautan bertanda tangan dari formulir daftar. Rute pemulihan penjual lewat OTP dipertahankan sesuai versi tim.
3. Validasi dan tujuan setelah login admin dirapikan. Pengiriman reset sandi admin punya profil Mailtrap dan pesan permintaan yang tetap umum bila pengiriman email gagal.
4. Admin dapat menghapus lapak dari dashboard. Detail lapak menampilkan informasi serta tombol terima dan tolak untuk pengajuan yang masih menunggu.
5. Tes memeriksa logout dari rute admin, sesi kedaluwarsa, CSRF, penolakan pengajuan, penayangan produk yang diterima, serta penghapusan lapak tanpa menghapus akun.

Tes otomatis dapat dijalankan dengan ekstensi PDO SQLite melalui `php artisan test`. Pengaturan PHPUnit memakai SQLite sementara, sehingga tes terpisah dari database lokal yang dipakai untuk demo.
