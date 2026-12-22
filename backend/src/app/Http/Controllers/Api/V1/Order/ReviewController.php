<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreReviewRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    /**
     * Satu review untuk satu order selesai (AB-10). Batas satu kali dijaga oleh order_id yang unik.
     */
    public function store(StoreReviewRequest $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)->firstOrFail();

        if ($order->status !== OrderStatus::Completed) {
            throw ValidationException::withMessages(['order' => ['Ulasan hanya bisa diberikan setelah pesanan selesai']]);
        }

        try {
            $review = DB::transaction(fn () => $order->review()->create([
                'user_id' => $request->user()->id,
                'rating' => $request->integer('rating'),
                'comment' => $request->validated('comment'),
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['order' => ['Pesanan ini sudah diberi ulasan']]);
        }

        return response()->json(['data' => [
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toIso8601String(),
        ]], 201);
    }
}
