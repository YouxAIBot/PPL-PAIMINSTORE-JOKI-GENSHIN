<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rincian order Explore per daerah. Nama daerah dan harga disimpan sebagai snapshot.
 */
class OrderExploreItem extends Model
{
    protected $fillable = [
        'order_id',
        'area_id',
        'area_name',
        'progress',
        'mode',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
