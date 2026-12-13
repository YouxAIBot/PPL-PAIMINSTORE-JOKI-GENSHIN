<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Alat bantu mengisi kunci Midtrans tanpa menampilkan atau meng-commit nilainya.
 *
 * Jalankan di dalam container:
 *   docker compose exec php php artisan midtrans:configure
 * Periksa saja:
 *   docker compose exec php php artisan midtrans:configure --check
 * Uji kredensial:
 *   docker compose exec php php artisan midtrans:configure --ping
 */
class MidtransConfigure extends Command
{
    protected $signature = 'midtrans:configure {--check : Periksa konfigurasi tanpa mengubah .env} {--ping : Uji kredensial ke API Midtrans}';

    protected $description = 'Mengisi kunci Midtrans dan menampilkan URL webhook yang harus didaftarkan.';

    public function handle(): int
    {
        $serverKey = trim((string) config('services.midtrans.server_key'));
        $clientKey = trim((string) config('services.midtrans.client_key'));
        $appUrl = rtrim((string) config('app.url'), '/');
        $production = filter_var(config('services.midtrans.is_production'), FILTER_VALIDATE_BOOLEAN);

        if ($this->option('check') || $this->option('ping')) {
            $status = $this->check($serverKey, $clientKey, $appUrl, $production);

            if ($this->option('ping') && $serverKey !== '') {
                $ping = $this->ping($serverKey, $production);

                return $status === self::SUCCESS ? $ping : $status;
            }

            return $status;
        }

        $envPath = base_path('.env');
        if (! File::exists($envPath)) {
            $this->error('File .env belum ada. Jalankan docker compose up -d dulu agar container membuatnya.');

            return self::FAILURE;
        }

        $this->info('Kunci tidak akan ditampilkan di layar dan tidak boleh di-commit ke git.');
        $this->newLine();

        $newServerKey = trim((string) $this->secret('MIDTRANS_SERVER_KEY (kosongkan untuk mempertahankan nilai sekarang)'));
        $newClientKey = trim((string) $this->secret('MIDTRANS_CLIENT_KEY (kosongkan untuk mempertahankan nilai sekarang)'));
        $newAppUrl = trim((string) $this->ask('APP_URL publik untuk callback dan webhook', $appUrl));
        $newProduction = (bool) $this->confirm('Gunakan mode production?', $production);

        $serverKey = $newServerKey !== '' ? $newServerKey : $serverKey;
        $clientKey = $newClientKey !== '' ? $newClientKey : $clientKey;
        $appUrl = $newAppUrl !== '' ? rtrim($newAppUrl, '/') : $appUrl;

        if ($serverKey === '' || $clientKey === '') {
            $this->error('Server key dan client key Midtrans wajib diisi. Ambil dari dashboard Midtrans (Sandbox atau Production).');

            return self::FAILURE;
        }

        if (! str_starts_with($appUrl, 'http://') && ! str_starts_with($appUrl, 'https://')) {
            $this->error('APP_URL harus diawali http:// atau https://. Contoh: https://abc.trycloudflare.com');

            return self::FAILURE;
        }

        if ($newProduction && ! str_starts_with($appUrl, 'https://')) {
            $this->error('Mode production memerlukan APP_URL HTTPS publik.');

            return self::FAILURE;
        }

        $serverPrefix = $newProduction ? 'Mid-server-' : 'SB-Mid-server-';
        $clientPrefix = $newProduction ? 'Mid-client-' : 'SB-Mid-client-';

        if (! str_starts_with($serverKey, $serverPrefix) || ! str_starts_with($clientKey, $clientPrefix)) {
            $this->warn('Prefix kunci tidak cocok dengan mode yang dipilih.');
            $this->warn('Sandbox memakai SB-Mid-server- / SB-Mid-client-, production memakai Mid-server- / Mid-client-.');
            if (! $this->confirm('Tetap simpan konfigurasi ini?', false)) {
                return self::FAILURE;
            }
        }

        if ($this->isLocalUrl($appUrl)) {
            $this->warn('APP_URL masih lokal. Midtrans tidak bisa mengirim webhook ke localhost/127.0.0.1.');
            $this->warn('Gunakan URL tunnel publik (misalnya ngrok/cloudflared) agar pembayaran otomatis terkonfirmasi.');
        }

        $this->updateEnv('MIDTRANS_SERVER_KEY', $serverKey);
        $this->updateEnv('MIDTRANS_CLIENT_KEY', $clientKey);
        $this->updateEnv('MIDTRANS_IS_PRODUCTION', $newProduction ? 'true' : 'false');
        $this->updateEnv('APP_URL', $appUrl);

        Artisan::call('config:clear');

        $this->newLine();
        $this->info('Konfigurasi Midtrans disimpan dan cache konfigurasi dibersihkan.');
        $this->line('Mode: '.($newProduction ? 'Production' : 'Sandbox'));
        $this->line('Webhook URL (isi di dashboard Midtrans): '.$appUrl.'/api/v1/payments/midtrans/webhook');
        $this->line('Callback selesai: '.$appUrl.'/payment/finish');
        $this->newLine();
        $this->line('Langkah berikutnya:');
        $this->line('1. Daftarkan Webhook URL di dashboard Midtrans (Settings > Payment > Notification URL).');
        $this->line('2. Jalankan Mobile dengan --dart-define=USE_FAKE=false.');
        $this->line('3. Uji pembayaran Sandbox, lalu cek order berubah dari pending_payment ke queued.');

        return self::SUCCESS;
    }

