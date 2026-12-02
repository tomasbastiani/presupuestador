<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Catalog\FormulaController;
use App\Http\Controllers\Api\Catalog\LaborTaskController;
use App\Http\Controllers\Api\Catalog\MaterialController;
use App\Http\Controllers\Api\Catalog\RuleController;
use App\Http\Controllers\Api\Catalog\TradeController;
use App\Http\Controllers\Api\Catalog\WorkItemController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PriceController;
use App\Http\Controllers\Api\PriceImportController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\QuoteInterpretationController;
use App\Http\Controllers\Api\QuoteItemController;
use App\Http\Controllers\Api\QuoteLifecycleController;
use App\Http\Controllers\Api\QuoteLineController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'company'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/company/logo', [CompanyController::class, 'logo']);
        Route::get('/dashboard', DashboardController::class);
        Route::apiResource('customers', CustomerController::class);

        // Catálogo: lectura para todos
        Route::get('/trades', [TradeController::class, 'index']);
        Route::get('/trades/{trade}', [TradeController::class, 'show']);
        Route::get('/materials', [MaterialController::class, 'index']);
        Route::get('/materials/{material}', [MaterialController::class, 'show']);
        Route::get('/labor-tasks', [LaborTaskController::class, 'index']);
        Route::get('/labor-tasks/{labor_task}', [LaborTaskController::class, 'show']);
        Route::get('/work-items', [WorkItemController::class, 'index']);
        Route::get('/work-items/{work_item}', [WorkItemController::class, 'show']);
        Route::get('/work-items/{work_item}/rules', [RuleController::class, 'index']);
        Route::post('/work-items/{work_item}/test', [WorkItemController::class, 'test']);
        Route::post('/formulas/validate', [FormulaController::class, 'validateFormula']);

        // Presupuestos
        Route::post('/quotes/interpret', [QuoteInterpretationController::class, 'interpret'])->middleware('throttle:30,1');
        Route::get('/quotes/{quote}/source-pdf', [QuoteInterpretationController::class, 'sourcePdf']);
        Route::patch('/quote-assumptions/{quoteAssumption}', [QuoteInterpretationController::class, 'updateAssumption']);
        Route::patch('/quote-unrecognized/{quoteUnrecognized}', [QuoteInterpretationController::class, 'updateUnrecognized']);
        Route::patch('/quote-questions/{quoteQuestion}', [QuoteInterpretationController::class, 'updateQuestion']);
        Route::get('/quotes', [QuoteController::class, 'index']);
        Route::post('/quotes', [QuoteController::class, 'store']);
        Route::get('/quotes/{quote}', [QuoteController::class, 'show']);
        Route::put('/quotes/{quote}', [QuoteController::class, 'update']);
        Route::delete('/quotes/{quote}', [QuoteController::class, 'destroy']);
        Route::post('/quotes/{quote}/recalculate', [QuoteController::class, 'recalculate']);
        Route::post('/quotes/{quote}/items', [QuoteItemController::class, 'store']);
        Route::put('/quotes/{quote}/items/{item}', [QuoteItemController::class, 'update']);
        Route::delete('/quotes/{quote}/items/{item}', [QuoteItemController::class, 'destroy']);
        Route::post('/quotes/{quote}/items/{item}/lines', [QuoteItemController::class, 'storeLine']);
        Route::post('/quotes/{quote}/pdf', [QuoteLifecycleController::class, 'generatePdf']);
        Route::get('/quotes/{quote}/pdf', [QuoteLifecycleController::class, 'downloadPdf']);
        Route::post('/quotes/{quote}/send', [QuoteLifecycleController::class, 'send']);
        Route::patch('/quotes/{quote}/status', [QuoteLifecycleController::class, 'status']);
        Route::post('/quotes/{quote}/new-version', [QuoteLifecycleController::class, 'newVersion']);
        Route::post('/quotes/{quote}/duplicate', [QuoteLifecycleController::class, 'duplicate']);
        Route::post('/quotes/{quote}/notes', [QuoteLifecycleController::class, 'addNote']);
        Route::patch('/quote-lines/{quoteLine}', [QuoteLineController::class, 'update']);
        Route::delete('/quote-lines/{quoteLine}', [QuoteLineController::class, 'destroy']);

        Route::middleware('role:owner')->group(function () {
            Route::get('/company', [CompanyController::class, 'show']);
            Route::match(['put', 'post'], '/company', [CompanyController::class, 'update']);
            Route::apiResource('users', UserController::class);

            // Catálogo: escritura
            Route::apiResource('trades', TradeController::class)->except(['index', 'show']);
            Route::apiResource('materials', MaterialController::class)->except(['index', 'show']);
            Route::apiResource('labor-tasks', LaborTaskController::class)->except(['index', 'show']);
            Route::apiResource('work-items', WorkItemController::class)->except(['index', 'show']);
            Route::apiResource('work-items.rules', RuleController::class)->except(['index']);

            // Precios
            Route::get('/prices', [PriceController::class, 'index']);
            Route::post('/prices', [PriceController::class, 'store']);
            Route::post('/prices/bulk-adjust', [PriceController::class, 'bulkAdjust']);
            Route::delete('/prices/{price}', [PriceController::class, 'destroy']);
            Route::get('/price-imports/template', [PriceImportController::class, 'template']);
            Route::get('/price-imports', [PriceImportController::class, 'index']);
            Route::post('/price-imports', [PriceImportController::class, 'store']);
            Route::get('/price-imports/{price_import}', [PriceImportController::class, 'show']);
            Route::post('/price-imports/{price_import}/apply', [PriceImportController::class, 'apply']);
            Route::post('/price-imports/{price_import}/rollback', [PriceImportController::class, 'rollback']);
        });
    });
});
