# Backend Paiminstore Joki Genshin

Laravel 12 + Filament (panel admin) + PostgreSQL, berjalan di Docker. Kode Laravel ada di `src/`. Semua perintah dijalankan dari folder `backend/` di PowerShell.

## Servis Docker

| Servis | Fungsi | Port di laptop |
| --- | --- | --- |
| `php` | PHP-FPM, tempat semua perintah `artisan` dan `composer` dijalankan | - |
| `nginx` | Web server | 80 dan 443 (https, panel admin), 8000 (http, API untuk Mobile). Bisa diganti lewat `.env` |
| `db` | PostgreSQL 16 | 15432 (bisa diganti lewat `.env`) |

## Pertama kali

1. Salin pengaturan Docker:

```powershell
copy .env.example .env
```

2. Jalankan container (pertama kali agak lama karena `composer install`):

```powershell
docker compose up -d --build
docker compose logs -f php
```

Tunggu sampai log berhenti dan tidak ada error, lalu tekan `Ctrl+C` (container tetap jalan).

3. Isi kunci di `src/.env` (file ini tidak boleh di-commit):

```powershell
docker compose exec php php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

Tempel hasilnya sebagai `CREDENTIAL_KEY=...` di `src/.env`.

Untuk Midtrans, jalankan perintah interaktif berikut. Kunci tidak ditampilkan di layar dan tidak ditulis ke git:

```powershell
docker compose exec php php artisan midtrans:configure
```

Isi Server Key dan Client Key dari dashboard Midtrans Sandbox. Perintah ini juga menanyakan `APP_URL` publik untuk webhook. Setelah mengubah `.env`:

```powershell
docker compose exec php php artisan config:clear
```

4. Buat tabel dan data awal:

```powershell
docker compose exec php php artisan migrate:fresh --seed
```

Kalau ada port yang sudah dipakai program lain (error `port is already allocated`), ganti di `backend/.env` lalu jalankan `docker compose up -d` lagi:

```text
HTTP_PORT=8080
HTTPS_PORT=8443
API_PORT=8001
DB_PORT=15433
```

Kalau `API_PORT` diganti, jalankan Mobile dengan `--dart-define=API_URL=http://10.0.2.2:<port>/api/v1`.

## Setelah menarik perubahan (git pull)

Kalau ada paket baru di `src/composer.json`:

```powershell
docker compose exec php composer install
```

Khusus penarikan pertama yang menambahkan Laravel Sanctum, `composer.lock` perlu diperbarui sekali, lalu di-commit. Ini juga dikerjakan otomatis saat container `php` dimulai ulang (`docker compose restart php`), jadi cukup cek `git status` dan commit `src/composer.lock`. Cara manual:

```powershell
docker compose exec php composer update laravel/sanctum
```

Kalau ada migrasi baru: `docker compose exec php php artisan migrate`.

## Akses

| Apa | Alamat |
| --- | --- |
| Panel admin | https://beckend.test/admin |
| API untuk Mobile (emulator Android) | http://10.0.2.2:8000/api/v1 |
| API dari laptop | http://localhost:8000/api/v1 |
| Database | `localhost:15432`, nama `beckend`, user `postgres`, password `secret` |

Panel admin memakai alamat `beckend.test`. Tambahkan baris ini di `C:\Windows\System32\drivers\etc\hosts` (Notepad dibuka sebagai Administrator):

```text
127.0.0.1 beckend.test
```

Browser akan memperingatkan sertifikat karena dibuat sendiri. Pilih lanjutkan.

## Verifikasi email lewat Gmail

Isi di `src/.env`, lalu jalankan `docker compose exec php php artisan config:clear`:

```
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=alamat@gmail.com
MAIL_PASSWORD=apppassword16huruf
MAIL_FROM_ADDRESS=alamat@gmail.com
MAIL_FROM_NAME=Paiminstore
```

`MAIL_PASSWORD` adalah App Password dari https://myaccount.google.com/apppasswords, bukan password Gmail. Verifikasi 2 Langkah harus aktif. Dengan `MAIL_MAILER=log`, kode hanya ditulis ke `src/storage/logs/laravel.log`.

