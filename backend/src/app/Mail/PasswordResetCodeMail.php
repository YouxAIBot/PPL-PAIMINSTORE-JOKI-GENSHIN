<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetCodeMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode reset password Paiminstore');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.code',
            text: 'emails.code-text',
            with: [
                'title' => 'Kode reset password Paiminstore',
                'intro' => 'Masukkan kode ini di aplikasi untuk membuat password baru:',
                'ignore' => 'Kalau kamu tidak meminta reset password, abaikan email ini. Password kamu tidak berubah.',
            ],
        );
    }
}
