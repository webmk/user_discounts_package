<?php

return [
    // Order in which discounts are stacked deterministically.
    // Supported: 'percentage_then_fixed', 'fixed_then_percentage'
    'stacking_order' => env('DISCOUNT_STACKING_ORDER', 'percentage_then_fixed'),

    // Max total percentage cap when stacking percentage discounts (0-100).
    'max_percentage_cap' => (float) env('DISCOUNT_MAX_PERCENT_CAP', 80),

    // Rounding mode for final price. Supported: 'none', 'round', 'floor', 'ceil', 'bankers'
    'rounding' => env('DISCOUNT_ROUNDING', 'round'),
    'rounding_precision' => (int) env('DISCOUNT_ROUNDING_PRECISION', 2),
];