## Kalau perubahan PHP belum terlihat

OPcache membaca ulang file PHP tiap 60 detik supaya server tidak lambat di Windows. Supaya perubahan langsung terbaca:

```powershell
docker compose restart php nginx
```

Halaman atau menu panel yang baru dibuat baru muncul setelah perintah di atas.

## Kenapa vendor ada di dalam Docker

Membaca belasan ribu file `src/vendor` dari folder Windows membuat server lambat, jadi container memakai salinannya di volume Docker `vendor`. Salinan dibuat otomatis saat pertama kali start (bisa beberapa menit) dan diperbarui otomatis kalau `composer.lock` berubah. `docker compose exec php composer ...` tetap dipakai seperti biasa. Folder `src/vendor` di laptop hanya dipakai editor kode.

Perubahan di `docker-compose.yml` hanya terbaca lewat `docker compose up -d`, bukan `restart`.

## Cadangan database

Container `backup` menyimpan cadangan ke `backend/backups/` saat dinyalakan dan tiap 24 jam. Cadangan lebih dari 14 hari dihapus. Folder ini tidak ikut ke git karena berisi data pelanggan.

Memulihkan (data sekarang akan ditimpa, ganti nama file dan nama database):

```powershell
docker compose exec backup sh -c "gunzip -c /backups/NAMA-FILE.sql.gz | psql"
```

## Akun dari seeder

Semua password `password`. Ganti sebelum dipakai di luar laptop sendiri.

| Email | Peran |
| --- | --- |
| `admin@admin.com` | admin (super_admin) |
| `user@admin.com` | customer |
| `booster1@paiminstore.test`, `booster2@paiminstore.test` | booster |

Seeder katalog berisi 3 kategori dan 10 paket yang sama dengan data tiruan di aplikasi Mobile. Seeder aman dijalankan berulang.

## Endpoint API v1

Semua jawaban JSON. Bentuk data: `{"data": ...}`. Kesalahan validasi: 422 dengan `message` dan `errors`. Harga selalu integer rupiah.

| Metode | Path | Auth | Fungsi |
| --- | --- | --- | --- |
| POST | `/auth/register` | - | Daftar (name, email, password, password_confirmation), lalu kode 6 digit dikirim ke email |
| POST | `/auth/email/verify` | - | Verifikasi (email, code), dijawab `data.token` dan `data.user` |
| POST | `/auth/email/resend` | - | Kirim ulang kode (email), jeda 60 detik |
| POST | `/auth/login` | - | Login, dijawab `data.token` dan `data.user`. Email belum diverifikasi: 403 dengan `code: email_unverified` |
| POST | `/auth/password/forgot` | - | Kirim kode reset password ke email |
| POST | `/auth/password/reset` | - | Password baru (email, code, password, password_confirmation) |
| POST | `/auth/logout` | Bearer | Cabut token yang dipakai |
| GET | `/me` | Bearer | Profil |
| PATCH | `/me` | Bearer | Ubah name dan email |
| PUT | `/me/password` | Bearer | Ganti password (current_password, password, password_confirmation) |
| GET | `/categories` | Bearer | Kategori aktif |
| GET | `/categories/{slug}/packages` | Bearer | Paket aktif dalam kategori |
| GET | `/packages/{id}` | Bearer | Detail paket |
| POST | `/payments/midtrans/webhook` | signature | Notifikasi Midtrans |
| GET | `/orders` | Bearer | Daftar order pengguna |
| POST | `/orders` | Bearer | Buat order |
| GET | `/orders/{no}` | Bearer | Detail order |
| GET | `/orders/{no}/queue` | Bearer | Posisi antrean |
| POST | `/orders/{no}/payments/gateway` | Bearer | Buat transaksi Midtrans Snap |
| GET | `/orders/{no}/payment` | Bearer | Status pembayaran terakhir |
| GET | `/payments/manual-info` | Bearer | Info rekening transfer manual |
| POST | `/orders/{no}/payments/manual` | Bearer | Unggah bukti transfer |
| GET | `/orders/{no}/invoice-link` | Bearer | Tautan invoice bertanda tangan |

