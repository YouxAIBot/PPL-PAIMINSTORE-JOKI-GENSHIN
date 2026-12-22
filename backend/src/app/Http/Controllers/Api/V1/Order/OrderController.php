<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\OrderGameAccount;
use App\Models\User;
use App\Services\Storage\R2Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = $request->user()->orders()
            ->with(['package:id,name', 'gameAccount', 'latestPayment', 'review'])
            ->latest('id')->paginate(20);

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $package = JokiPackage::query()->whereKey($data['package_id'])->where('is_active', true)->firstOrFail();
        $attachment = $request->file('attachment')
            ? app(R2Storage::class)->store($request->file('attachment'), 'orders/attachments')
            : null;
        try {
            $order = DB::transaction(function () use ($request, $data, $package, $attachment): Order {
                $order = $request->user()->orders()->create([
                    'order_no' => 'PMS-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                    'package_id' => $package->id,
                    'status' => OrderStatus::PendingPayment,
                    'price_snapshot' => $package->price,
                    'total_amount' => $package->price,
                    'est_hours_snapshot' => $package->estimated_hours,
                    'customer_notes' => $data['customer_notes'] ?? null,
                ]);
                OrderGameAccount::create([
                    'order_id' => $order->id,
                    'uid' => $data['uid'],
                    'server' => $data['server'],
                    'credential_encrypted' => ['username' => $data['username'], 'password' => $data['password']],
                    'attachment_url' => $attachment ? app(R2Storage::class)->url($attachment) : null,
                ]);

                return $order->load(['package:id,name', 'gameAccount', 'latestPayment']);
            });
        } catch (\Throwable $exception) {
            if ($attachment) {
                app(R2Storage::class)->delete($attachment);
            }
            throw $exception;
        }

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $orderNo): OrderResource
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)
            ->with(['package:id,name', 'gameAccount', 'latestPayment', 'exploreItems', 'review'])->firstOrFail();

        return new OrderResource($order);
    }

    public function queueInfo(Request $request, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()->where('order_no', $orderNo)->firstOrFail();
        $position = null;
        $ahead = 0;
        $hoursAhead = 0;
        $activeBoosters = User::query()->where('role', 'booster')->where('status', 'active')->count();

        if ($order->status === OrderStatus::Queued) {
            $ordersAhead = Order::query()->where('status', OrderStatus::Queued)
                ->where(function ($query) use ($order): void {
                    $query->where('queue_priority', '>', $order->queue_priority)
                        ->orWhere(function ($query) use ($order): void {
                            $query->where('queue_priority', $order->queue_priority)
                                ->where('paid_at', '<', $order->paid_at);
                        });
                });
            $ahead = $ordersAhead->count();
            $hoursAhead = (int) $ordersAhead->sum('est_hours_snapshot');
            $position = $ahead + 1;
        }

        return response()->json(['data' => [
            'status' => $order->status->value,
            'position' => $position,
            'orders_ahead' => $ahead,
            'active_boosters' => $activeBoosters,
            'estimate_hours' => $position === null || $activeBoosters < 1
                ? null
                : (int) ceil($hoursAhead / $activeBoosters),
        ]]);
    }
}
