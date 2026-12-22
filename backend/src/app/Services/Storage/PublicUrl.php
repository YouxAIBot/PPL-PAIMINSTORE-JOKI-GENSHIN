<?php

namespace App\Services\Storage;

use Illuminate\Http\Request;

/**
 * File lokal disimpan dengan alamat APP_URL (misalnya https://beckend.test) yang tidak bisa dibuka emulator atau HP.
 * Di jawaban API alamat itu diganti dengan alamat yang dipakai aplikasi. URL R2 tidak diubah.
 */
class PublicUrl
{
    public static function for(?string $url, Request $request): ?string
    {
        $base = rtrim((string) config('app.url'), '/').'/storage/';

        if ($url === null || ! str_starts_with($url, $base)) {
            return $url;
        }

        return $request->getSchemeAndHttpHost().'/storage/'.substr($url, strlen($base));
    }
}
