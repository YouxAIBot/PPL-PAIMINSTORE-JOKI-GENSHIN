<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Reset password pelanggan dengan kode 6 digit lewat email.
 *
 * Hash kode disimpan di tabel bawaan password_reset_tokens. Kode berlaku 10 menit, paling banyak
 * 5 kali salah, jeda kirim ulang 60 detik, dan paling banyak 5 kode per jam untuk satu akun.
 * Password admin dan booster hanya bisa direset dari panel.
 */
class PasswordResetService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const COOLDOWN_SECONDS = 60;

    public const MAX_CODES_PER_HOUR = 5;

    public function send(string $email): void
    {
        $user = $this->customer($email);

        if (! $user
            || RateLimiter::tooManyAttempts($this->key('cooldown', $user), 1)
            || RateLimiter::tooManyAttempts($this->key('hourly', $user), self::MAX_CODES_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($this->key('cooldown', $user), self::COOLDOWN_SECONDS);
        RateLimiter::hit($this->key('hourly', $user), 3600);
        RateLimiter::clear($this->key('attempts', $user));

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => $this->hash($user, $code), 'created_at' => now()],
        );

        defer(function () use ($user, $code): void {
            try {
                Mail::to($user->email)->send(new PasswordResetCodeMail($user->name, $code, self::TTL_MINUTES));
            } catch (Throwable $e) {
                report($e);
                RateLimiter::clear($this->key('cooldown', $user));
            }
        }, always: true);
    }

    public function reset(string $email, string $code, string $password): bool
    {
        $user = $this->customer($email);

        // Percobaan dihitung sebelum kode diperiksa supaya permintaan bersamaan tidak melewati batas.
        if (! $user || RateLimiter::hit($this->key('attempts', $user), self::TTL_MINUTES * 60) > self::MAX_ATTEMPTS) {
            return false;
        }

        return DB::transaction(function () use ($user, $code, $password): bool {
            $row = DB::table('password_reset_tokens')->where('email', $user->email)->lockForUpdate()->first();

            if (! $row
                || now()->subMinutes(self::TTL_MINUTES)->greaterThan($row->created_at)
                || ! hash_equals($row->token, $this->hash($user, $code))) {
                return false;
            }

            // Kode dari email juga membuktikan kepemilikan email.
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            return true;
        });
    }

    private function customer(string $email): ?User
    {
        return User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer)
            ->where('status', UserStatus::Active)
            ->first();
    }

    private function key(string $name, User $user): string
    {
        return "password-reset:{$name}:{$user->id}";
    }

    private function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', 'reset|'.$user->id.'|'.$user->email.'|'.$code, (string) config('app.key'));
    }
}
