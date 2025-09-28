<?php

namespace Acme\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;

class UserDiscount extends Model
{
    protected $table = 'user_discounts';

    protected $fillable = [
        'user_id', 'discount_id', 'usage_count', 'revoked'
    ];

    protected $casts = [
        'revoked' => 'boolean',
        'usage_count' => 'integer',
    ];
}




