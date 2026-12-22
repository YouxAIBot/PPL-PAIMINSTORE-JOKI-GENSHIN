# Paiminstore Mobile (Flutter)

Aplikasi Android untuk Pengguna Paiminstore Joki Genshin.

## Menjalankan

Dengan API Laravel asli (default, Docker harus menyala). Bisa lewat tombol Run di editor atau:

```powershell
flutter run
```

Dengan data tiruan, tanpa backend:

```powershell
flutter run --dart-define=USE_FAKE=true
```

Alamat default `http://10.0.2.2:8000/api/v1` hanya untuk emulator Android. Dari HP fisik, tambahkan `--dart-define=API_URL=http://IP-LAPTOP:8000/api/v1` dan pastikan HP dan laptop berada di jaringan yang sama.

## Pembayaran Midtrans

Layar ringkasan pembayaran memakai `webview_flutter` untuk membuka `redirect_url` Snap yang dibuat backend.

Agar pembayaran Midtrans benar-benar aktif:

1. Backend harus sudah dijalankan dengan Docker dan kunci Midtrans sudah diisi (`backend/README.md`, bagian **Mengaktifkan Midtrans**).
2. Jalankan aplikasi tanpa `USE_FAKE=true`.
3. Pilih **Pembayaran Otomatis (Midtrans)**. WebView membuka halaman Snap; setelah selesai, aplikasi memanggil `GET /orders/{no}/payment` sampai statusnya `paid` atau gagal.
4. Status akhir yang diharapkan: pembayaran `paid` dan order `queued`. Konfirmasi ini berasal dari webhook Midtrans ke backend, bukan dari aplikasi.

WebView menganggap URL yang mengandung `/payment/finish` sebagai berhasil, lalu memeriksa status ke backend. URL `/payment/error` dan `/payment/unfinish` dianggap belum berhasil.

## Sebelum commit

```powershell
flutter analyze
flutter test
```
