<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Email notifikasi yang gagal terkirim dicatat di log, tapi tidak menggagalkan proses pesanan atau pembayaran.
 */
class SafeMailChannel extends MailChannel
{
    public function send($notifiable, Notification $notification)
    {
        $send = function () use ($notifiable, $notification): void {
            try {
                parent::send($notifiable, $notification);
            } catch (Throwable $e) {
                report($e);
            }
        };

        // Dari web, email dikirim setelah halaman atau API menjawab supaya admin dan aplikasi tidak menunggu Gmail.
        app()->runningInConsole() ? $send() : defer($send, always: true);

        return null;
    }
}
