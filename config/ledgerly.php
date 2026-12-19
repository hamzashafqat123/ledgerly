<?php

return [
    /*
     * Rounding for every money calculation: "half_up" (default; 0.5 rounds away from zero)
     * or "half_even" (banker's rounding). See App\Domain\Money\RoundingMode.
     */
    'rounding' => env('LEDGERLY_ROUNDING', 'half_up'),

    /* Due date used when an invoice is sent without one: issue date + N days. */
    'payment_terms_days' => (int) env('LEDGERLY_PAYMENT_TERMS_DAYS', 30),

    /*
     * Demo mode: the page at "/" signs visitors in as this read-only viewer.
     * Turn off in any real deployment.
     */
    'demo' => (bool) env('LEDGERLY_DEMO', false),
    'demo_user' => env('LEDGERLY_DEMO_USER', 'viewer@northwind.test'),
];
