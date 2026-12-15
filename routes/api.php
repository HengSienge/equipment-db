<?php

use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\LoanController;
use Illuminate\Support\Facades\Route;

Route::get('/equipment', [EquipmentController::class, 'index']);
Route::post('/equipment/import', [EquipmentController::class, 'import']);

Route::post('/loans/checkout', [LoanController::class, 'checkout']);
Route::post('/loans/{loan}/return', [LoanController::class, 'returnItem']);

Route::get('/reports/overdue', [LoanController::class, 'overdueReport']);
