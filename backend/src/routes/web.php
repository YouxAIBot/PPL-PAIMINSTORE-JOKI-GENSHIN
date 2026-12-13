<?php

use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Illuminate\Support\Facades\Response;
use App\Http\Controllers\Api\V1\Order\InvoiceController;

/* NOTE: Do Not Remove
/ Livewire asset handling if using sub folder in domain
*/

Livewire::setUpdateRoute(function ($handle) {
    return Route::post(config('app.asset_prefix') . '/livewire/update', $handle);
});

Livewire::setScriptRoute(function ($handle) {
    return Route::get(config('app.asset_prefix') . '/livewire/livewire.js', $handle);
});
/*
/ END
*/
Route::get('/', function () {
    return view('welcome');
});

Route::get('/invoices/{orderNo}', [InvoiceController::class, 'show'])
    ->middleware('signed')
    ->name('invoices.show');

// Halaman tujuan Snap setelah pembayaran. Aplikasi Mobile menangkap URL ini
// di WebView, tetapi halaman tetap tersedia untuk pembayaran lewat browser.
Route::view('/payment/finish', 'payment.result', [
    'title' => 'Pembayaran Selesai',
    'message' => 'Pembayaran sudah diterima. Silakan kembali ke aplikasi Paiminstore dan buka menu Pesanan.',
])->name('payment.finish');

Route::view('/payment/error', 'payment.result', [
    'title' => 'Pembayaran Gagal',
    'message' => 'Pembayaran tidak berhasil. Silakan kembali ke aplikasi Paiminstore dan coba lagi.',
])->name('payment.error');

Route::view('/payment/unfinish', 'payment.result', [
    'title' => 'Pembayaran Belum Selesai',
    'message' => 'Pembayaran belum diselesaikan. Silakan kembali ke aplikasi Paiminstore dan lanjutkan pembayaran.',
])->name('payment.unfinish');
