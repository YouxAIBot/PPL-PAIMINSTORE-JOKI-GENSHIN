<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChatMessageNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $body,
        private readonly ?string $orderNo = null,
        private readonly ?int $conversationId = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail', 'fcm'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Pesan baru dari admin',
            'body' => $this->body,
            'order_no' => $this->orderNo,
            'conversation_id' => $this->conversationId,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Pesan baru dari admin Paiminstore')
            ->greeting('Halo '.$notifiable->name)
            ->line($this->body);

        if ($this->orderNo) {
            $mail->line('Pesanan: #'.$this->orderNo);
        }

        return $mail->action('Buka aplikasi', config('app.url'));
    }

    public function toFcm(object $notifiable): array
    {
        return [
            'title' => 'Pesan baru dari admin',
            'body' => $this->body,
            'data' => [
                'order_no' => (string) $this->orderNo,
                'conversation_id' => (string) $this->conversationId,
                'type' => 'chat_message',
            ],
        ];
    }
}
