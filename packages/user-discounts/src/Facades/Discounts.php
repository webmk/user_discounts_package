<?php

namespace Acme\UserDiscounts\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void assign(int $userId, int $discountId)
 * @method static void revoke(int $userId, int $discountId)
 * @method static array eligibleFor(int $userId)
 * @method static array apply(int $userId, float $amount, ?int $orderId = null)
 */
class Discounts extends Facade
{
    protected static function getFacadeAccessor()
    {
        return \Acme\UserDiscounts\DiscountService::class;
    }
}




