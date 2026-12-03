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
        $serverKey = (string) config('services.midtrans.server_key');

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

        $baseUrl = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post($baseUrl . '/v2/' . $order->order_no . '/refund', [
                'refund_key' => 'refund-' . $payment->getKey() . '-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)),
                'amount' => (int) round($amount),
                'reason' => 'Refund dari panel admin',
            ]);

        if ($response->failed() || $response->json('status_code') !== '200') {
            throw ValidationException::withMessages([
                'refunded_amount' => 'Refund Midtrans gagal: ' . $response->json('status_message', $response->body()),
            ]);
        }
    }
}
