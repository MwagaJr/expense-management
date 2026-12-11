<?php

return [
    // Every amount is also stored in this currency. Choose it before recording real data:
    // existing base amounts are not converted if it changes.
    'base_currency' => env('BASE_CURRENCY', 'USD'),

    'receipts' => [
        'disk' => 'receipts',
        'max_kb' => 10240,
        'max_pages' => 3,
        'max_pixels' => 40_000_000,
        'min_side' => 200,
        'mimes' => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'application/pdf' => ['pdf'],
        ],
    ],

    'ocr' => [
        'languages' => env('OCR_LANGUAGES', 'eng'),
        'dpi' => 300,
        'timeout' => 90,
        // Below this mean word confidence, the page is read again with stronger clean-up.
        'retry_below' => 75,
    ],
];
