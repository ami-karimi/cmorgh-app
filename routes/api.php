<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Webhook\MessagesController;


Route::post('/message', [MessagesController::class, 'get'])->middleware('throttle:30,1')->name('message');


Route::prefix('v2')->name('pc.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::post('login', [\App\Http\Controllers\Pc\AuthController::class, 'login'])->name('login');
    });

    Route::middleware(['auth:api'])->group(function () {
        Route::get('accounts', [\App\Http\Controllers\Pc\AccountsController::class, 'accounts'])->name('accounts');
        Route::get('user', [\App\Http\Controllers\Pc\AuthController::class, 'user'])->name('user');
        Route::get('servers', [\App\Http\Controllers\Pc\ServersListController::class, 'index'])->name('servers');
        Route::post('logout', [\App\Http\Controllers\Pc\AuthController::class, 'logout'])->name('logout');
    });

});


Route::prefix('mobile')->middleware('throttle:30,1')->group(function () {
    Route::post('/sign-in', [\App\Http\Controllers\Mobile\AuthController::class, 'sign_in'])->name('sign_in');
    Route::post('/config', [\App\Http\Controllers\Mobile\AuthController::class, 'is_valid_token'])->name('is_valid_token');
    Route::post('/servers', [\App\Http\Controllers\Mobile\AuthController::class, 'get_servers'])->name('get_servers');
    Route::post('/notifications', [\App\Http\Controllers\Mobile\AuthController::class, 'get_notifications'])->name('get_notifications');
    Route::get('/get-ip', [\App\Http\Controllers\Mobile\AuthController::class, 'get_ip'])->name('get_ip');
    Route::post('/wireguard-config', \App\Http\Controllers\Mobile\WireGuardConfigController::class)
        ->middleware('throttle:10,1')
        ->name('wireguard_config');

    Route::post('/v2ray-subscription', \App\Http\Controllers\Mobile\V2raySubscriptionController::class)
        ->middleware('throttle:10,1')
        ->name('v2ray_subscription');

});
