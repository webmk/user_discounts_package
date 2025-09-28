<?php

use Acme\UserDiscounts\DiscountService;

if (! function_exists('discounts')) {
    function discounts(): DiscountService
    {
        return app(DiscountService::class);
    }
}




