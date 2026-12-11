<?php

use App\Http\Controllers\Api\AdjustmentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExchangeRateController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\ReimbursementController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportDecisionController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::get('meta', MetaController::class);
    Route::get('dashboard', DashboardController::class);

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read', [NotificationController::class, 'read']);

    Route::apiResource('expenses', ExpenseController::class);

    Route::post('receipts', [ReceiptController::class, 'store'])->middleware('throttle:uploads');
    Route::get('receipts/{receipt}', [ReceiptController::class, 'show']);
    Route::get('receipts/{receipt}/preview', [ReceiptController::class, 'preview']);
    Route::get('receipts/{receipt}/file', [ReceiptController::class, 'file']);
    Route::post('receipts/{receipt}/retry', [ReceiptController::class, 'retry'])->middleware('throttle:uploads');
    Route::delete('receipts/{receipt}', [ReceiptController::class, 'destroy']);

    Route::apiResource('reports', ReportController::class);
    Route::prefix('reports/{report}')->controller(ReportDecisionController::class)->group(function () {
        Route::post('submit', 'submit');
        Route::post('recall', 'recall');
        Route::post('start-review', 'startReview');
        Route::post('approve', 'approve');
        Route::post('reject', 'reject');
        Route::post('request-correction', 'requestCorrection');
        Route::post('comments', 'comment');
    });

    Route::middleware('can.do:reimbursements.manage')->group(function () {
        Route::get('reimbursements', [ReimbursementController::class, 'index']);
        Route::post('reports/{report}/reimbursements', [ReimbursementController::class, 'store']);
    });

    Route::get('adjustments', [AdjustmentController::class, 'index'])->middleware('can.do:adjustments.request|adjustments.authorize');
    Route::post('report-items/{item}/adjustments', [AdjustmentController::class, 'store'])->middleware('can.do:adjustments.request');
    Route::post('adjustments/{adjustment}/decide', [AdjustmentController::class, 'decide'])->middleware('can.do:adjustments.authorize');

    Route::middleware('can.do:financial-reports.view')->group(function () {
        Route::get('financial-reports/{type}', [FinancialReportController::class, 'show']);
        Route::get('financial-reports/{type}/export', [FinancialReportController::class, 'export'])->middleware('throttle:exports');
    });

    Route::get('exchange-rates', [ExchangeRateController::class, 'index']);
    Route::middleware('can.do:rates.manage')->group(function () {
        Route::post('exchange-rates', [ExchangeRateController::class, 'store']);
        Route::delete('exchange-rates/{rate}', [ExchangeRateController::class, 'destroy']);
    });

    Route::middleware('can.do:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'index']);
        Route::post('settings/categories', [SettingsController::class, 'storeCategory']);
        Route::patch('settings/categories/{category}', [SettingsController::class, 'updateCategory']);
        Route::post('settings/departments', [SettingsController::class, 'storeDepartment']);
        Route::patch('settings/departments/{department}', [SettingsController::class, 'updateDepartment']);
        Route::post('settings/limits', [SettingsController::class, 'storeLimit']);
        Route::patch('settings/limits/{limit}', [SettingsController::class, 'updateLimit']);
        Route::delete('settings/limits/{limit}', [SettingsController::class, 'destroyLimit']);
    });

    Route::middleware('can.do:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::patch('users/{user}', [UserController::class, 'update']);
    });

    Route::get('audit-logs', AuditLogController::class)->middleware('can.do:audit.view');
});
