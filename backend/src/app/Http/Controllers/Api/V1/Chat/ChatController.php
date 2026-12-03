<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreMessageRequest;
use App\Http\Resources\V1\MessageResource;
use App\Events\ChatMessageSent;
use App\Models\Conversation;
use App\Models\Order;
use App\Services\Storage\R2Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0']]);
        $conversation = $request->user()->conversation;
        if (! $conversation) {
            return MessageResource::collection(collect());
        }

        $query = $conversation->messages()->with(['conversation', 'order'])->orderBy('id');
        if (isset($data['after_id'])) {
            $query->where('id', '>', $data['after_id']);
        } else {
            $query->orderByDesc('id')->limit(50);
        }

        $messages = $query->get();
        if (! isset($data['after_id'])) {
            $messages = $messages->sortBy('id')->values();
        }

        return MessageResource::collection($messages);
    }

    public function store(StoreMessageRequest $request)
    {
        $data = $request->validated();
        $order = null;
        if (! empty($data['order_no'])) {
            $order = Order::query()->where('order_no', $data['order_no'])
                ->where('user_id', $request->user()->id)->first();
            if (! $order) {
                throw ValidationException::withMessages(['order_no' => 'Pesanan tidak ditemukan']);
            }
        }

        $path = $request->file('attachment')
            ? app(R2Storage::class)->store($request->file('attachment'), 'chat')
            : null;
        try {
            $message = DB::transaction(function () use ($request, $data, $order, $path) {
                $conversation = Conversation::query()->firstOrCreate(['user_id' => $request->user()->id]);
                $conversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
                $message = $conversation->messages()->create([
                    'sender_id' => $request->user()->id,
                    'order_id' => $order?->id,
                    'body' => $data['body'] ?? '',
                    'attachment_url' => $path ? app(R2Storage::class)->url($path) : null,
                ]);
                $conversation->increment('admin_unread');
                $conversation->update(['last_message_at' => $message->created_at]);

                return $message->load(['conversation', 'order']);
            });
        } catch (\Throwable $exception) {
            if ($path) {
                app(R2Storage::class)->delete($path);
            }
            throw $exception;
        }

        broadcast(new ChatMessageSent($message));

        return (new MessageResource($message))->response()->setStatusCode(201);
    }

    public function markRead(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request): void {
            $conversation = Conversation::query()->where('user_id', $request->user()->id)->lockForUpdate()->first();
            if (! $conversation) {
                return;
            }
            $conversation->messages()->where('sender_id', '!=', $request->user()->id)
                ->whereNull('read_at')->update(['read_at' => now()]);
            $conversation->update(['user_unread' => 0]);
        });

        return response()->json(['data' => ['status' => 'ok']]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => (int) ($request->user()->conversation?->user_unread ?? 0)]]);
    }
}
