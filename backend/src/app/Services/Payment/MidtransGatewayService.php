<?php

namespace App\Services\Payment;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pembuatan transaksi Midtrans Snap (DFD proses 3.1).
 *
 * Token Snap disimpan di cache selama 23 jam supaya pengguna yang membuka
 * halaman pembayaran berulang kali tidak membuat order_id Midtrans baru.
 * Order ID Midtrans memakai payments.gateway_ref yang unik per percobaan.
 */
class MidtransGatewayService
{
    private const SANDBOX_URL = 'https://app.sandbox.midtrans.com';

    private const PRODUCTION_URL = 'https://app.midtrans.com';

    public function isConfigured(): bool
    {
        return $this->serverKey() !== '' && $this->clientKey() !== '';
    }

    public function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => ['Pembayaran online belum dikonfigurasi. Jalankan php artisan midtrans:configure.'],
            ]);
        }
    }

    /**
     * Ambil pembayaran gateway yang masih menunggu, atau buat yang baru.
     * gateway_ref unik per percobaan agar order yang pernah gagal bisa dibayar ulang.
     */
    public function paymentFor(Order $order): Payment
    {
        return DB::transaction(function () use ($order): Payment {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = $locked->payments()
                ->where('method', PaymentMethod::Gateway->value)
                ->where('status', PaymentStatus::Pending->value)
                ->latest('id')
                ->first();

            if ($existing) {
                return $existing;
            }

            return $locked->payments()->create([
                'method' => PaymentMethod::Gateway,
                'gateway_ref' => substr(
                    $locked->order_no.'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)),
                    0,
                    50,
                ),
                'amount' => $locked->total_amount,
                'status' => PaymentStatus::Pending,
            ]);
        });
    }

    /**
     * @return array{method: string, status: string, snap_token: string, redirect_url: string|null, client_key: string}
     */
    public function createTransaction(Order $order, Payment $payment, User $user): array
    {
        $this->assertConfigured();

        $cacheKey = $this->cacheKey($payment);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && is_string($cached['snap_token'] ?? null) && $cached['snap_token'] !== '') {
            return $this->response($payment, $cached['snap_token'], $cached['redirect_url'] ?? null);
        }

        try {
            $response = Http::withBasicAuth($this->serverKey(), '')
                ->acceptJson()
                ->timeout(20)
                ->post($this->baseUrl().'/snap/v1/transactions', [
                    'transaction_details' => [
                        'order_id' => $payment->gateway_ref,
                        'gross_amount' => (int) round((float) $order->total_amount),
                    ],
                    'customer_details' => [
                        'first_name' => $user->name,
                        'email' => $user->email,
                    ],
                    'callbacks' => [
                        'finish' => rtrim((string) config('app.url'), '/').'/payment/finish',
                    ],
                ]);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages([
                'payment' => ['Gagal menghubungi Midtrans. Periksa koneksi server lalu coba lagi.'],
            ]);
        }

        // 406 = order_id Midtrans sudah dipakai transaksi yang masih aktif.
        // Jangan buat order_id baru: pengguna bisa membayar dua kali.
        if ($response->status() === 406) {
            throw ValidationException::withMessages([
                'payment' => ['Transaksi pembayaran sebelumnya masih aktif. Selesaikan pembayaran yang sudah dibuka atau coba lagi nanti.'],
            ]);
        }

        if (! $response->successful() || ! $response->json('token')) {
            report(new \RuntimeException('Midtrans Snap request failed: HTTP '.$response->status()));
            throw ValidationException::withMessages(['payment' => ['Gagal membuat transaksi pembayaran. Coba lagi.']]);
        }

        $token = (string) $response->json('token');
        $redirectUrl = $response->json('redirect_url');

        Cache::put($cacheKey, [
            'snap_token' => $token,
            'redirect_url' => is_string($redirectUrl) ? $redirectUrl : null,
        ], now()->addHours(23));

        return $this->response($payment, $token, is_string($redirectUrl) ? $redirectUrl : null);
    }

    /** Hapus token yang tersimpan setelah pembayaran selesai atau kedaluwarsa. */
    public function forget(Payment $payment): void
    {
        Cache::forget($this->cacheKey($payment));
    }

    /**
     * @return array{method: string, status: string, snap_token: string, redirect_url: string|null, client_key: string}
     */
    private function response(Payment $payment, string $token, ?string $redirectUrl): array
    {
        return [
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'snap_token' => $token,
            'redirect_url' => $redirectUrl,
            'client_key' => $this->clientKey(),
        ];
    }

    private function cacheKey(Payment $payment): string
    {
        return 'midtrans:snap:'.$payment->getKey();
    }

    private function serverKey(): string
    {
        return trim((string) config('services.midtrans.server_key'));
    }

    private function clientKey(): string
    {
        return trim((string) config('services.midtrans.client_key'));
    }

    private function baseUrl(): string
    {
        return filter_var(config('services.midtrans.is_production'), FILTER_VALIDATE_BOOLEAN)
            ? self::PRODUCTION_URL
            : self::SANDBOX_URL;
    }
}