    private function check(string $serverKey, string $clientKey, string $appUrl, bool $production): int
    {
        $configured = $serverKey !== '' && $clientKey !== '';

        $this->line('Status : '.($configured ? '<info>lengkap</info>' : '<error>belum lengkap</error>'));
        $this->line('Mode   : '.($production ? 'Production' : 'Sandbox'));
        $this->line('APP_URL: '.($appUrl !== '' ? $appUrl : '(kosong)'));

        if ($configured) {
            $this->line('Webhook: '.$appUrl.'/api/v1/payments/midtrans/webhook');
        } else {
            $this->newLine();
            $this->line('Isi kunci dengan: docker compose exec php php artisan midtrans:configure');
        }

        if ($appUrl !== '' && $this->isLocalUrl($appUrl)) {
            $this->newLine();
            $this->warn('APP_URL masih lokal; webhook Midtrans membutuhkan URL publik.');
        }

        return $configured ? self::SUCCESS : self::FAILURE;
    }

    private function ping(string $serverKey, bool $production): int
    {
        $baseUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $probe = 'ping-'.Str::lower(Str::random(10));

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->get($baseUrl.'/v2/'.$probe.'/status');
        } catch (\Throwable $e) {
            $this->error('Tidak bisa menghubungi Midtrans: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($response->status() === 401) {
            $this->error('Kunci ditolak Midtrans (HTTP 401). Periksa Server Key dan mode Sandbox/Production.');

            return self::FAILURE;
        }

        // 404 berarti kredensial diterima, hanya order percobaan yang tidak ada.
        if (in_array($response->status(), [200, 404], true)) {
            $this->info('Koneksi dan kredensial Midtrans valid.');

            return self::SUCCESS;
        }

        $this->warn('Midtrans membalas HTTP '.$response->status().'. Coba lagi nanti.');

        return self::FAILURE;
    }

    private function isLocalUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with((string) $host, '.test');
    }

    private function updateEnv(string $key, string $value): void
    {
        $path = base_path('.env');
        $content = (string) File::get($path);
        $escaped = preg_match('/[\s#"]/', $value) === 1
            ? '"'.str_replace('"', '\"', $value).'"'
            : $value;

        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
        $line = $key.'='.$escaped;

        if (preg_match($pattern, $content) === 1) {
            $content = (string) preg_replace($pattern, $line, $content, 1);
        } else {
            $content = rtrim($content, "\n")."\n".$line."\n";
        }

        File::put($path, $content);
    }
}
