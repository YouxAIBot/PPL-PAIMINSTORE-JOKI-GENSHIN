<?php

namespace App\Console\Commands;

use App\Models\OrderGameAccount;
use App\Services\Audit\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeOrderCredentials extends Command
{
    protected $signature = 'orders:purge-credentials';

    protected $description = 'Hapus kredensial game yang sudah melewati masa purge 7 hari';

    public function handle(ActivityLogger $activityLogger): int
    {
        $purged = 0;

        OrderGameAccount::query()
            ->whereNotNull('purge_at')
            ->where('purge_at', '<=', now())
            ->whereNotNull('credential_encrypted')
            ->with('order')
            ->orderBy('order_id')
            ->chunkById(100, function ($accounts) use ($activityLogger, &$purged): void {
                foreach ($accounts as $account) {
                    $didPurge = DB::transaction(function () use ($account, $activityLogger): bool {
                        $locked = OrderGameAccount::query()
                            ->whereKey($account->getKey())
                            ->lockForUpdate()
                            ->first();

                        if (! $locked || $locked->credential_encrypted === null || $locked->purge_at === null || $locked->purge_at->gt(now())) {
                            return false;
                        }

                        $locked->update(['credential_encrypted' => null]);

                        $activityLogger->record(
                            actorId: null,
                            action: 'order.credentials.purged',
                            entityType: 'order',
                            entityId: (int) $locked->order_id,
                            meta: ['order_no' => $locked->order?->order_no],
                            ip: null,
                        );

                        return true;
                    });

                    if ($didPurge) {
                        $purged++;
                    }
                }
            });

        $this->info("Kredensial dihapus: {$purged}");

        return self::SUCCESS;
    }
}
