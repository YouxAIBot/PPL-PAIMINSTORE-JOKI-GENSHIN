# Kontrak API Iterasi 2 (dipakai aplikasi Mobile)

Dokumen ini daftar endpoint yang dipanggil aplikasi Mobile untuk fitur Iterasi 2. Kode Mobile sudah mengikuti kontrak ini, jadi Backend cukup membuat endpoint dengan bentuk yang sama.

Aturan umum sama dengan Iterasi 1:

- Prefix `/api/v1`, semua endpoint di bawah butuh token Bearer (grup `auth:sanctum` dan `not.banned`).
- Jawaban dibungkus `{"data": ...}`. Validasi gagal: 422 dengan `message` dan `errors` berbahasa Indonesia.
- Waktu dalam ISO 8601 (contoh `2026-12-03T09:00:00+07:00`). Uang integer rupiah.
- Pengguna hanya boleh mengakses data miliknya. Data orang lain dijawab 404.
- File diunggah sebagai `multipart/form-data`. Gambar: `image`, maksimal 5 MB.

## 1. Tambahan di data Order

Semua jawaban order (`POST /orders`, `GET /orders`, `GET /orders/{no}`) mendapat objek `payment` dari pembayaran terakhir order itu, atau `null` jika belum ada:

```json
{
  "order_no": "PMS-2026-001",
  "status": "pending_payment",
  "total_amount": 175000,
  "package": {"id": 5, "name": "Fontaine 100%"},
  "queue_position": null,
  "expires_at": "2026-12-04T09:00:00+07:00",
  "created_at": "2026-12-03T09:00:00+07:00",
  "uid": "819204512",
  "server": "asia",
  "payment": {"method": "manual", "status": "pending"}
}
```

`uid` dan `server` diambil dari `order_game_accounts` dan dipakai di layar ringkasan pembayaran. Kredensial (username dan password game) tetap tidak boleh ikut. `created_at` dipakai untuk tanggal di daftar pesanan.

| `payment.method` | `payment.status` | Arti di aplikasi |
| --- | --- | --- |
| `manual` | `pending` | Menunggu verifikasi admin |
| `manual` | `failed` | Bukti ditolak, pengguna bisa unggah ulang atau bayar online |
| `gateway` atau `manual` | `paid` | Lunas, tombol invoice muncul |
| `gateway` atau `manual` | `refunded` | Dana dikembalikan |

`POST /orders` sekarang menerima field opsional `attachment` (gambar). Simpan ke `order_game_accounts.attachment_url`.

## 2. Chat pengguna dan admin

Satu pengguna punya satu percakapan (`conversations.user_id` unik). Buat percakapan otomatis saat pertama kali dibutuhkan.

Bentuk pesan:

```json
{
  "id": 12,
  "body": "Halo admin",
  "sender": "user",
  "order_no": "PMS-2026-001",
  "attachment_url": "https://.../chat/abc.jpg",
  "created_at": "2026-12-03T09:00:00+07:00",
  "read_at": null
}
```

`sender` bernilai `user` jika `sender_id` milik pemilik percakapan, selain itu `admin`. `order_no` dan `attachment_url` boleh `null`. `read_at` pada pesan pengguna diisi saat admin membuka percakapan di panel, dan dipakai untuk tanda "Dibaca".

| Metode | Path | Isi | Jawaban |
| --- | --- | --- | --- |
| GET | `/chat/messages` | query opsional `after_id` | `{"data": [pesan, ...]}` urut `id` naik. Tanpa `after_id`: 50 pesan terakhir. Dengan `after_id`: hanya pesan yang `id`-nya lebih besar |
| POST | `/chat/messages` | multipart: `body` (opsional, maks 2000), `attachment` (gambar, opsional), `order_no` (opsional, harus order milik pengguna) | 201 `{"data": pesan}`. Tolak 422 jika `body` dan `attachment` dua-duanya kosong. Kolom `messages.body` wajib, jadi simpan string kosong jika hanya gambar |
| POST | `/chat/read` | - | Tandai semua pesan admin dibaca (`read_at`), `conversations.user_unread = 0` |
| GET | `/chat/unread-count` | - | `{"data": {"count": 3}}` |

Saat pengguna mengirim pesan, naikkan `admin_unread` dan isi `last_message_at`. Saat admin membalas dari panel, naikkan `user_unread` dan buat notifikasi (bagian 3).

Aplikasi memanggil `/chat/messages` (50 pesan terakhir) tiap 4 detik selama layar chat terbuka supaya tanda "Dibaca" ikut diperbarui, dan `/chat/unread-count` tiap 30 detik untuk lencana. Kalau nanti memakai Laravel Reverb, cukup Mobile yang diganti, endpoint ini tetap dipakai untuk riwayat.

## 3. Notifikasi dalam aplikasi

Pakai notifikasi database Laravel (tabel `notifications`). Isi kolom `data` minimal `title`, `body`, dan `order_no` (boleh `null`).

Bentuk notifikasi:

