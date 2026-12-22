<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\StoreManualPaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentSetting;
use App\Services\Storage\PublicUrl;
use App\Services\Storage\R2Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManualPaymentController extends Controller
{
    public function info(Request $request): JsonResponse
    {
        $setting = PaymentSetting::current();

        return response()->json([
            'data' => [
                'qris_url' => PublicUrl::for($setting->qrisUrl(), $request),
                'bank_name' => (string) $setting->bank_name,
                'account_number' => (string) $setting->account_number,
                'account_name' => (string) $setting->account_name,
            ],
        ]);
    }

    public function store(StoreManualPaymentRequest $request, string $orderNo): JsonResponse
    {
        $order = Order::query()->where('order_no', $orderNo)
            ->where('user_id', $request->user()->id)->firstOrFail();

        if ($order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages(['order' => 'Pesanan tidak menunggu pembayaran']);
        }
        if ($order->awaitingAdmin()) {
            throw ValidationException::withMessages(['order' => 'Pesanan masih menunggu persetujuan admin']);
        }

        $alreadyPending = $order->payments()
            ->where('method', PaymentMethod::Manual->value)
            ->where('status', PaymentStatus::Pending->value)
            ->exists();
        if ($alreadyPending) {
            throw ValidationException::withMessages(['proof' => 'Bukti transfer sudah menunggu verifikasi']);
        }

        $path = app(R2Storage::class)->store($request->file('proof'), 'payments/proofs');
        try {
            $payment = DB::transaction(function () use ($order, $path) {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== OrderStatus::PendingPayment || $lockedOrder->payments()
                    ->where('method', PaymentMethod::Manual->value)
                    ->where('status', PaymentStatus::Pending->value)
                    ->exists()) {
                    throw ValidationException::withMessages(['proof' => 'Pesanan sudah memiliki bukti transfer yang menunggu verifikasi']);
                }

                return $lockedOrder->payments()->create([
                    'method' => PaymentMethod::Manual,
                    'gateway_ref' => 'MANUAL-'.$lockedOrder->order_no.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                    'amount' => $lockedOrder->total_amount,
                    'status' => PaymentStatus::Pending,
                    'proof_url' => app(R2Storage::class)->url($path),
                ]);
            });
        } catch (\Throwable $exception) {
            app(R2Storage::class)->delete($path);
            throw $exception;
        }

        return response()->json(['data' => ['status' => $payment->status->value]], 201);
    }
}
