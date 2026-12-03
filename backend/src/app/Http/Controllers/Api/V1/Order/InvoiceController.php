<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function link(Request $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()
            ->where('order_no', $orderNo)
            ->with('latestPayment')
            ->firstOrFail();

        if (! $this->isPaid($order)) {
            throw ValidationException::withMessages([
                'order' => ['Invoice hanya tersedia setelah pembayaran berhasil.'],
            ]);
        }

        return response()->json(['data' => [
            'url' => URL::temporarySignedRoute(
                'invoices.show',
                now()->addMinutes(15),
                ['orderNo' => $order->order_no],
            ),
        ]]);
    }

    public function show(string $orderNo): Response
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->with(['user:id,name,email', 'package:id,name', 'latestPayment'])
            ->firstOrFail();

        abort_unless($this->isPaid($order), 404);

        $lines = [
            'INVOICE',
            'Paiminstore',
            '',
            'Nomor pesanan: '.$order->order_no,
            'Tanggal bayar: '.($order->paid_at?->toIso8601String() ?? '-'),
            'Nama pelanggan: '.$order->user->name,
            'Email: '.$order->user->email,
            'Paket: '.$order->package->name,
            'Metode: '.($order->latestPayment?->method?->value ?? '-'),
            'Total: Rp '.number_format((int) $order->total_amount, 0, ',', '.'),
        ];

        return response($this->pdf($lines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$order->order_no.'.pdf"',
        ]);
    }

    private function isPaid(Order $order): bool
    {
        return $order->latestPayment?->status === PaymentStatus::Paid
            || in_array($order->status, [OrderStatus::Queued, OrderStatus::InProgress, OrderStatus::Completed], true);
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function pdf(array $lines): string
    {
        $content = 'BT /F1 12 Tf 50 800 Td ';
        foreach ($lines as $line) {
            $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $line) ?: $line;
            $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
            $content .= '('.$text.') Tj 0 -20 Td ';
        }
        $content .= 'ET';

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            4 => "<< /Length ".strlen($content)." >>\nstream\n".$content."\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$object."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }
}