```json
{
  "id": "9b1c...uuid",
  "title": "Pembayaran diterima",
  "body": "Pesanan #PMS-2026-001 sudah masuk antrean.",
  "order_no": "PMS-2026-001",
  "read_at": null,
  "created_at": "2026-12-03T09:00:00+07:00"
}
```

| Metode | Path | Jawaban |
| --- | --- | --- |
| GET | `/notifications` | `{"data": [notifikasi, ...]}` terbaru dulu, maksimal 50 |
| POST | `/notifications/{id}/read` | 200 |
| POST | `/notifications/read-all` | 200 |
| GET | `/notifications/unread-count` | `{"data": {"count": 2}}` |

Kapan membuat notifikasi: pembayaran lunas, bukti transfer disetujui atau ditolak, order mulai dikerjakan, order selesai, refund diproses, dan admin membalas chat.

## 4. Transfer manual

| Metode | Path | Isi | Jawaban |
| --- | --- | --- | --- |
| GET | `/payments/manual-info` | - | `{"data": {"qris_url": "http://.../storage/qris/x.png" atau null, "bank_name": "BCA", "account_number": "1234567890", "account_name": "Paiminstore"}}`. Diatur admin di menu QRIS & Rekening. Rekening berisi teks kosong kalau hanya memakai QRIS |
| POST | `/orders/{no}/payments/manual` | multipart: `proof` (gambar, wajib) | 201 `{"data": {"status": "pending"}}` |

Aturan `POST /orders/{no}/payments/manual`:

- Hanya untuk order `pending_payment` milik pengguna. Selain itu 422.
- Tolak 422 jika sudah ada pembayaran manual `pending` untuk order itu.
- Simpan baris `payments`: `method = manual`, `status = pending`, `amount = total_amount`, `proof_url` = lokasi file. `gateway_ref` unik dan wajib, isi misalnya `MANUAL-{order_no}-{timestamp}`.
- Admin menyetujui dari panel: pembayaran `paid`, `verified_by` diisi, order menjadi `queued` dengan `paid_at`. Admin menolak: pembayaran `failed`. Keduanya membuat notifikasi.

## 5. Refund

Tidak ada endpoint baru untuk Mobile. Setelah admin memproses refund di panel, pembayaran berstatus `refunded` dan order `cancelled`. Mobile membacanya lewat objek `payment` di data order.

## 6. Invoice

| Metode | Path | Jawaban |
| --- | --- | --- |
| GET | `/orders/{no}/invoice-link` | `{"data": {"url": "https://.../invoices/PMS-2026-001?expires=...&signature=..."}}` |

- Hanya untuk order milik pengguna yang pembayarannya `paid` (atau status `queued`, `in_progress`, `completed`). Selain itu 422.
- `url` adalah signed URL sementara (misalnya 15 menit) yang menghasilkan PDF tanpa token Bearer, karena aplikasi membukanya di browser HP. Buat dengan `URL::temporarySignedRoute` dan rute web yang memakai middleware `signed`.
- Isi PDF: nomor order, tanggal bayar, nama pengguna, paket, metode bayar, total. Panel admin sudah memakai paket PDF, pakai paket yang sama.

## 7. Notifikasi push (belum)

Notifikasi push lewat Firebase Cloud Messaging butuh proyek Firebase milik tim. Setelah proyek ada, Mobile akan mengirim token perangkat ke:

| Metode | Path | Isi |
| --- | --- | --- |
| POST | `/me/device-tokens` | `token`, `platform` (`android`) |
| DELETE | `/me/device-tokens/{token}` | saat logout |

Tabel `device_tokens` sudah ada. Notifikasi di bagian 3 nanti dikirim juga sebagai push ke token milik pengguna.

## 8. Joki Explore Map (per daerah / per persen)

Kategori `joki-explore-map` tidak memakai paket lagi. Pengguna memilih wilayah, lalu memesan **per daerah** (cukup pilih daerah tanpa mengisi progres, harga tetap, ditujukan untuk daerah dengan progres maksimal 60% dan dicek admin saat menyetujui) atau **per persen** (`(100 − progres) × harga per persen`, untuk progres berapa pun). Harga selalu dihitung ulang di server.

| Wilayah | Per daerah | Per persen |
| --- | --- | --- |
| Mondstadt | 35.000 | 500 |
| Liyue | 35.000 | 500 |
| Inazuma | 40.000 | 1.000 |
| Sumeru | 45.000 | 1.500 |
| Fontaine | 45.000 | 1.500 |
| Natlan | 45.000 | 2.000 |
| Nod-Krai | 45.000 | 2.000 |
| Snezhnaya | 50.000 | 2.500 |

Harga dan daftar daerah bisa diubah admin di panel, menu **Katalog → Wilayah Explore**.

| Metode | Path | Isi / Jawaban |
| --- | --- | --- |
| GET | `/explore/regions` | `{"data":[{"id","name","slug","price_per_area","price_per_percent","max_area_progress":60,"areas":[{"id","name"}]}]}` |
| POST | `/orders/explore` (multipart, maks 10 per menit) | `region_id`, `mode` (`area`/`percent`), `items[i][area_id]`, `items[i][progress]` (0–99, wajib hanya untuk `mode=percent`, abaikan untuk `mode=area`), `uid`, `server`, `game_username`, `game_password`, `notes?`, `attachment?`, `accept_disclaimer=1` → 201 `OrderResource` |

