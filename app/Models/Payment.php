<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'transaction_id', 'payment_type', 'transaction_status', 'raw_response'])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'raw_response' => 'array',
        ];
    }

    /**
     * Notifikasi yang berarti uang pelanggan sudah diterima.
     */
    public function scopeReceived(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->where('transaction_status', 'settlement')
                ->orWhere(function (Builder $query) {
                    $query->where('transaction_status', 'capture')
                        ->where(fn (Builder $q) => $q->whereNull('raw_response->fraud_status')
                            ->orWhere('raw_response->fraud_status', 'accept'));
                });
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
