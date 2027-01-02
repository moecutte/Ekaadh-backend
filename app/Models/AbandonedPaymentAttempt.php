<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pending charge the customer walked away from, watched in case it is approved later. */
class AbandonedPaymentAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'checked_at' => 'datetime'];
    }

    public static function needingRefund(?int $orderId = null)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('abandoned_payment_attempts')) {
            return collect();
        }

        return static::with('order.payment')->where('status', 'duplicate')
            ->when($orderId, fn ($q) => $q->where('order_id', $orderId))->latest()->limit(50)->get();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
