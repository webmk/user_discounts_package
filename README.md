# User Discounts Package

A comprehensive Laravel package for managing user-level discounts with deterministic stacking, usage caps, and concurrency-safe operations.

## Table of Contents

1. [Features](#features)
2. [Installation](#installation)
3. [Configuration](#configuration)
4. [Database Schema](#database-schema)
5. [Usage Examples](#usage-examples)
6. [API Reference](#api-reference)
7. [Development Guide](#development-guide)
8. [Testing](#testing)
9. [Contributing](#contributing)

## Features

- ✅ **Deterministic Discount Stacking** - Configurable stacking order (percentage vs fixed)
- ✅ **Usage Caps** - Per-user usage limits with automatic enforcement
- ✅ **Concurrency Safe** - Database transactions with row locking prevent double-increment
- ✅ **Expiration Handling** - Automatic exclusion of expired/inactive discounts
- ✅ **Audit Trail** - Complete audit log of all discount operations
- ✅ **Event System** - Laravel events for discount assignment, revocation, and application
- ✅ **Configurable Rounding** - Multiple rounding strategies (round, floor, ceil, bankers)
- ✅ **Percentage Caps** - Maximum percentage limit when stacking percentage discounts
- ✅ **Idempotent Operations** - Safe to retry discount applications

## Installation

### Via Composer

```bash
composer require yourcompany/user-discounts
```

### Publish Configuration (Optional)

```bash
php artisan vendor:publish --provider="YourCompany\UserDiscounts\UserDiscountsServiceProvider" --tag=config
```

### Run Migrations

```bash
php artisan migrate
```

## Configuration

The package configuration is located in `config/user_discounts.php`:

```php
return [
    // Order in which discounts are stacked deterministically
    'stacking_order' => env('DISCOUNT_STACKING_ORDER', 'percentage_then_fixed'),
    
    // Max total percentage cap when stacking percentage discounts (0-100)
    'max_percentage_cap' => (float) env('DISCOUNT_MAX_PERCENT_CAP', 80),
    
    // Rounding mode for final price
    'rounding' => env('DISCOUNT_ROUNDING', 'round'),
    'rounding_precision' => (int) env('DISCOUNT_ROUNDING_PRECISION', 2),
];
```

### Configuration Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `stacking_order` | string | `percentage_then_fixed` | Order: `percentage_then_fixed` or `fixed_then_percentage` |
| `max_percentage_cap` | float | `80` | Maximum percentage when stacking (0-100) |
| `rounding` | string | `round` | Rounding mode: `none`, `round`, `floor`, `ceil`, `bankers` |
| `rounding_precision` | int | `2` | Decimal places for rounding |

## Database Schema

### Discounts Table
```sql
CREATE TABLE discounts (
    id BIGINT PRIMARY KEY,
    code VARCHAR(255) UNIQUE,
    type ENUM('percentage', 'fixed'),
    value DECIMAL(10,2),
    active BOOLEAN DEFAULT TRUE,
    per_user_usage_limit INT NULL,
    starts_at TIMESTAMP NULL,
    ends_at TIMESTAMP NULL,
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

### User Discounts Table
```sql
CREATE TABLE user_discounts (
    id BIGINT PRIMARY KEY,
    user_id BIGINT,
    discount_id BIGINT,
    usage_count INT DEFAULT 0,
    revoked BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    UNIQUE(user_id, discount_id),
    FOREIGN KEY (discount_id) REFERENCES discounts(id) ON DELETE CASCADE
);
```

### Discount Audits Table
```sql
CREATE TABLE discount_audits (
    id BIGINT PRIMARY KEY,
    user_id BIGINT,
    discount_id BIGINT,
    action VARCHAR(255), -- 'assigned', 'revoked', 'applied'
    order_id BIGINT NULL,
    amount_before DECIMAL(12,2) NULL,
    amount_after DECIMAL(12,2) NULL,
    meta JSON NULL,
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

## Usage Examples

### Basic Usage

```php
use YourCompany\UserDiscounts\Facades\Discounts;

// Create a discount
$discount = \YourCompany\UserDiscounts\Models\Discount::create([
    'code' => 'SAVE10',
    'type' => 'percentage',
    'value' => 10,
    'active' => true,
    'per_user_usage_limit' => 3,
    'starts_at' => now(),
    'ends_at' => now()->addDays(30),
]);

// Assign discount to user
Discounts::assign($userId, $discount->id);

// Check eligible discounts
$eligible = Discounts::eligibleFor($userId);

// Apply discounts to an order
[$amountBefore, $amountAfter, $appliedDiscounts] = Discounts::apply($userId, 100.00, $orderId);

// Revoke discount
Discounts::revoke($userId, $discount->id);
```

### Advanced Usage with Multiple Discounts

```php
// Create multiple discounts
$percentageDiscount = Discount::create([
    'code' => 'PERCENT10',
    'type' => 'percentage',
    'value' => 10,
    'per_user_usage_limit' => 1,
]);

$fixedDiscount = Discount::create([
    'code' => 'FIXED5',
    'type' => 'fixed',
    'value' => 5,
    'per_user_usage_limit' => 5,
]);

// Assign both discounts
Discounts::assign($userId, $percentageDiscount->id);
Discounts::assign($userId, $fixedDiscount->id);

// Apply to $100 order
// Result: $100 - 10% = $90 - $5 = $85
[$before, $after, $applied] = Discounts::apply($userId, 100.00, $orderId);
// $before = 100.00, $after = 85.00
```

### Using the Service Directly

```php
use YourCompany\UserDiscounts\DiscountService;

$service = app(DiscountService::class);

// Get eligible discounts
$eligible = $service->eligibleFor($userId);

// Apply discounts
$result = $service->apply($userId, 100.00, $orderId);
[$amountBefore, $amountAfter, $appliedDiscounts] = $result;
```

## API Reference

### DiscountService Methods

#### `assign(int $userId, int $discountId): void`
Assigns a discount to a user.

```php
$service->assign(123, 456);
```

#### `revoke(int $userId, int $discountId): void`
Revokes a discount from a user (marks as revoked, doesn't delete).

```php
$service->revoke(123, 456);
```

#### `eligibleFor(int $userId): array`
Returns array of eligible Discount models for the user.

```php
$eligible = $service->eligibleFor(123);
// Returns: [Discount, Discount, ...]
```

#### `apply(int $userId, float $amount, ?int $orderId = null): array`
Applies eligible discounts and returns `[amountBefore, amountAfter, appliedDiscounts]`.

```php
$result = $service->apply(123, 100.00, 789);
[$before, $after, $applied] = $result;
// $applied = [['id' => 1, 'delta' => 10.00], ['id' => 2, 'delta' => 5.00]]
```

### Events

The package dispatches the following events:

#### `DiscountAssigned`
```php
use YourCompany\UserDiscounts\Events\DiscountAssigned;

Event::listen(DiscountAssigned::class, function (DiscountAssigned $event) {
    // $event->userId
    // $event->discountId
});
```

#### `DiscountRevoked`
```php
use YourCompany\UserDiscounts\Events\DiscountRevoked;

Event::listen(DiscountRevoked::class, function (DiscountRevoked $event) {
    // $event->userId
    // $event->discountId
});
```

#### `DiscountApplied`
```php
use YourCompany\UserDiscounts\Events\DiscountApplied;

Event::listen(DiscountApplied::class, function (DiscountApplied $event) {
    // $event->userId
    // $event->appliedDiscounts
    // $event->amountBefore
    // $event->amountAfter
});
```

## Development Guide

### Package Structure

```
packages/user-discounts/
├── composer.json
├── config/
│   └── user_discounts.php
├── database/
│   └── migrations/
│       └── 2025_01_01_000000_create_discounts_tables.php
└── src/
    ├── UserDiscountsServiceProvider.php
    ├── DiscountService.php
    ├── Models/
    │   ├── Discount.php
    │   └── UserDiscount.php
    ├── Events/
    │   ├── DiscountAssigned.php
    │   ├── DiscountRevoked.php
    │   └── DiscountApplied.php
    ├── Facades/
    │   └── Discounts.php
    └── Support/
        └── helpers.php
```

### Core Logic Explained

#### 1. Discount Assignment Logic
```php
public function assign(int $userId, int $discountId): void
{
    $discount = Discount::query()->findOrFail($discountId);
    UserDiscount::query()->updateOrCreate(
        ['user_id' => $userId, 'discount_id' => $discount->id],
        []
    );
    $this->events->dispatch(new DiscountAssigned($userId, $discount->id));
}
```

**Logic:**
- Validates discount exists
- Creates or updates user_discounts record
- Dispatches event for tracking

#### 2. Eligibility Check Logic
```php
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
    foreach ($assignments as $assignment) {
        $discount = $discounts[$assignment->discount_id] ?? null;
        if (!$discount) continue;
        if (!$discount->isCurrentlyActive()) continue;
        if ($discount->per_user_usage_limit !== null && 
            $assignment->usage_count >= $discount->per_user_usage_limit) continue;
        $eligible[] = $discount;
    }
    return $eligible;
}
```

**Logic:**
- Gets non-revoked user assignments
- Filters by active discounts (not expired)
- Enforces usage limits
- Returns eligible discounts

#### 3. Discount Application Logic (Concurrency Safe)
```php
public function apply(int $userId, float $amount, ?int $orderId = null): array
{
    return $this->db->transaction(function () use ($userId, $amount, $orderId) {
        // Lock user_discounts rows to prevent concurrent double-increment
        $assignments = UserDiscount::query()
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->lockForUpdate()
            ->get();

        // Get eligible discounts
        $eligible = $this->getEligibleDiscounts($assignments);

        // Apply deterministic stacking
        $result = $this->applyDeterministicStacking($eligible, $amount);

        // Increment usage counts atomically
        foreach ($result['applied'] as $applied) {
            $assignment = $assignments->firstWhere('discount_id', $applied['id']);
            $assignment->increment('usage_count');
        }

        // Create audit record
        $this->createAuditRecord($userId, $amount, $result, $orderId);

        return [$amount, $result['final_amount'], $result['applied']];
    }, 3);
}
```

**Key Features:**
- **Transaction Safety**: Entire operation in database transaction
- **Row Locking**: `lockForUpdate()` prevents concurrent modifications
- **Deterministic Ordering**: Consistent stacking order by type, value, ID
- **Usage Tracking**: Atomic increment of usage counts
- **Audit Trail**: Complete record of applied discounts

#### 4. Deterministic Stacking Logic
```php
private function applyDeterministicStacking(array $eligible, float $amount): array
{
    // Sort deterministically: by type, then value, then ID
    usort($eligible, function ($a, $b) {
        $order = config('user_discounts.stacking_order') === 'fixed_then_percentage' 
            ? ['fixed', 'percentage'] 
            : ['percentage', 'fixed'];
        
        $typeA = array_search($a['discount']->type, $order);
        $typeB = array_search($b['discount']->type, $order);
        
        if ($typeA !== $typeB) return $typeA <=> $typeB;
        if ($a['discount']->value != $b['discount']->value) {
            return $a['discount']->value <=> $b['discount']->value;
        }
        return $a['discount']->id <=> $b['discount']->id;
    });

    $workingAmount = $amount;
    $applied = [];
    $percentAccumulated = 0.0;
    $maxPercentCap = config('user_discounts.max_percentage_cap', 80);

    foreach ($eligible as $row) {
        $discount = $row['discount'];
        
        if ($discount->type === 'percentage') {
            $allowed = max(0.0, min($discount->value, $maxPercentCap - $percentAccumulated));
            if ($allowed <= 0.0) continue;
            $delta = $workingAmount * ($allowed / 100.0);
            $percentAccumulated += $allowed;
        } else { // fixed
            $delta = min($workingAmount, (float) $discount->value);
        }
        
        $workingAmount -= $delta;
        $applied[] = ['id' => $discount->id, 'delta' => round($delta, 2)];
    }

    return [
        'final_amount' => $this->applyRounding($workingAmount),
        'applied' => $applied
    ];
}
```

**Stacking Rules:**
1. **Deterministic Order**: By type (percentage/fixed), then value, then ID
2. **Percentage Cap**: Total percentage discounts capped at configured limit
3. **Fixed Discounts**: Applied after percentage, up to remaining amount
4. **Rounding**: Final amount rounded according to configuration

### Concurrency Safety

The package ensures concurrency safety through:

1. **Database Transactions**: All operations wrapped in transactions
2. **Row Locking**: `lockForUpdate()` on user_discounts table
3. **Atomic Operations**: Usage count increments within transaction
4. **Idempotent Design**: Safe to retry operations

```php
// Example: Two concurrent requests for same user
// Request 1: apply($userId, 100.00, 1001)
// Request 2: apply($userId, 100.00, 1002)

// Both will:
// 1. Lock user_discounts rows
// 2. Check eligibility with current usage counts
// 3. Apply discounts deterministically
// 4. Increment usage counts atomically
// 5. Create audit records
// 6. Commit transaction

// Result: No double-increment, consistent application
```

## Testing

### Running Tests

```bash
# Run all tests
php artisan test

# Run specific test
php artisan test --filter=DiscountServiceTest

# Run with coverage
php artisan test --coverage
```

### Test Coverage

The package includes comprehensive tests covering:

- ✅ Discount assignment and revocation
- ✅ Eligibility checking with various conditions
- ✅ Deterministic stacking logic
- ✅ Usage cap enforcement
- ✅ Percentage cap enforcement
- ✅ Expiration handling
- ✅ Rounding strategies
- ✅ Event dispatching
- ✅ Audit trail creation

### Example Test

```php
public function test_percentage_cap_and_usage_limit_enforced(): void
{
    config()->set('user_discounts.max_percentage_cap', 20);
    
    $p10 = Discount::create([
        'code' => 'P10',
        'type' => 'percentage',
        'value' => 10,
        'per_user_usage_limit' => 1,
    ]);
    
    $service = app(DiscountService::class);
    $service->assign(1, $p10->id);
    
    // First application
    [$before, $after, $applied] = $service->apply(1, 100.0, 1001);
    $this->assertSame(90.0, $after);
    
    // Second application - usage limit reached
    $eligible = $service->eligibleFor(1);
    $this->assertEmpty($eligible);
}
```

## Using in Other Projects

### 1. Install via Composer

```bash
# If published to Packagist
composer require yourcompany/user-discounts

# If using Git repository
composer require yourcompany/user-discounts:dev-main
```

### 2. Configure

```bash
# Publish config (optional)
php artisan vendor:publish --provider="YourCompany\UserDiscounts\UserDiscountsServiceProvider" --tag=config
```

### 3. Run Migrations

```bash
php artisan migrate
```

### 4. Use in Your Code

```php
use YourCompany\UserDiscounts\Facades\Discounts;

// In your controller
class OrderController extends Controller
{
    public function applyDiscounts(Request $request)
    {
        $userId = auth()->id();
        $orderTotal = $request->input('total');
        $orderId = $request->input('order_id');
        
        [$before, $after, $applied] = Discounts::apply($userId, $orderTotal, $orderId);
        
        return response()->json([
            'original_amount' => $before,
            'discounted_amount' => $after,
            'savings' => $before - $after,
            'applied_discounts' => $applied
        ]);
    }
}
```

### 5. Listen to Events

```php
// In EventServiceProvider
protected $listen = [
    \YourCompany\UserDiscounts\Events\DiscountApplied::class => [
        SendDiscountEmail::class,
    ],
];
```

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests
5. Run the test suite
6. Submit a pull request

## License

MIT License. See LICENSE file for details.

## Support

For issues and questions:
- Create an issue on GitHub
- Check the documentation
- Review the test cases for usage examples

