<?php

namespace Acme\UserDiscounts;

use Acme\UserDiscounts\Events\DiscountApplied;
use Acme\UserDiscounts\Events\DiscountAssigned;
use Acme\UserDiscounts\Events\DiscountRevoked;
use Acme\UserDiscounts\Models\Discount;
use Acme\UserDiscounts\Models\UserDiscount;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;

class DiscountService
{
    public function __construct(
        private ConnectionInterface $db,
        private Dispatcher $events
    ) {}

    public function assign(int $userId, int $discountId): void
    {
        $discount = Discount::query()->findOrFail($discountId);
        UserDiscount::query()->updateOrCreate(
            ['user_id' => $userId, 'discount_id' => $discount->id],
            []
        );

        $this->events->dispatch(new DiscountAssigned($userId, $discount->id));
    }

    public function revoke(int $userId, int $discountId): void
    {
        $userDiscount = UserDiscount::query()
            ->where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->first();

        if ($userDiscount) {
            $userDiscount->revoked = true;
            $userDiscount->save();
        }

        $this->events->dispatch(new DiscountRevoked($userId, $discountId));
    }

    /**
     * Return eligible discounts for the user at this moment.
     */
    public function eligibleFor(int $userId): array
    {
        $assignments = UserDiscount::query()
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->get();

        $discounts = Discount::query()
            ->whereIn('id', $assignments->pluck('discount_id'))
            ->get()
            ->keyBy('id');

        $eligible = [];
        foreach ($assignments as $a) {
            $d = $discounts[$a->discount_id] ?? null;
            if (!$d) {
                continue;
            }
            if (!$d->isCurrentlyActive()) {
                continue;
            }
            if ($d->per_user_usage_limit !== null && $a->usage_count >= $d->per_user_usage_limit) {
                continue; // usage cap reached
            }
            $eligible[] = $d;
        }
        return $eligible;
    }

    /**
     * Apply eligible discounts deterministically and idempotently.
     * Returns [amountBefore, amountAfter, appliedDiscounts([id, amount_delta])]
     */
    public function apply(int $userId, float $amount, ?int $orderId = null): array
    {
        $config = config('user_discounts');
        $stackingOrder = Arr::get($config, 'stacking_order', 'percentage_then_fixed');
        $maxPercentCap = (float) Arr::get($config, 'max_percentage_cap', 80);
        $rounding = Arr::get($config, 'rounding', 'round');
        $precision = (int) Arr::get($config, 'rounding_precision', 2);

        $amountBefore = $amount;

        // Deterministic selection and application happens inside a transaction with row locks
        $result = $this->db->transaction(function () use ($userId, $amount, $orderId, $stackingOrder, $maxPercentCap, $rounding, $precision) {
            // Lock user_discounts rows for update to avoid concurrent double-increment
            $assignments = UserDiscount::query()
                ->where('user_id', $userId)
                ->where('revoked', false)
                ->lockForUpdate()
                ->get();

            if ($assignments->isEmpty()) {
                return [$amount, $amount, []];
            }

            $discounts = Discount::query()
                ->whereIn('id', $assignments->pluck('discount_id'))
                ->get()
                ->keyBy('id');

            $eligible = [];
            foreach ($assignments as $a) {
                $d = $discounts[$a->discount_id] ?? null;
                if (!$d || !$d->isCurrentlyActive()) {
                    continue;
                }
                if ($d->per_user_usage_limit !== null && $a->usage_count >= $d->per_user_usage_limit) {
                    continue;
                }
                $eligible[] = ['discount' => $d, 'assignment' => $a];
            }

            if (empty($eligible)) {
                return [$amount, $amount, []];
            }

            // Deterministic ordering: by type then value then id
            usort($eligible, function ($l, $r) use ($stackingOrder) {
                $order = $stackingOrder === 'fixed_then_percentage' ? ['fixed', 'percentage'] : ['percentage', 'fixed'];
                $lt = array_search($l['discount']->type, $order, true);
                $rt = array_search($r['discount']->type, $order, true);
                if ($lt !== $rt) return $lt <=> $rt;
                if ($l['discount']->value != $r['discount']->value) return $l['discount']->value <=> $r['discount']->value;
                return $l['discount']->id <=> $r['discount']->id;
            });

            $workingAmount = $amount;
            $applied = [];
            $percentAccumulated = 0.0;

            foreach ($eligible as $row) {
                $d = $row['discount'];

                if ($d->type === 'percentage') {
                    $allowed = max(0.0, min($d->value, $maxPercentCap - $percentAccumulated));
                    if ($allowed <= 0.0) {
                        continue;
                    }
                    // Calculate percentage on original amount, not working amount
                    $delta = $amount * ($allowed / 100.0);
                    $workingAmount -= $delta;
                    $percentAccumulated += $allowed;
                } else { // fixed
                    $delta = min($workingAmount, (float) $d->value);
                    $workingAmount -= $delta;
                }

                $applied[] = ['id' => $d->id, 'delta' => round($delta, 2)];

                // Increment usage atomically for each applied discount
                $assign = $row['assignment'];
                $assign->increment('usage_count');
            }

            $workingAmount = $this->applyRounding($workingAmount, $rounding, $precision);

            // Audit row
            $this->db->table('discount_audits')->insert([
                'user_id' => $userId,
                'discount_id' => $applied[0]['id'] ?? null,
                'action' => 'applied',
                'order_id' => $orderId,
                'amount_before' => $amount,
                'amount_after' => $workingAmount,
                'meta' => json_encode(['applied' => $applied]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$amount, $workingAmount, $applied];
        }, 3);

        [$amountBefore, $amountAfter, $appliedDiscounts] = $result;
        $this->events->dispatch(new DiscountApplied($userId, $appliedDiscounts, (float) $amountBefore, (float) $amountAfter));
        return $result;
    }

    private function applyRounding(float $value, string $mode, int $precision): float
    {
        return match ($mode) {
            'none' => $value,
            'floor' => floor($value * (10 ** $precision)) / (10 ** $precision),
            'ceil' => ceil($value * (10 ** $precision)) / (10 ** $precision),
            'bankers' => round($value, $precision, PHP_ROUND_HALF_EVEN),
            default => round($value, $precision),
        };
    }
}




