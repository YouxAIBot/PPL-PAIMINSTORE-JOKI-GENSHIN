<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Tujuan pembayaran manual. Selama belum diatur di panel, nilai dari .env dipakai.
 */
class PaymentSetting extends Model
{
    protected $fillable = ['qris_path', 'bank_name', 'account_number', 'account_name'];

    public static function current(): self
    {
        return static::query()->first() ?? new self([
            'bank_name' => config('services.manual_transfer.bank_name'),
            'account_number' => config('services.manual_transfer.account_number'),
            'account_name' => config('services.manual_transfer.account_name'),
        ]);
    }

    public function qrisUrl(): ?string
    {
        return $this->qris_path ? Storage::disk('public')->url($this->qris_path) : null;
    }
}
