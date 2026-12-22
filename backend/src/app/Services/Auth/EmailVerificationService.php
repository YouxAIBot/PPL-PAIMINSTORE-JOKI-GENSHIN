<?php

namespace App\Services\Auth;

use App\Mail\EmailVerificationCodeMail;
use App\Models\EmailVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Kode verifikasi email 6 digit.
 *
 * Yang disimpan hanya hash kodenya. Kode berlaku 10 menit, paling banyak 5 kali salah,
 * jeda kirim ulang 60 detik, dan paling banyak 5 kode per jam untuk satu akun.
 */
class EmailVerificationService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const COOLDOWN_SECONDS = 60;

    public const MAX_CODES_PER_HOUR = 5;

    /**
     * Menyiapkan kode baru. Email dikirim setelah jawaban API sampai ke aplikasi, karena Gmail
     * bisa butuh beberapa detik. Mengembalikan false kalau kena batas kirim.
     */
    public function send(User $user): bool
    {
        if ($user->email_verified_at !== null) {
            return false;
        }

        $current = EmailVerificationCode::where('user_id', $user->id)->first();
        if ($current && $current->email === $user->email
            && $current->sent_at->copy()->addSeconds(self::COOLDOWN_SECONDS)->isFuture()) {
            return false;
        }

        $limiterKey = 'email-verification:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_CODES_PER_HOUR)) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $row = EmailVerificationCode::updateOrCreate(['user_id' => $user->id], [
            'email' => $user->email,
            'code_hash' => $this->hash($user, $code),
            'attempts' => 0,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        // always: login akun yang belum terverifikasi dijawab 403, tapi email tetap harus terkirim.
        defer(function () use ($user, $code, $row, $limiterKey): void {
            try {
                Mail::to($user->email)->send(new EmailVerificationCodeMail($user->name, $code, self::TTL_MINUTES));
                RateLimiter::hit($limiterKey, 3600);
            } catch (Throwable $e) {
                report($e);
                // Kode yang tidak pernah terkirim dibuang supaya pengguna bisa langsung minta kirim ulang.
                EmailVerificationCode::whereKey($row->id)->where('code_hash', $row->code_hash)->delete();
            }
        }, always: true);

        return true;
    }

    public function verify(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $row = EmailVerificationCode::where('user_id', $user->id)->lockForUpdate()->first();

            if (! $row || $row->email !== $user->email || $row->expires_at->isPast()
                || $row->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            if (! hash_equals($row->code_hash, $this->hash($user, $code))) {
                $row->increment('attempts');

                return false;
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            $row->delete();

            return true;
        });
    }

    private function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$code, (string) config('app.key'));
    }
}
