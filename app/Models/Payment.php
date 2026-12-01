<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'gateway_payload' => 'array',
    ];

    protected $hidden = ['gateway_payload'];

    /** Send a refund back through the gateway that took the money. */
    public function refundOnline(float $amount): self
    {
        return match ($this->method) {
            'cashfree' => app(\App\Services\CashfreeService::class)->refund($this, $amount),
            'razorpay' => app(\App\Services\RazorpayService::class)->refund($this, $amount),
            default => throw \Illuminate\Validation\ValidationException::withMessages(['payment' => 'Only online payments can be refunded here. Record cash refunds as a negative payment.']),
        };
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
