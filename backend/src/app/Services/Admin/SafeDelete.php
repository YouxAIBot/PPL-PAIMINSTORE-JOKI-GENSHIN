<?php

namespace App\Services\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Conversation;
use App\Models\JokiCategory;
use App\Models\JokiPackage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Storage\R2Storage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Aturan hapus data di panel. Data yang masih dipakai data lain ditolak dengan alasan yang jelas,
 * bukan dengan error foreign key dari database.
 */
class SafeDelete
{
    /** Alasan data tidak boleh dihapus, atau null kalau boleh. */
    public function reason(Model $record): ?string
    {
        return match (true) {
            $record instanceof Order => $this->orderReason($record),
            $record instanceof User => $this->userReason($record),
            $record instanceof JokiPackage => $record->orders()->exists()
                ? 'Paket ini sudah pernah dipesan. Nonaktifkan saja supaya tidak tampil di aplikasi.' : null,
            $record instanceof JokiCategory => $record->packages()->exists()
                ? 'Kategori ini masih punya paket. Pindahkan atau hapus paketnya dulu, atau nonaktifkan kategorinya.' : null,
            $record instanceof Conversation => $record->messages()->exists()
                ? 'Riwayat chat disimpan sebagai bukti percakapan dengan pelanggan, jadi tidak bisa dihapus.' : null,
            default => null,
        };
    }

    public function delete(Model $record): bool
    {
        if ($record instanceof Order) {
            return $this->deleteOrder($record);
        }

        return DB::transaction(function () use ($record): bool {
            if ($record instanceof User) {
                $record->conversations()->delete();
                $record->deviceTokens()->delete();
                $record->tokens()->delete();
            }

            return (bool) $record->delete();
        });
    }

    private function orderReason(Order $order): ?string
    {
        if ($order->paid_at !== null
            || ! in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Cancelled], true)
            || $order->payments()->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Refunded])->exists()) {
            return 'Pesanan ini sudah dibayar atau diproses, jadi harus tetap ada untuk laporan keuangan.';
        }

        if ($order->payments()->where('status', PaymentStatus::Pending)->exists()) {
            return 'Masih ada pembayaran yang menunggu. Tolak dulu buktinya di Verifikasi Transfer, atau tunggu pembayaran Midtrans-nya kedaluwarsa.';
        }

        return null;
    }

    private function userReason(User $user): ?string
    {
        if ($user->is(auth()->user())) {
            return 'Akun yang sedang dipakai login tidak bisa dihapus.';
        }

        $used = $user->orders()->exists()
            || $user->boostedOrders()->exists()
            || $user->reviews()->exists()
            || $user->activityLogs()->exists()
            || DB::table('messages')
                ->where('sender_id', $user->getKey())
                ->orWhereIn('conversation_id', $user->conversations()->select('id'))
                ->exists()
            || Payment::query()->where('verified_by', $user->getKey())->exists();

        return $used ? 'Pengguna ini sudah punya pesanan, chat, atau catatan lain. Pakai tombol Blokir supaya dia tidak bisa login.' : null;
    }

    private function deleteOrder(Order $order): bool
    {
        $proofs = DB::transaction(function () use ($order): ?array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            // Dicek ulang setelah dikunci, karena pelanggan bisa saja membayar di saat yang sama.
            if ($locked === null || $this->orderReason($locked) !== null) {
                return null;
            }

            $proofs = $locked->payments()->whereNotNull('proof_url')->pluck('proof_url')->all();

            // Isi chat tetap disimpan, hanya tautan ke pesanannya yang dilepas.
            $locked->messages()->update(['order_id' => null]);
            $locked->gameAccount()->delete();
            $locked->review()->delete();
            $locked->payments()->delete();
            $locked->exploreItems()->delete();
            $locked->delete();

            app(ActivityLogger::class)->record(
                actorId: auth()->id(),
                action: 'order.deleted',
                entityType: 'order',
                entityId: (int) $locked->getKey(),
                meta: ['order_no' => $locked->order_no, 'status' => $locked->status->value, 'total' => (int) $locked->total_amount],
                ip: request()->ip(),
            );

            return $proofs;
        });

        foreach ($proofs ?? [] as $url) {
            if ($key = strstr((string) $url, 'payments/proofs/')) {
                rescue(fn () => app(R2Storage::class)->delete($key));
            }
        }

        return $proofs !== null;
    }
}
