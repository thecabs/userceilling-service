<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CeilingController;
use App\Http\Controllers\InternalCeilingController;
use Illuminate\Support\Facades\DB;

/**
 * Health (public)
 */
Route::get('/health', function () {
    return response()->json([
        'service'   => 'User Ceiling Service',
        'status'    => 'OK',
        'timestamp' => now()->toIso8601String(),
        'version'   => '1.0.0',
    ]);
})->name('health.check');

/**
 * Health DB (public) — à restreindre en prod
 */
Route::get('/health/database', function () {
    try {
        DB::connection()->getPdo();
        return response()->json([
            'database'   => 'OK',
            'connection' => config('database.default'),
            'timestamp'  => now()->toIso8601String(),
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'database'  => 'ERROR',
            'message'   => $e->getMessage(),
            'timestamp' => now()->toIso8601String(),
        ], 500);
    }
})->name('health.database');

/**
 * Périmètre protégé : JWT + ABAC (ContextEnricher) + tag FINANCIAL + PDP
 */
Route::middleware(['keycloak', 'context.enricher', 'resource.tag:FINANCIAL', 'pdp'])->group(function () {
    // Self read
    Route::get('/ceilings', [CeilingController::class, 'showSelf'])
        ->middleware('check.role:client_bancaire,client_non_bancaire,admin')
        ->name('ceilings.show');

    // Admin writes
    Route::put('/ceilings/{external_id}', [CeilingController::class, 'update'])
        ->middleware(['check.role:admin', 'throttle:ceiling-write', 'idempotency'])
        ->whereUuid('external_id')
        ->name('ceilings.update');

    // History (admin/gfc)
    Route::get('/ceilings/{external_id}/history', [CeilingController::class, 'history'])
        ->middleware('check.role:admin,gfc')
        ->whereUuid('external_id')
        ->name('ceilings.history');

    // Check limit (admin) — utilisé par Wallet
    Route::post('/ceilings/check-limit', [CeilingController::class, 'checkLimit'])
        ->middleware(['check.role:admin', 'throttle:api'])
        ->name('ceilings.check-limit');
});

/**
 * Endpoint interne pour les autres microservices (BankAccount / Wallet)
 * Rôle requis: admin OU svc_ceiling
 * Important : idempotency pour éviter les doublons lors de retries réseau
 */
Route::middleware(['keycloak', 'check.role:admin,svc_ceiling', 'idempotency'])
    ->post('/internal/ceilings/ensure', [InternalCeilingController::class, 'ensure'])
    ->name('ceilings.ensure');

    Route::middleware(['keycloak','check.role:admin,svc_ceiling','idempotency'])
    ->post('/internal/ceilings/ensure-default', [InternalCeilingController::class, 'ensure']);

