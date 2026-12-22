<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuthService
{
    public function __construct(private EmailVerificationService $verification) {}

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => UserRole::Customer,
            'status' => UserStatus::Active,
        ]);

        $user->assignRole(Role::findOrCreate('user', 'web'));
        $this->verification->send($user);

        return $user;
    }

    /**
     * Token null berarti password benar tapi email belum diverifikasi, dan kode sudah dikirim.
     *
     * @return array{user: User, token: string|null}
     */
    public function login(string $email, string $password, string $deviceName): array
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah'],
            ]);
        }

        if ($user->status === UserStatus::Banned) {
            throw new HttpException(403, 'Akun Anda diblokir. Hubungi admin.');
        }

        if ($user->role === UserRole::Customer && $user->email_verified_at === null) {
            $this->verification->send($user);

            return ['user' => $user, 'token' => null];
        }

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName)->plainTextToken,
        ];
    }

    /**
     * Pengguna langsung masuk setelah kodenya benar.
     *
     * @return array{user: User, token: string}
     */
    public function verifyEmail(string $email, string $code, string $deviceName): array
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || $user->email_verified_at !== null || ! $this->verification->verify($user, $code)) {
            throw ValidationException::withMessages([
                'code' => ['Kode salah atau sudah kedaluwarsa'],
            ]);
        }

        if ($user->status === UserStatus::Banned) {
            throw new HttpException(403, 'Akun Anda diblokir. Hubungi admin.');
        }

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName)->plainTextToken,
        ];
    }

    /**
     * Tidak memberi tahu apakah email terdaftar, supaya daftar akun tidak bisa ditebak.
     */
    public function resendVerification(string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            $this->verification->send($user);
        }
    }
}
