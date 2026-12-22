<?php

use App\Enums\UserRole;
use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function resetCode(): string
{
    return Mail::sent(PasswordResetCodeMail::class)->last()->code;
}

function resetPayload(string $code, array $overrides = []): array
{
    return array_merge([
        'email' => 'firaas@example.test', 'code' => $code,
        'password' => 'passwordBaru1', 'password_confirmation' => 'passwordBaru1',
    ], $overrides);
}

beforeEach(function () {
    Mail::fake();
    $this->user = User::factory()->unverified()->create([
        'email' => 'firaas@example.test', 'password' => 'password123', 'role' => UserRole::Customer,
    ]);
});

it('mengganti password dengan kode dari email dan mencabut semua token', function () {
    $this->user->createToken('hp');
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test'])->assertOk();
    Mail::assertSent(PasswordResetCodeMail::class, fn ($mail) => $mail->hasTo('firaas@example.test'));
    expect(DB::table('password_reset_tokens')->first()->token)->not->toContain(resetCode());

    $this->postJson('/api/v1/auth/password/reset', resetPayload(resetCode()))->assertOk();

    expect($this->user->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['email' => 'firaas@example.test', 'password' => 'password123'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['email' => 'firaas@example.test', 'password' => 'passwordBaru1'])->assertOk();
});

it('kode reset hanya bisa dipakai sekali', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test']);
    $this->postJson('/api/v1/auth/password/reset', resetPayload(resetCode()))->assertOk();
    $this->postJson('/api/v1/auth/password/reset', resetPayload(resetCode()))->assertUnprocessable();
});

it('kode reset terkunci setelah lima kali salah dan kedaluwarsa setelah sepuluh menit', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test']);
    $wrong = resetCode() === '000000' ? '111111' : '000000';
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/password/reset', resetPayload($wrong))->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/password/reset', resetPayload(resetCode()))->assertUnprocessable();

    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test']);
    Mail::assertSent(PasswordResetCodeMail::class, 2);
    $this->travel(11)->minutes();
    $this->postJson('/api/v1/auth/password/reset', resetPayload(resetCode()))->assertUnprocessable();
});

it('lupa password tidak membocorkan email dan tidak berlaku untuk admin', function () {
    User::factory()->create(['email' => 'bos@example.test', 'role' => UserRole::Admin]);
    $a = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'tidakada@example.test'])->assertOk()->json();
    $b = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'bos@example.test'])->assertOk()->json();
    Mail::assertNothingSent();
    $c = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test'])->assertOk()->json();
    expect($a)->toBe($b)->toBe($c);
});

it('isi email reset menampilkan kode', function () {
    $mail = new PasswordResetCodeMail('Firaas', '012345', 10);
    $mail->assertSeeInHtml('012345');
    $mail->assertSeeInHtml('password baru');
    $mail->assertSeeInText('012345');
});

it('batas percobaan tiap rute dihitung terpisah', function () {
    foreach (range(1, 9) as $i) {
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'salah'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'firaas@example.test'])->assertOk();
    $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'salah'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'salah'])->assertTooManyRequests();
});
