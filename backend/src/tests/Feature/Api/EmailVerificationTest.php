<?php

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\EmailVerificationCodeMail;
use App\Models\EmailVerificationCode;
use App\Models\User;
use App\Notifications\OrderStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function sentCode(): string
{
    return Mail::sent(EmailVerificationCodeMail::class)->last()->code;
}

function wrongCode(): string
{
    return sentCode() === '000000' ? '111111' : '000000';
}

beforeEach(function () {
    Mail::fake();
    $this->user = User::factory()->unverified()->create([
        'email' => 'baru@example.test',
        'password' => 'password123',
        'role' => UserRole::Customer,
        'status' => UserStatus::Active,
    ]);
    $this->credentials = ['email' => 'baru@example.test', 'password' => 'password123'];
});

it('daftar mengirim kode, lalu kode yang benar langsung memberi token', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Firaas', 'email' => 'firaas@example.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertCreated()->assertJsonPath('data.email_verified', false);

    Mail::assertSent(EmailVerificationCodeMail::class, fn ($mail) => $mail->hasTo('firaas@example.test'));
    expect(EmailVerificationCode::first()->code_hash)->not->toContain(sentCode());

    $token = $this->postJson('/api/v1/auth/email/verify', ['email' => 'firaas@example.test', 'code' => sentCode()])
        ->assertOk()
        ->assertJsonPath('data.user.email_verified', true)
        ->json('data.token');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    expect(EmailVerificationCode::count())->toBe(0);
});

it('login akun belum terverifikasi ditolak dan mengirim kode', function () {
    $this->postJson('/api/v1/auth/login', $this->credentials)
        ->assertForbidden()
        ->assertJsonPath('code', 'email_unverified')
        ->assertJsonMissingPath('data.token');

    Mail::assertSent(EmailVerificationCodeMail::class, 1);
    expect($this->user->tokens()->count())->toBe(0);
});

it('password salah tidak mengirim kode', function () {
    $this->postJson('/api/v1/auth/login', ['password' => 'salah'] + $this->credentials)->assertUnprocessable();
    Mail::assertNothingSent();
});

it('booster yang dibuat admin tidak perlu verifikasi email', function () {
    $this->user->update(['role' => UserRole::Booster]);
    $this->postJson('/api/v1/auth/login', $this->credentials)->assertOk();
});

it('kode terkunci setelah lima kali salah', function () {
    $this->postJson('/api/v1/auth/login', $this->credentials);
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/email/verify', ['email' => 'baru@example.test', 'code' => wrongCode()])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    $this->postJson('/api/v1/auth/email/verify', ['email' => 'baru@example.test', 'code' => sentCode()])
        ->assertUnprocessable();
    expect($this->user->fresh()->email_verified_at)->toBeNull();
});

it('kode kedaluwarsa setelah sepuluh menit', function () {
    $this->postJson('/api/v1/auth/login', $this->credentials);
    $this->travel(11)->minutes();
    $this->postJson('/api/v1/auth/email/verify', ['email' => 'baru@example.test', 'code' => sentCode()])
        ->assertUnprocessable();
});

it('kirim ulang punya jeda dan membatalkan kode lama', function () {
    $this->postJson('/api/v1/auth/login', $this->credentials);
    $old = EmailVerificationCode::first()->code_hash;

    $this->postJson('/api/v1/auth/email/resend', ['email' => 'baru@example.test'])->assertOk();
    Mail::assertSent(EmailVerificationCodeMail::class, 1);

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/email/resend', ['email' => 'baru@example.test'])->assertOk();
    Mail::assertSent(EmailVerificationCodeMail::class, 2);
    expect(EmailVerificationCode::first()->code_hash)->not->toBe($old);
});

it('kirim ulang tidak membocorkan email yang tidak terdaftar', function () {
    $a = $this->postJson('/api/v1/auth/email/resend', ['email' => 'tidakada@example.test'])->assertOk()->json();
    $b = $this->postJson('/api/v1/auth/email/resend', ['email' => 'baru@example.test'])->assertOk()->json();
    expect($a)->toBe($b);
});

it('kode lama tidak berlaku setelah email diganti', function () {
    $this->postJson('/api/v1/auth/login', $this->credentials);
    $this->user->update(['email' => 'ganti@example.test']);
    $this->postJson('/api/v1/auth/email/verify', ['email' => 'ganti@example.test', 'code' => sentCode()])
        ->assertUnprocessable();
});

it('isi email menampilkan kode', function () {
    $mail = new EmailVerificationCodeMail('Firaas', '012345', 10);
    $mail->assertSeeInHtml('012345');
    $mail->assertSeeInText('012345');
});

it('server email mati tidak menggagalkan pendaftaran atau notifikasi pesanan', function () {
    Mail::swap(new \Illuminate\Mail\MailManager(app()));
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    app()->forgetInstance('mail.manager');
    app()->forgetInstance('mailer');

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Firaas', 'email' => 'firaas@example.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertCreated();
    expect(EmailVerificationCode::count())->toBe(0);

    $this->user->notify(new OrderStatusNotification('Judul', 'Isi', 'PMS-1'));
    expect($this->user->notifications()->count())->toBe(1);
});
