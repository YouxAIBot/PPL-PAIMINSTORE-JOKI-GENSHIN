<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class GatewayPaymentController extends Controller
{
    public function store(Request $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)->firstOrFail();

        if ($order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages(['order' => ['Pesanan tidak menunggu pembayaran.']]);
        }

        $serverKey = (string) config('services.midtrans.server_key');
        $clientKey = (string) config('services.midtrans.client_key');
        if ($serverKey === '' || $clientKey === '') {
            throw ValidationException::withMessages(['payment' => ['Pembayaran online belum dikonfigurasi.']]);
        }

        $payment = DB::transaction(function () use ($order): Payment {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = $locked->payments()
                ->where('method', PaymentMethod::Gateway->value)
                ->where('status', PaymentStatus::Pending->value)
                ->latest('id')->first();

            return $existing ?? $locked->payments()->create([
                'method' => PaymentMethod::Gateway,
                'gateway_ref' => $locked->order_no,
                'amount' => $locked->total_amount,
                'status' => PaymentStatus::Pending,
            ]);
        });

        $baseUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->post(rtrim($baseUrl, '/').'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $order->order_no,
                    'gross_amount' => (int) $order->total_amount,
                ],
                'customer_details' => [
                    'first_name' => $request->user()->name,
                    'email' => $request->user()->email,
                ],
                'callbacks' => [
                    'finish' => rtrim((string) config('app.url'), '/').'/payment/finish',
                ],
            ]);

        if (! $response->successful() || ! $response->json('token')) {
            report(new \RuntimeException('Midtrans Snap request failed: HTTP '.$response->status()));
            throw ValidationException::withMessages(['payment' => ['Gagal membuat transaksi pembayaran. Coba lagi.']]);
        }

        return response()->json(['data' => [
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'snap_token' => $response->json('token'),
            'redirect_url' => $response->json('redirect_url'),
            'client_key' => $clientKey,
        ]], 201);
    }

    public function status(Request $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)
            ->with('latestPayment')->firstOrFail();
        $payment = $order->latestPayment;

        return response()->json(['data' => [
            'status' => $payment?->status?->value ?? 'pending',
            'order_status' => $order->status?->value,
            'method' => $payment?->method?->value,
            'paid_at' => $payment?->paid_at?->toIso8601String(),
        ]]);
    }
}