Aturan validasi (422): daerah harus milik wilayah itu dan aktif, tidak boleh dobel, maksimal 30 daerah, dan pada `mode=percent` progres sekarang wajib diisi. Pada `mode=area` progres tidak dikirim dan disimpan `null`.

### Alur persetujuan admin

1. Order explore dibuat dengan status API `awaiting_admin` ("Menunggu Admin"), `expires_at: null`. Di database status tetap `pending_payment` + `requires_approval=true` + `approved_at=null`.
2. Server otomatis mengirim pesan ringkasan pesanan ke chat atas nama pengguna.
3. Selama `awaiting_admin`, `POST /orders/{no}/pay/gateway` dan `/pay/manual` menjawab 422 "Pesanan masih menunggu persetujuan admin". Order ini tidak ikut dibatalkan otomatis.
4. Admin membuka pesanan di panel → aksi **Setujui Explore** (boleh mengubah total, minimal 1.000) atau **Tolak Explore** (status jadi `cancelled`).
5. Setelah disetujui: status API menjadi `pending_payment`, batas bayar 24 jam dihitung dari `approved_at`, muncul pesan chat bertipe `payment_request`, dan pengguna mendapat notifikasi "Pesanan disetujui".

### Perubahan bentuk data

- `OrderResource`: `status` bisa `awaiting_admin`; `package` menjadi `{"id": null, "name": "Explore Sumeru (Per Persen)"}` untuk order explore; field baru `explore: {"mode", "items":[{"area","progress","price"}]}` (`progress` bernilai `null` untuk per daerah) pada detail order.
- `MessageResource`: field baru `type` (`text` atau `payment_request`) dan `order: {"order_no","status","total_amount"}`. Aplikasi menampilkan pesan `payment_request` sebagai kartu dengan tombol **Bayar Sekarang**.
- `GET /chat/messages` tanpa `after_id` sekarang mengembalikan 50 pesan **terbaru** (urut lama → baru). Sebelumnya yang terambil 50 pesan terlama.

Catatan: API FastAPI (`backend/api`) belum mendukung fitur ini.

## 9. Verifikasi email

Pelanggan wajib memverifikasi email sebelum mendapat token. Akun booster dan admin dibuat admin, jadi tidak perlu.

| Metode | Path | Isi | Jawaban |
| --- | --- | --- | --- |
| POST | `/auth/register` | seperti sebelumnya | 201, lalu kode 6 digit dikirim ke email. Tidak ada token |
| POST | `/auth/email/verify` | `email`, `code`, `device_name?` | 200 `{"data": {"token", "user"}}`. Kode salah atau kedaluwarsa: 422 `errors.code` |
| POST | `/auth/email/resend` | `email` | Selalu 200, terdaftar atau tidak |
| POST | `/auth/login` | seperti sebelumnya | Belum diverifikasi: 403 `{"code": "email_unverified", "message"}`, dan kode dikirim otomatis |

Kode berlaku 10 menit, terkunci setelah 5 kali salah, jeda kirim ulang 60 detik, paling banyak 5 kode per jam per akun. Yang disimpan di tabel `email_verification_codes` hanya hash-nya.

Catatan: API FastAPI (`backend/api`) belum mendukung verifikasi ini.

## 10. Reset password, ulasan, leaderboard, dan foto profil

| Metode | Path | Isi | Jawaban |
| --- | --- | --- | --- |
| POST | `/auth/password/forgot` | `email` | Selalu 200, terdaftar atau tidak. Kode dikirim ke email pelanggan aktif |
| POST | `/auth/password/reset` | `email`, `code`, `password`, `password_confirmation` | 200. Semua token dicabut. Kode salah atau kedaluwarsa: 422 `errors.code` |
| POST | `/orders/{no}/review` | `rating` (1-5), `comment?` (maks 1000) | 201. Pesanan belum selesai atau sudah diulas: 422 |
| GET | `/leaderboard?period=` | `all` (default), `monthly`, `weekly` | `{"data": {"period", "items": [{"rank","name","total_spent","order_count","is_me"}], "me"}}`, paling banyak 50 baris |
| PUT | `/me/leaderboard` | `show` (boolean) | `{"data": {"show_on_leaderboard"}}` |
| POST | `/me/avatar` | multipart `avatar` (JPG, PNG, WEBP, maks 2 MB) | Data profil terbaru |

- `OrderResource` punya field baru `review: {"rating", "comment"} | null`.
- Leaderboard menghitung pesanan `completed` dikurangi refund, sejak reset terakhir dari panel. Nama pengguna yang memilih anonim dikirim sebagai `Anonim`.
- `attachment_url` chat dan `avatar_url` memakai alamat server yang dipakai aplikasi, bukan `APP_URL`.
- Aturan kode reset sama dengan kode verifikasi email (bagian 9).