Pengguna berstatus `banned` ditolak di login dan di setiap permintaan (token dicabut).

Pembayaran: URL selesai Midtrans harus mengandung `/payment/finish` (gagal: `/payment/error`) karena aplikasi Mobile membaca URL itu. Halaman `/payment/finish`, `/payment/error`, dan `/payment/unfinish` juga tersedia untuk pembayaran lewat browser.

## Mengaktifkan Midtrans (Sandbox)

Integrasi Snap dan webhook sudah ada di kode. Yang perlu dilakukan hanya mengisi kunci dan mendaftarkan URL webhook.

1. Masuk ke [dashboard Midtrans Sandbox](https://dashboard.sandbox.midtrans.com), buka **Settings > Access Keys**, lalu salin **Server Key** dan **Client Key**.

2. Isi kunci lewat perintah interaktif (nilai tidak ditampilkan di layar):

```powershell
docker compose exec php php artisan midtrans:configure
```

Jika prompt tidak muncul, jalankan dengan `docker compose exec -it php php artisan midtrans:configure`.

Perintah ini menulis `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION`, dan `APP_URL` ke `src/.env`, lalu membersihkan cache konfigurasi.

3. Midtrans tidak bisa mengirim webhook ke `localhost` atau `*.test`. Jalankan tunnel publik ke port API:

```powershell
cloudflared tunnel --url http://localhost:8000
```

Salin URL `https://....trycloudflare.com`, lalu jalankan `midtrans:configure` lagi dan isi `APP_URL` dengan URL tunnel itu.

4. Daftarkan webhook di dashboard Midtrans, menu **Settings > Payment > Notification URL**:

```text
https://<url-tunnel>/api/v1/payments/midtrans/webhook
```

5. Periksa konfigurasi dan kredensial:

```powershell
docker compose exec php php artisan midtrans:configure --check
docker compose exec php php artisan midtrans:configure --ping
```

`--check` menampilkan status tanpa mengubah `.env`; `--ping` memanggil API Midtrans untuk memastikan kunci benar (tidak menampilkan kunci).

6. Jalankan Mobile dengan API asli (bukan data tiruan):

```powershell
flutter run
```

7. Uji alur: buat order, pilih **Pembayaran Otomatis (Midtrans)**, bayar lewat simulator Sandbox, lalu pastikan pembayaran berubah menjadi `paid` dan order menjadi `queued`. Setiap notifikasi webhook yang mengubah status dicatat di tabel `activity_logs`.

Catatan: mode Sandbox tidak memotong uang sungguhan. Untuk production, isi kunci production dan ubah `MIDTRANS_IS_PRODUCTION=true`, lalu daftarkan URL webhook HTTPS publik.


## Test

```powershell
docker compose exec php php artisan test
```

## Masalah umum

| Gejala | Penyebab dan jalan keluar |
| --- | --- |
| `laravel.log could not be opened ... Permission denied` | File dibuat oleh root. Jalankan `docker compose restart php` (izin diperbaiki saat start). Untuk perintah yang menulis file, pakai `docker compose exec -u www-data php ...` |
| Port 80, 443, atau 8000 sudah dipakai | Hentikan program lain yang memakainya (misalnya IIS atau Laragon), lalu `docker compose up -d` lagi |
| `Class "Laravel\Sanctum\HasApiTokens" not found` | Jalankan `docker compose exec php composer update laravel/sanctum` |
| `Order API: CREDENTIAL_KEY belum diset` | Isi `CREDENTIAL_KEY` di `src/.env`, lalu `config:clear` |
| `Pembayaran online belum dikonfigurasi` atau webhook selalu 403 | Jalankan `docker compose exec php php artisan midtrans:configure`, lalu daftarkan URL webhook di dashboard Midtrans |
| Mobile gagal konek | Pastikan `docker compose ps` menunjukkan `nginx` Running dan buka `http://localhost:8000/up` |
