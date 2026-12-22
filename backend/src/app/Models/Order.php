<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Order joki (ERD bagian 2.4).
 *
 * price_snapshot dan est_hours_snapshot menyimpan harga/jam saat pesanan dibuat,
 * sehingga perubahan paket tidak mengubah order lama.
 */
class Order extends Model
{
    protected $fillable = [
        'order_no',
        'user_id',
        'package_id',
        'booster_id',
        'status',
        'price_snapshot',
        'total_amount',
        'est_hours_snapshot',
        'queue_priority',
        'customer_notes',
        'cancel_reason',
        'paid_at',
        'started_at',
        'completed_at',
        'service_name',
        'region_id',
        'explore_mode',
        'requires_approval',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'price_snapshot' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'est_hours_snapshot' => 'integer',
            'queue_priority' => 'integer',
            'paid_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'requires_approval' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Order Explore yang belum disetujui admin: belum boleh dibayar.
     */
    public function awaitingAdmin(): bool
    {
        return $this->requires_approval
            && $this->approved_at === null
            && $this->status === OrderStatus::PendingPayment;
    }

    /**
     * Status untuk aplikasi Mobile: awaiting_admin saat menunggu persetujuan admin.
     */
    public function apiStatus(): string
    {
        return $this->awaitingAdmin() ? 'awaiting_admin' : $this->status->value;
    }

    /**
     * Batas waktu bayar: 24 jam sejak disetujui admin (Explore) atau sejak dibuat.
     */
    public function paymentDeadline(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== OrderStatus::PendingPayment || $this->awaitingAdmin()) {
            return null;
        }

        return ($this->approved_at ?? $this->created_at)?->copy()->addHours(24);
    }

    /**
     * Nama layanan: nama paket, atau nama layanan Explore jika tanpa paket.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->package?->name ?? $this->service_name ?? 'Layanan dihapus';
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(ExploreRegion::class, 'region_id');
    }

    public function exploreItems(): HasMany
    {
        return $this->hasMany(OrderExploreItem::class, 'order_id')->orderBy('id');
    }

    /** Pengguna (customer) pemilik order. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Booster yang ditugaskan, nullable. */
    public function booster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booster_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(JokiPackage::class, 'package_id');
    }

    public function gameAccount(): HasOne
    {
        return $this->hasOne(OrderGameAccount::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id')->latestOfMany();
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'order_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'order_id');
    }
}
