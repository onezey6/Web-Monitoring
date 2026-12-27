<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\DroneController;
use App\Http\Controllers\DroneGpsController;
use App\Http\Controllers\DroneReportController;
use App\Http\Controllers\DroneShareController;
use App\Http\Controllers\DroneStreamProxyController;
use App\Http\Controllers\MediaMtxAuthController;
use App\Http\Controllers\StreamProxyController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\UserManagementController;
use App\Http\Middleware\EnsureAdminRole;
use Illuminate\Support\Facades\Route;

// Public routes: Login & Expiring Drone Share Viewer (no public registration route)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::get('/drone/share/{token}', [DroneShareController::class, 'show'])->name('drone.share.show');
Route::get('/drone/share/{token}/stream', [DroneShareController::class, 'stream'])->name('drone.share.stream');
Route::get('/drone/gps/{streamKey}', [DroneGpsController::class, 'companion'])->name('drone.gps.companion');
Route::post('/drone/gps/{streamKey}', [DroneGpsController::class, 'push'])->name('drone.gps.push');
Route::post('/api/mediamtx/auth', MediaMtxAuthController::class)->name('api.mediamtx.auth');

// Protected Command Center routes (Admin & Viewer)
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/preferences', [AuthController::class, 'updatePreferences'])->name('preferences.update');

    Route::get('/', [CameraController::class, 'dashboard'])->name('dashboard');
    Route::get('/cctv', [CameraController::class, 'dashboard'])->name('cctv');
    Route::get('/drone', [DroneController::class, 'portal'])->name('drone.index');
    Route::get('/drone/simulator', [DroneController::class, 'simulator'])->name('drone.simulator');
    Route::get('/drone/reports/{report}/print', [DroneReportController::class, 'print'])->name('drone.reports.print');
    Route::get('/drone/reports/{report}/evidence/{index}', [DroneReportController::class, 'evidence'])->name('drone.reports.evidence');

    Route::prefix('api')->group(function (): void {
        // Read & operational monitoring endpoints (accessible to both Admin and Viewer)
        Route::get('/cameras', [CameraController::class, 'index'])->name('api.cameras.index');
        Route::get('/cameras/map-points', [CameraController::class, 'mapPoints'])->name('api.cameras.map');
        Route::post('/cameras/select-filtered', [CameraController::class, 'selectFiltered'])->name('api.cameras.select_filtered');
        Route::post('/cameras/health-check', [CameraController::class, 'checkHealthBatch'])->name('api.cameras.health');
        Route::get('/cameras/{camera}/incidents', [CameraController::class, 'incidents'])->name('api.cameras.incidents');
        Route::get('/incidents/recent', [CameraController::class, 'recentIncidents'])->name('api.incidents.recent');
        Route::get('/incidents/export', [CameraController::class, 'exportIncidents'])->name('api.incidents.export');
        Route::get('/sync/summary', [SyncController::class, 'summary'])->name('api.sync.summary');

        // Dedicated Live Drone Portal API (separate from CCTV cameras)
        Route::get('/drones', [DroneController::class, 'index'])->name('api.drones.index');
        Route::post('/drones/sync-live', [DroneController::class, 'syncLive'])->name('api.drones.sync_live');
        Route::post('/drones/{drone}/probe', [DroneController::class, 'probe'])->name('api.drones.probe');
        Route::get('/drone-logs', [DroneController::class, 'logs'])->name('api.drone_logs.index');
        Route::get('/drone-logs/export', [DroneController::class, 'exportLogs'])->name('api.drone_logs.export');
        Route::get('/drone-reports', [DroneReportController::class, 'index'])->name('api.drone_reports.index');

        // Admin-only mutation & user management endpoints
        Route::middleware(EnsureAdminRole::class)->group(function (): void {
            Route::post('/cameras', [CameraController::class, 'store'])->name('api.cameras.store');
            Route::put('/cameras/{camera}', [CameraController::class, 'update'])->name('api.cameras.update');
            Route::delete('/cameras/{camera}', [CameraController::class, 'destroy'])->name('api.cameras.destroy');
            Route::patch('/cameras/{camera}/status', [CameraController::class, 'toggleStatus'])->name('api.cameras.status');
            Route::patch('/cameras/{camera}/pin', [CameraController::class, 'togglePin'])->name('api.cameras.pin');
            Route::post('/cameras/repair-offline', [CameraController::class, 'repairOffline'])->name('api.cameras.repair_offline');
            Route::post('/cameras/{camera}/incidents', [CameraController::class, 'storeIncident'])->name('api.cameras.incidents.store');

            Route::post('/drones', [DroneController::class, 'store'])->name('api.drones.store');
            Route::put('/drones/{drone}', [DroneController::class, 'update'])->name('api.drones.update');
            Route::patch('/drones/{drone}/status', [DroneController::class, 'toggleStatus'])->name('api.drones.status');
            Route::post('/drones/{drone}/regenerate-key', [DroneController::class, 'regenerateKey'])->name('api.drones.regenerate_key');
            Route::delete('/drones/{drone}', [DroneController::class, 'destroy'])->name('api.drones.destroy');
            Route::post('/drones/{drone}/logs', [DroneController::class, 'storeLog'])->name('api.drones.logs.store');
            Route::post('/drones/{drone}/reports', [DroneReportController::class, 'store'])->name('api.drones.reports.store');
            Route::delete('/drone-reports/{report}', [DroneReportController::class, 'destroy'])->name('api.drone_reports.destroy');
            Route::post('/drones/{drone}/location', [DroneGpsController::class, 'updateAuthenticated'])->name('api.drones.location');
            Route::get('/drones/{drone}/share-links', [DroneController::class, 'shareLinks'])->name('api.drones.share_links.index');
            Route::post('/drones/{drone}/share-links', [DroneController::class, 'storeShareLink'])->name('api.drones.share_links.store');
            Route::delete('/drone-share-links/{shareLink}', [DroneController::class, 'revokeShareLink'])->name('api.drone_share_links.revoke');

            Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('api.audit_logs.index');
            Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('api.audit_logs.export');

            Route::post('/sync/sources', [SyncController::class, 'sync'])->name('api.sync.sources');
            Route::post('/sync/bulk-import', [SyncController::class, 'bulkImport'])->name('api.sync.bulk');

            Route::get('/users', [UserManagementController::class, 'index'])->name('api.users.index');
            Route::post('/users', [UserManagementController::class, 'store'])->name('api.users.store');
            Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('api.users.update');
            Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('api.users.destroy');
        });
    });

    Route::get('/proxy/stream/{camera}', StreamProxyController::class)->name('proxy.stream');
    Route::get('/proxy/drone-stream/{drone}', DroneStreamProxyController::class)->name('proxy.drone.stream');
});
