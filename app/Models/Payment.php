<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'order_id',
        'amount',
        'channel',
        'status',
        'customer_name',
        'customer_phone',
        'customer_email',
        'description',
        'session_id',
        'payment_url',
        'va_number',
        'expired_at',
        'gateway_response',
    ];

    protected $casts = [
        'amount'           => 'integer',
        'expired_at'       => 'datetime',
        'gateway_response' => 'array',
    ];

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired';
    }
}
