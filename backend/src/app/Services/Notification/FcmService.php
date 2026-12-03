<?php

namespace App\Services\Notification;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * FCM HTTP v1 tanpa paket Firebase: service account -> OAuth token -> kirim.
 * Bila FCM belum dikonfigurasi, seluruh pengiriman menjadi no-op.
 */
class FcmService
{
    public function send(User $user, string $title, string $body, array $data = []): void
    {
        if (! $this->enabled()) {
            return;
        }

        $accessToken = $this->accessToken();

        foreach ($user->deviceTokens()->pluck('token') as $token) {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(15)
                ->post($this->endpoint(), [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => collect($data)->map(fn ($value): string => (string) $value)->all(),
                    ],
                ]);

            if ($response->status() === 404 || $this->isUnregistered($response->json())) {
                $user->deviceTokens()->where('token', $token)->delete();
            }
        }
    }

    public function enabled(): bool
    {
        return filled(config('services.fcm.project_id'))
            && filled(config('services.fcm.service_account_path'))
            && is_file((string) config('services.fcm.service_account_path'));
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', now()->addMinutes(50), function (): string {
            $account = $this->serviceAccount();
            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64Url(json_encode([
                'iss' => $account['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));

            $unsigned = $header.'.'.$claims;
            if (! openssl_sign($unsigned, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Gagal menandatangani token FCM.');
            }

            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('OAuth FCM gagal: HTTP '.$response->status());
            }

            return (string) $response->json('access_token');
        });
    }

    private function serviceAccount(): array
    {
        $json = json_decode((string) file_get_contents((string) config('services.fcm.service_account_path')), true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new RuntimeException('Service account FCM tidak valid.');
        }

        return $json;
    }

    private function endpoint(): string
    {
        return 'https://fcm.googleapis.com/v1/projects/'.config('services.fcm.project_id').'/messages:send';
    }

    private function isUnregistered(?array $json): bool
    {
        $status = $json['error']['details'][0]['errorCode'] ?? null;

        return in_array($status, ['UNREGISTERED', 'INVALID_ARGUMENT'], true);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
