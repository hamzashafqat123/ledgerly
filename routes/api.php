<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\InvoiceDocumentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettlementController;
use Illuminate\Support\Facades\Route;

Route::post('auth/token', [AuthController::class, 'issueToken'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('me', [AuthController::class, 'me']);
    Route::delete('auth/token', [AuthController::class, 'revoke']);

    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('products', ProductController::class);
    Route::apiResource('invoices', InvoiceController::class);

    Route::prefix('invoices/{invoice}')->group(function (): void {
        Route::post('send', [InvoiceController::class, 'send']);
        Route::post('void', [InvoiceController::class, 'void']);
        Route::get('payments', [SettlementController::class, 'payments']);
        Route::post('payments', [SettlementController::class, 'recordPayment']);
        Route::post('credit-notes', [SettlementController::class, 'issueCreditNote']);
        Route::get('pdf', [InvoiceDocumentController::class, 'pdf']);
        Route::get('audit', [InvoiceDocumentController::class, 'audit']);
    });

    Route::prefix('reports')->group(function (): void {
        Route::get('summary', [ReportController::class, 'summary']);
        Route::get('aged-receivables', [ReportController::class, 'agedReceivables']);
        Route::get('revenue', [ReportController::class, 'revenue']);
    });
});
