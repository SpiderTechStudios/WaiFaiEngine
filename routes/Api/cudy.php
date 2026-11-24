<?php

use App\Http\Controllers\Api\Cudy\CudyPortalController;
use Illuminate\Support\Facades\Route;

/*
| Cudy AP1300 Outdoor / Manual external portal endpoints (no user auth).
|
| Point the device UAM Server / External Portal Server URL at:
|   {APP_URL}/api/cudy/portal/{portal_key}
|
| Exact query parameters appended by firmware 2.4.4 are pending hardware
| verification — see docs/integrations/cudy-ap1300-outdoor.md.
*/
Route::prefix('cudy')
    ->middleware('throttle:120,1')
    ->group(function () {
        Route::match(['get', 'post'], '/portal/{key}', [CudyPortalController::class, 'portal'])
            ->where('key', '[A-Za-z0-9]{16,128}');

        Route::get('/login', [CudyPortalController::class, 'login']);

        Route::get('/session/{token}', [CudyPortalController::class, 'sessionStatus'])
            ->where('token', '[A-Fa-f0-9]{32}');

        Route::post('/session/{token}/complete', [CudyPortalController::class, 'complete'])
            ->middleware('throttle:60,1')
            ->where('token', '[A-Fa-f0-9]{32}');

        Route::match(['get', 'post'], '/ping', [CudyPortalController::class, 'ping']);

        Route::get('/diagnostics', [CudyPortalController::class, 'diagnostics'])
            ->middleware('throttle:30,1');
    });
