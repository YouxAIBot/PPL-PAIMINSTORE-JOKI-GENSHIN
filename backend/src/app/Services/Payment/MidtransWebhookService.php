<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Audit\ActivityLogger;

/**
 * Penerima webhook Midtrans (DFD proses 3.2).
 *
 * Aturan (dokumen fondasi bagian 5.3):
 *  - verifikasi signature SHA-512: sha512(order_id + status_code + gross_amount + server_key);
 *  - idempoten: pembayaran berstatus final tidak boleh berubah lagi (kecuali paid -> refunded);
 *  - settlement/capture -> paid + order queued; deny/cancel/failure/expire -> failed + order cancelled;
 *  - refund -> refunded + order cancelled;
 *  - nominal notifikasi harus sama dengan nominal pembayaran;
 *  - setiap penerimaan dicatat ke activity_logs.
 */
class MidtransWebhookService
{
    public function __construct(
        private ActivityLogger $activityLogger,
        private MidtransGatewayService $gateway,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  payload notifikasi Midtrans yang sudah divalidasi
     * @param  string|null  $ip  IP pengirim untuk audit
     * @return array{code: int, body: array<string, mixed>}
     */
    public function process(array $payload, ?string $ip = null): array
    {
        if (! $this->signatureIsValid($payload)) {
            return ['code' => 403, 'body' => ['message' => 'Signature tidak valid']];
        }

        // Cari pembayaran lebih dulu: order_id Midtrans adalah gateway_ref,
        // yang bisa berbeda dari order_no bila pengguna membayar ulang.
        $payment = $this->findGatewayPayment($payload);
        $order = $payment?->order;

        if (! $order) {
            $order = Order::query()->where('order_no', $payload['order_id'])->first();
        }

        if (! $order) {
            return ['code' => 404, 'body' => ['message' => 'Order tidak ditemukan']];
        }

        $payment ??= $this->resolvePayment($order, $payload);

        if (! $payment) {
            return ['code' => 404, 'body' => ['message' => 'Pembayaran tidak ditemukan']];
        }

        // Idempotensi: status final tidak boleh berubah lagi oleh notifikasi ulang.
        // Pengecualian: pembayaran paid masih boleh berubah menjadi refunded.
        $target = $this->mapStatus($payload);

        if ($payment->status->isFinal() && ! $this->canMoveFromFinal($payment->status, $target)) {
            return [
                'code' => 200,
                'body' => ['message' => 'Pembayaran sudah diproses sebelumnya', 'changed' => false],
            ];
        }

        // Notifikasi pending: belum ada perubahan status, tetap dibalas 200 agar Midtrans berhenti mengulang.
        if ($target === null) {
            return ['code' => 200, 'body' => ['message' => 'Menunggu pembayaran', 'changed' => false]];
        }

        if (! $this->amountMatches($payment, $payload)) {
            return ['code' => 422, 'body' => ['message' => 'Nominal tidak sesuai']];
        }

        $payment->status = $target;
        if ($target === PaymentStatus::Paid) {
            $payment->paid_at = now();
        }
        $payment->save();

        // Token Snap tidak diperlukan lagi setelah pembayaran berstatus final.
        $this->gateway->forget($payment);

        $orderChanged = false;
        if ($target === PaymentStatus::Refunded && $order->status !== OrderStatus::Cancelled) {
            $order->status = OrderStatus::Cancelled;
            $order->cancel_reason = 'Pembayaran direfund';
            $orderChanged = true;
        } elseif ($order->status === OrderStatus::PendingPayment) {
            if ($target === PaymentStatus::Paid) {
                $order->status = OrderStatus::Queued;
                $order->paid_at = now();
                $orderChanged = true;
            } elseif ($target === PaymentStatus::Failed) {
                $order->status = OrderStatus::Cancelled;
                $order->cancel_reason = 'Pembayaran gagal (' . $payload['transaction_status'] . ')';
                $orderChanged = true;
            }
        }
        if ($orderChanged) {
            $order->save();
        }

        if ($target === PaymentStatus::Paid) {
            $order->user->notify(new \App\Notifications\OrderStatusNotification(
                'Pembayaran diterima',
                'Pesanan #'.$order->order_no.' sudah masuk antrean.',
                $order->order_no,
            ));
        }

        $this->activityLogger->record(
            actorId: null,
            action: 'payment.webhook',
            entityType: 'payment',
            entityId: $payment->getKey(),
            meta: [
                'order_no' => $order->order_no,
                'transaction_status' => $payload['transaction_status'],
                'transaction_id' => $payload['transaction_id'] ?? null,
                'payment_status' => $target->value,
                'order_status' => $order->status->value,
            ],
            ip: $ip,
        );

        return ['code' => 200, 'body' => ['message' => 'OK', 'changed' => true]];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signatureIsValid(array $payload): bool
    {
        // Sejak 28 Okt 2026 Midtrans memakai Signature Secret Key. Akun lama nilainya sama dengan Server Key.
        $serverKey = trim((string) (config('services.midtrans.signature_key') ?: config('services.midtrans.server_key')));

        // Kunci belum diisi di .env: semua notifikasi ditolak, tidak ada jalan pintas.
        if ($serverKey === '') {
            return false;
        }

        $expected = hash(
            'sha512',
            $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $serverKey
        );

        return hash_equals($expected, (string) $payload['signature_key']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findGatewayPayment(array $payload): ?Payment
    {
        $references = [];
        if (! empty($payload['transaction_id'])) {
            $references[] = (string) $payload['transaction_id'];
        }
        $references[] = (string) $payload['order_id'];

        foreach (array_unique($references) as $reference) {
            $payment = Payment::query()
                ->where('gateway_ref', $reference)
                ->where('method', PaymentMethod::Gateway->value)
                ->latest('id')
                ->first();

            if ($payment) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function amountMatches(Payment $payment, array $payload): bool
    {
        if (! is_numeric($payload['gross_amount'])) {
            return false;
        }

        return abs(round((float) $payment->amount, 2) - round((float) $payload['gross_amount'], 2)) < 0.01;
    }

    /**
     * Cadangan untuk pembayaran lama yang gateway_ref-nya tidak sama dengan order_id Midtrans.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolvePayment(Order $order, array $payload): ?Payment
    {
        $payments = $order->payments()->where('method', PaymentMethod::Gateway->value);

        if (! empty($payload['transaction_id'])) {
            $payment = (clone $payments)
                ->where('gateway_ref', $payload['transaction_id'])
                ->latest('id')
                ->first();

            if ($payment) {
                return $payment;
            }
        }

        return $payments->latest('id')->first();
    }

    private function canMoveFromFinal(PaymentStatus $current, ?PaymentStatus $target): bool
    {
        return $current === PaymentStatus::Paid && $target === PaymentStatus::Refunded;
    }

    /**
     * Pemetaan status transaksi Midtrans ke payments.status.
     * Mengembalikan null untuk notifikasi yang belum menentukan (pending/challenge/partial refund).
     *
     * @param  array<string, mixed>  $payload
     */
    private function mapStatus(array $payload): ?PaymentStatus
    {
        $transactionStatus = $payload['transaction_status'];
        $fraudStatus = $payload['fraud_status'] ?? null;

        if ($fraudStatus === 'deny') {
            return PaymentStatus::Failed;
        }

        if ($transactionStatus === 'capture' && $fraudStatus === 'challenge') {
            return null;
        }

        if (in_array($transactionStatus, ['settlement', 'capture'], true)) {
            return PaymentStatus::Paid;
        }

        if ($transactionStatus === 'refund') {
            return PaymentStatus::Refunded;
        }

        if (in_array($transactionStatus, ['deny', 'cancel', 'failure', 'expire'], true)) {
            return PaymentStatus::Failed;
        }

        return null;
    }
}
