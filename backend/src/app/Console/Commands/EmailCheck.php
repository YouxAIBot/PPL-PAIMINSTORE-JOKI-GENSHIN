<?php

namespace App\Console\Commands;

use App\Models\EmailVerificationCode;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class EmailCheck extends Command
{
    protected $signature = 'email:check {email : Alamat email tujuan yang mau dicek}';

    protected $description = 'Memeriksa status verifikasi sebuah email dan mengirim email percobaan.';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $mailer = (string) config('mail.default');

        $this->line('Pengirim : '.$mailer.' / '.config("mail.mailers.{$mailer}.host", '-').' / '.config('mail.from.address'));

        if (! Schema::hasTable('email_verification_codes')) {
            $this->error('Tabel email_verification_codes belum ada. Jalankan: php artisan migrate');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->warn('Akun     : TIDAK ADA di database. Pendaftaran dari aplikasi belum sampai ke backend ini.');
        } elseif ($user->email_verified_at !== null) {
            $this->warn('Akun     : ada, SUDAH terverifikasi. Kode tidak dikirim lagi, langsung login saja.');
        } else {
            $sent = EmailVerificationCode::where('user_id', $user->id)->first()?->sent_at;
            $this->line('Akun     : ada, belum terverifikasi. Kode terakhir: '
                .($sent ? 'terkirim '.$sent->timezone('Asia/Jakarta')->format('d-m-Y H:i:s') : 'BELUM PERNAH terkirim'));
        }

        try {
            Mail::raw('Email percobaan dari Paiminstore. Kalau ini masuk, pengaturan email sudah benar.', function ($message) use ($email): void {
                $message->to($email)->subject('Tes email Paiminstore');
            });
        } catch (Throwable $e) {
            $this->error('Kirim    : GAGAL. '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info($mailer === 'log'
            ? 'Kirim    : hanya ditulis ke storage/logs/laravel.log karena MAIL_MAILER=log.'
            : 'Kirim    : BERHASIL diterima server email. Cek kotak masuk dan folder Spam.');

        return self::SUCCESS;
    }
}
