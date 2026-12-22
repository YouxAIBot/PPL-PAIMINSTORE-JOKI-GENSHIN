<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Payment\MidtransGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GatewayPaymentController extends Controller
{
    public function __construct(private MidtransGatewayService $gateway) {}

    public function store(Request $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)->firstOrFail();

        if ($order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages(['order' => ['Pesanan tidak menunggu pembayaran.']]);
        }
        if ($order->awaitingAdmin()) {
            throw ValidationException::withMessages(['order' => 'Pesanan masih menunggu persetujuan admin']);
        }

        $this->gateway->assertConfigured();

        $payment = $this->gateway->paymentFor($order);
        $data = $this->gateway->createTransaction($order, $payment, $request->user());

        return response()->json(['data' => $data], 201);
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
