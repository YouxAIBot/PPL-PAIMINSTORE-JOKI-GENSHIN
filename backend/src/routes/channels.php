<?php

use App\Enums\UserRole;
use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

Broadcast::routes(['middleware' => ['auth:sanctum']]);

Broadcast::channel('conversation.{conversationId}', function ($user, int $conversationId): bool {
    $conversation = Conversation::query()->find($conversationId);

    if (! $conversation) {
        return false;
    }

    return (int) $conversation->user_id === (int) $user->getKey()
        || $user->role === UserRole::Admin;
});
