<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'Campus Equipment Loan System (DB-Focused)',
    'endpoints' => [
        'GET /api/equipment',
        'POST /api/loans/checkout',
        'POST /api/loans/{loan}/return',
        'GET /api/reports/overdue',
        'POST /api/equipment/import',
    ],
]));
