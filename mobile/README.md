# Paiminstore Mobile (Flutter)

Aplikasi Android untuk Pengguna Paiminstore Joki Genshin.

## Menjalankan

Data tiruan (default, tidak perlu backend):

```powershell
flutter run
```

Dengan API Laravel asli:

```powershell
flutter run --dart-define=USE_FAKE=false --dart-define=API_URL=http://10.0.2.2:8000/api/v1
```

Dari HP fisik, ganti `10.0.2.2` dengan IP laptop dan pastikan HP dan laptop berada di jaringan yang sama.

## Pembayaran Midtrans

Layar ringkasan pembayaran memakai `webview_flutter` untuk membuka `redirect_url` Snap yang dibuat backend.

Agar pembayaran Midtrans benar-benar aktif:

1. Backend harus sudah dijalankan dengan Docker dan kunci Midtrans sudah diisi (`backend/README.md`, bagian **Mengaktifkan Midtrans**).
2. Jalankan aplikasi dengan `--dart-define=USE_FAKE=false` seperti di atas.
3. Pilih **Pembayaran Otomatis (Midtrans)**. WebView membuka halaman Snap; setelah selesai, aplikasi memanggil `GET /orders/{no}/payment` sampai statusnya `paid` atau gagal.
4. Status akhir yang diharapkan: pembayaran `paid` dan order `queued`. Konfirmasi ini berasal dari webhook Midtrans ke backend, bukan dari aplikasi.

WebView menganggap URL yang mengandung `/payment/finish` sebagai berhasil, lalu memeriksa status ke backend. URL `/payment/error` dan `/payment/unfinish` dianggap belum berhasil.

## Sebelum commit

```powershell
flutter analyze
flutter test
```
