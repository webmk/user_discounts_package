<?php

namespace Tests\Unit;

use Acme\UserDiscounts\DiscountService;
use Acme\UserDiscounts\Models\Discount;
use Acme\UserDiscounts\Models\UserDiscount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Ensure package migrations are loaded
        $this->artisan('migrate', ['--path' => 'packages/user-discounts/database/migrations', '--realpath' => true])->run();
    }

    public function test_percentage_cap_and_usage_limit_enforced(): void
    {
        config()->set('user_discounts.max_percentage_cap', 20); // cap at 20%
        config()->set('user_discounts.stacking_order', 'percentage_then_fixed');
        config()->set('user_discounts.rounding', 'round');
        config()->set('user_discounts.rounding_precision', 2);

        $p10 = Discount::query()->create([
            'code' => 'P10',
            'type' => 'percentage',
            'value' => 10,
            'active' => true,
            'per_user_usage_limit' => 1,
        ]);

        $p15 = Discount::query()->create([
            'code' => 'P15',
            'type' => 'percentage',
            'value' => 15,
            'active' => true,
            'per_user_usage_limit' => 5,
        ]);

        $f5 = Discount::query()->create([
            'code' => 'F5',
            'type' => 'fixed',
            'value' => 5,
            'active' => true,
            'per_user_usage_limit' => 10,
        ]);

        $service = app(DiscountService::class);

        $userId = 1;
        $service->assign($userId, $p10->id);
        $service->assign($userId, $p15->id);
        $service->assign($userId, $f5->id);

        // First application on 100.00
        [$before, $after, $applied] = $service->apply($userId, 100.0, orderId: 1001);
        $this->assertSame(100.0, $before);
        // Percentage stack capped at 20%: 100 - 20 = 80, then - 5 fixed = 75
        $this->assertSame(75.0, $after);
        $this->assertNotEmpty($applied);

        // P10 had usage limit 1 -> becomes ineligible now
        $eligible = $service->eligibleFor($userId);
        $this->assertCount(2, $eligible); // P15 and F5 remaining

        // Apply again: 100 with only P15 (15%) and F5 -> 100 - 15 = 85 - 5 = 80
        [$before2, $after2] = $service->apply($userId, 100.0, orderId: 1002);
        $this->assertSame(80.0, $after2);

        // Revoke F5 and ensure not applied
        $service->revoke($userId, $f5->id);
        [$before3, $after3] = $service->apply($userId, 100.0, orderId: 1003);
        // Only P15 now -> 85
        $this->assertSame(85.0, $after3);
    }
}




