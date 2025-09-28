<?php

namespace Acme\UserDiscounts\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Discount extends Model
{
    protected $table = 'discounts';

    protected $fillable = [
        'code', 'type', 'value', 'active', 'per_user_usage_limit', 'starts_at', 'ends_at'
    ];

    protected $casts = [
        'active' => 'boolean',
        'value' => 'decimal:2',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function isCurrentlyActive(): bool
    {
        if (!$this->active) {
            return false;
        }

        $now = CarbonImmutable::now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return false;
        }
        return true;
    }
}




