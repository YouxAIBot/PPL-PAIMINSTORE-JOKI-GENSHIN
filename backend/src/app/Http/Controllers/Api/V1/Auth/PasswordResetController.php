<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function __construct(private PasswordResetService $passwords) {}

    public function forgot(ResendVerificationRequest $request): JsonResponse
    {
        $this->passwords->send($request->validated('email'));

        return response()->json(['message' => 'Kalau email terdaftar, kode reset sudah dikirim']);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $ok = $this->passwords->reset(
            $request->validated('email'),
            $request->validated('code'),
            $request->validated('password'),
        );

        if (! $ok) {
            throw ValidationException::withMessages(['code' => ['Kode salah atau sudah kedaluwarsa']]);
        }

        return response()->json(['message' => 'Password berhasil diganti, silakan masuk']);
    }
}
