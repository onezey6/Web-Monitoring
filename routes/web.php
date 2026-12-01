<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\StreamProxyController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

// Public routes: ONLY Login (no public registration route)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');

// Protected Admin Command Center routes
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/preferences', [AuthController::class, 'updatePreferences'])->name('preferences.update');

    Route::get('/', [CameraController::class, 'dashboard'])->name('dashboard');
    Route::get('/cctv', [CameraController::class, 'dashboard'])->name('cctv');

    Route::prefix('api')->group(function (): void {
        Route::get('/cameras', [CameraController::class, 'index'])->name('api.cameras.index');
        Route::get('/cameras/map-points', [CameraController::class, 'mapPoints'])->name('api.cameras.map');
        Route::post('/cameras/health-check', [CameraController::class, 'checkHealthBatch'])->name('api.cameras.health');
        Route::post('/cameras', [CameraController::class, 'store'])->name('api.cameras.store');
        Route::put('/cameras/{camera}', [CameraController::class, 'update'])->name('api.cameras.update');
        Route::delete('/cameras/{camera}', [CameraController::class, 'destroy'])->name('api.cameras.destroy');
        Route::patch('/cameras/{camera}/status', [CameraController::class, 'toggleStatus'])->name('api.cameras.status');
        Route::patch('/cameras/{camera}/pin', [CameraController::class, 'togglePin'])->name('api.cameras.pin');
        Route::get('/cameras/{camera}/incidents', [CameraController::class, 'incidents'])->name('api.cameras.incidents');
        Route::post('/cameras/{camera}/incidents', [CameraController::class, 'storeIncident'])->name('api.cameras.incidents.store');
        Route::get('/incidents/export', [CameraController::class, 'exportIncidents'])->name('api.incidents.export');

        Route::post('/sync/sources', [SyncController::class, 'sync'])->name('api.sync.sources');
        Route::post('/sync/bulk-import', [SyncController::class, 'bulkImport'])->name('api.sync.bulk');
        Route::get('/sync/summary', [SyncController::class, 'summary'])->name('api.sync.summary');
    });

    Route::get('/proxy/stream/{camera}', StreamProxyController::class)->name('proxy.stream');
});
