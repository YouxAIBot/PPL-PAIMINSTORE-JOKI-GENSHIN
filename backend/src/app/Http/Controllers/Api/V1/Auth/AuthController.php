<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Http\Resources\V1\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name') ?? 'mobile',
        );

        if ($result['token'] === null) {
            return response()->json([
                'code' => 'email_unverified',
                'message' => 'Email belum diverifikasi. Masukkan kode yang dikirim ke email kamu.',
            ], 403);
        }

        return $this->session($result);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        return $this->session($this->auth->verifyEmail(
            $request->validated('email'),
            $request->validated('code'),
            $request->validated('device_name') ?? 'mobile',
        ));
    }

    public function resendVerification(ResendVerificationRequest $request): JsonResponse
    {
        $this->auth->resendVerification($request->validated('email'));

        return response()->json([
            'message' => 'Kalau email terdaftar dan belum diverifikasi, kode baru sudah dikirim',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Berhasil keluar']);
    }

    /**
     * @param  array{user: \App\Models\User, token: string|null}  $result
     */
    private function session(array $result): JsonResponse
    {
        return response()->json([
            'data' => [
                'token' => $result['token'],
                'user' => (new UserResource($result['user']))->resolve(),
            ],
        ]);
    }
}
