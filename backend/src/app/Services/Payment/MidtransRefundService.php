<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Refund Midtrans (DFD proses 3.5).
 *
 * Panel admin hanya boleh melepas dana lewat API Midtrans untuk pembayaran
 * gateway. Pembayaran manual tetap diselesaikan internal tanpa panggilan API.
 */
class MidtransRefundService
{
    public function refund(Payment $payment, float $amount): void
    {
        $serverKey = trim((string) config('services.midtrans.server_key'));

        if ($serverKey === '') {
            throw ValidationException::withMessages([
                'refunded_amount' => 'Server key Midtrans belum diatur.',
            ]);
        }

        $order = $payment->order()->first();
        if (! $order) {
            throw ValidationException::withMessages([
                'refunded_amount' => 'Order pembayaran tidak ditemukan.',
            ]);
        }

        // gateway_ref adalah order_id yang dikirim ke Midtrans saat membuat Snap.
        $midtransOrderId = (string) ($payment->gateway_ref ?: $order->order_no);

        $baseUrl = filter_var(config('services.midtrans.is_production'), FILTER_VALIDATE_BOOLEAN)
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post($baseUrl . '/v2/' . $midtransOrderId . '/refund', [
                    'refund_key' => 'refund-' . $payment->getKey() . '-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)),
                    'amount' => (int) round($amount),
                    'reason' => 'Refund dari panel admin',
                ]);
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'refunded_amount' => 'Gagal menghubungi Midtrans. Periksa koneksi server lalu coba lagi.',
            ]);
        }

        $statusCode = (string) $response->json('status_code', '');

        if ($response->failed() || ! in_array($statusCode, ['200', '201'], true)) {
            $message = (string) $response->json('status_message', $response->body());

            if ($response->status() === 404) {
                $message = 'Transaksi Midtrans tidak ditemukan untuk pembayaran ini.';
            }

            throw ValidationException::withMessages([
                'refunded_amount' => 'Refund Midtrans gagal: ' . $message,
            ]);
        }
    }
}
