<?php

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Upload ke Cloudflare R2 memakai S3 API tanpa menambah paket SDK.
 * Bila kredensial R2 belum diisi, otomatis jatuh ke disk public lokal
 * supaya development dan test tetap berjalan.
 */
class R2Storage
{
    public function enabled(): bool
    {
        return filled(config('services.r2.account_id'))
            && filled(config('services.r2.access_key_id'))
            && filled(config('services.r2.secret_access_key'))
            && filled(config('services.r2.bucket'));
    }

    public function store(UploadedFile $file, string $directory): string
    {
        $key = trim($directory, '/').'/'.Str::uuid().'.'.($file->getClientOriginalExtension() ?: 'bin');

        if (! $this->enabled()) {
            return $file->store($directory, 'public');
        }

        $this->put($key, file_get_contents($file->getRealPath()) ?: '', $file->getMimeType() ?: 'application/octet-stream');

        return $key;
    }

    public function url(string $key): string
    {
        if (! $this->enabled()) {
            return Storage::disk('public')->url($key);
        }

        $base = rtrim((string) config('services.r2.public_url'), '/');

        if ($base === '') {
            throw new RuntimeException('R2_PUBLIC_URL belum diisi.');
        }

        return $base.'/'.ltrim($key, '/');
    }

    public function delete(string $key): void
    {
        if (! $this->enabled()) {
            Storage::disk('public')->delete($key);

            return;
        }

        $this->request('DELETE', $key, '', 'application/octet-stream');
    }

    private function put(string $key, string $body, string $contentType): void
    {
        $this->request('PUT', $key, $body, $contentType);
    }

    private function request(string $method, string $key, string $body, string $contentType): void
    {
        $bucket = (string) config('services.r2.bucket');
        $endpoint = rtrim((string) config('services.r2.endpoint'), '/');
        if ($endpoint === '') {
            $endpoint = 'https://'.config('services.r2.account_id').'.r2.cloudflarestorage.com';
        }

        $host = parse_url($endpoint, PHP_URL_HOST);
        $uri = '/'.rawurlencode($bucket).'/'.implode('/', array_map('rawurlencode', explode('/', ltrim($key, '/'))));
        $now = now()->utc();
        $amzDate = $now->format('Ymd\THis\Z');
        $date = $now->format('Ymd');
        $payloadHash = hash('sha256', $body);

        $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = implode("\n", [$method, $uri, '', $canonicalHeaders, $signedHeaders, $payloadHash]);
        $scope = "{$date}/auto/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);

        $keyBase = 'AWS4'.config('services.r2.secret_access_key');
        $signingKey = hash_hmac('sha256', $date, $keyBase, true);
        $signingKey = hash_hmac('sha256', 'auto', $signingKey, true);
        $signingKey = hash_hmac('sha256', 's3', $signingKey, true);
        $signingKey = hash_hmac('sha256', 'aws4_request', $signingKey, true);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        $authorization = 'AWS4-HMAC-SHA256 Credential='.config('services.r2.access_key_id')."/{$scope}, "
            ."SignedHeaders={$signedHeaders}, Signature={$signature}";

        $response = Http::withHeaders([
            'Authorization' => $authorization,
            'Content-Type' => $contentType,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ])->timeout(30)->send($method, $endpoint.$uri, ['body' => $body]);

        if (! $response->successful()) {
            throw new RuntimeException('Upload R2 gagal: HTTP '.$response->status());
        }
    }
}
