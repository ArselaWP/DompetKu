# DompetKu - Fitur Tambahan

Project ini menggunakan **DompetKu ori** sebagai fondasi. Fitur yang belum ada ditambahkan dari project teman.

## Yang ditambahkan
- Profil: lihat dan ubah nama/email.
- Ubah password dan reset password.
- PIN transaksi 6 digit, pembatasan percobaan PIN, dan penguncian sementara.
- Admin API: ringkasan, daftar/detail pengguna, aktif/nonaktif pengguna, daftar/detail wallet, dan pembekuan wallet.
- Validasi wallet beku dan proses transaksi melalui service.
- Tampilan DompetKu baru, CSS, JavaScript, dan aset gambar.
- Feature tests untuk akun, admin, dan wallet.

## File asli yang dipertahankan
- `.env` asli (MySQL lokal `dompetku_db`).
- `database/database.sqlite` asli.
- Migration asli, termasuk `2026_11_30_032448_make_idempotency_key_nullable_on_transactions_table.php`.
- Struktur project, Composer files, dan dependency milik project asli.

## File lama yang diperbarui agar fitur baru terhubung
- `AuthController.php`, `WalletController.php`
- `User.php`, `Wallet.php`
- `bootstrap/app.php`
- `database/seeders/DatabaseSeeder.php`
- `routes/api.php`, `routes/web.php`

Endpoint riwayat lama `/api/wallets/{id}/transactions` tetap dipertahankan sebagai kompatibilitas. Endpoint baru `/api/transactions` dan `/api/transactions/{id}` juga tersedia.

## Menjalankan project
1. Pastikan MySQL XAMPP aktif dan database `dompetku_db` yang biasa dipakai project asli tersedia.
2. Jalankan `composer install` jika folder `vendor` belum ada.
3. Periksa `.env`; file tersebut sengaja tidak diganti.
4. Jalankan `php artisan migrate` untuk menambahkan kolom admin, status akun, PIN, dan status wallet. Perintah ini tidak menghapus tabel/data. **Jangan jalankan `migrate:fresh`.**
5. Jalankan `php artisan optimize:clear`.
6. Jalankan `php artisan serve`.

## Catatan seeder
`DatabaseSeeder` sekarang juga memanggil `AdminSeeder`. Jika kamu menjalankan `php artisan db:seed`, project membuat akun admin pengembangan:
- Email: `admin@dompetku.test`
- Password: `password123`

Ganti password setelah login. Seeder `WalletSeeder` asli juga membuat akun contoh Desta dan Teman Desta jika belum ada. Jangan jalankan `db:seed` jika tidak ingin akun contoh/admin dibuat.

## Catatan email reset password
`.env` asli menggunakan `MAIL_MAILER=log`, jadi link reset password akan ditulis ke log Laravel, bukan dikirim ke email sungguhan.
