<?php

namespace App\Notifications\Channels;

use App\Services\Notification\FcmService;
use Illuminate\Notifications\Notification;

class FcmChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        $payload = $notification->toFcm($notifiable);

        app(FcmService::class)->send(
            $notifiable,
            (string) ($payload['title'] ?? ''),
            (string) ($payload['body'] ?? ''),
            (array) ($payload['data'] ?? []),
        );
    }
}
