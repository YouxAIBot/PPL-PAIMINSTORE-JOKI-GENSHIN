<?php

namespace App\Http\Controllers\Api\V1\Explore;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreExploreOrderRequest;
use App\Http\Resources\V1\ExploreRegionResource;
use App\Http\Resources\V1\OrderResource;
use App\Models\ExploreRegion;
use App\Models\Order;
use App\Models\OrderGameAccount;
use App\Services\Audit\ActivityLogger;
use App\Services\Order\ExploreChat;
use App\Services\Order\ExplorePricing;
use App\Services\Storage\R2Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExploreController extends Controller
{
    public function __construct(
        private readonly ExplorePricing $pricing,
        private readonly ExploreChat $chat,
    ) {
    }

    public function regions(): AnonymousResourceCollection
    {
        $regions = ExploreRegion::query()
            ->where('is_active', true)
            ->with('areas')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return ExploreRegionResource::collection($regions);
    }

    public function store(StoreExploreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $region = ExploreRegion::query()->whereKey($data['region_id'])->where('is_active', true)->firstOrFail();
        $quote = $this->pricing->quote($region, $data['mode'], $data['items']);

        $storage = app(R2Storage::class);
        $attachment = $request->file('attachment')
            ? $storage->store($request->file('attachment'), 'orders/attachments')
            : null;

        try {
            [$order, $message] = DB::transaction(function () use ($request, $data, $region, $quote, $attachment, $storage): array {
                $order = $request->user()->orders()->create([
                    'order_no' => 'PMS-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                    'package_id' => null,
                    'service_name' => $this->pricing->serviceName($region, $data['mode']),
                    'region_id' => $region->id,
                    'explore_mode' => $data['mode'],
                    'requires_approval' => true,
                    'status' => OrderStatus::PendingPayment,
                    'price_snapshot' => $quote['total'],
                    'total_amount' => $quote['total'],
                    'est_hours_snapshot' => $this->pricing->estimateHours($data['mode'], $quote['items']),
                    'customer_notes' => $data['customer_notes'] ?? null,
                ]);

                $summary = [];
                foreach ($quote['items'] as $line) {
                    $order->exploreItems()->create([
                        'area_id' => $line['area']->id,
                        'area_name' => $line['area']->name,
                        'progress' => $line['progress'],
                        'mode' => $data['mode'],
                        'price' => $line['price'],
                    ]);
                    $summary[] = [
                        'area_name' => $line['area']->name,
                        'progress' => $line['progress'],
                        'price' => $line['price'],
                    ];
                }

                OrderGameAccount::create([
                    'order_id' => $order->id,
                    'uid' => $data['uid'],
                    'server' => $data['server'],
                    'credential_encrypted' => ['username' => $data['username'], 'password' => $data['password']],
                    'attachment_url' => $attachment ? $storage->url($attachment) : null,
                ]);

                $message = $this->chat->post(
                    $order,
                    (int) $request->user()->id,
                    $this->chat->summary($order, $data['mode'], $summary),
                );

                app(ActivityLogger::class)->record(
                    actorId: (int) $request->user()->id,
                    action: 'order.explore.created',
                    entityType: 'order',
                    entityId: (int) $order->getKey(),
                    meta: ['order_no' => $order->order_no, 'mode' => $data['mode'], 'total' => $quote['total']],
                    ip: $request->ip(),
                );

                return [$order->load(['package:id,name', 'gameAccount', 'latestPayment', 'exploreItems']), $message];
            });
        } catch (\Throwable $exception) {
            if ($attachment) {
                $storage->delete($attachment);
            }
            throw $exception;
        }

        $this->chat->broadcast($message);

        return (new OrderResource($order))->response()->setStatusCode(201);
    }
}
