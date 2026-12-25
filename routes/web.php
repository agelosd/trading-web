<?php

use App\Http\Controllers\ControlController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\InstanceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ProtectionController;
use App\Http\Controllers\StrategyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', OverviewController::class)->name('dashboard');
    Route::get('strategy', StrategyController::class)->name('strategy');
    Route::get('protection', ProtectionController::class)->name('protection');
    Route::get('instances', [InstanceController::class, 'index'])->name('instances');
    Route::get('instances/{id}', [InstanceController::class, 'show'])->name('instance');
    Route::get('positions', PositionController::class)->name('positions');
    Route::get('orders', OrderController::class)->name('orders');
    Route::get('history', [HistoryController::class, 'instances'])->name('history');
    Route::get('history/fills', [HistoryController::class, 'fills'])->name('history.fills');

    // Commands to the engine; each is confirmed in the browser first.
    Route::middleware('throttle:30,1')->prefix('controls')->name('control.')->group(function () {
        Route::post('feed/start', [ControlController::class, 'startFeed'])->name('feed.start');
        Route::post('feed/stop', [ControlController::class, 'stopFeed'])->name('feed.stop');
        Route::post('kill-switch/engage', [ControlController::class, 'engageKillSwitch'])->name('kill-switch.engage');
        Route::post('kill-switch/release', [ControlController::class, 'releaseKillSwitch'])->name('kill-switch.release');
        Route::post('limits', [ControlController::class, 'changeLimit'])->name('limit.change');
        Route::post('versions/{version}/go-on', [ControlController::class, 'goOn'])->name('version.go-on');
        Route::post('instances/{id}/start', [ControlController::class, 'startInstance'])->name('instance.start');
        Route::post('instances/{id}/stop', [ControlController::class, 'stopInstance'])->name('instance.stop');
        Route::post('orders/{clientOrderId}/cancel', [ControlController::class, 'cancelOrder'])->name('order.cancel');
        Route::post('positions/adopt', [ControlController::class, 'adoptPositions'])->name('positions.adopt');
    });
});

require __DIR__.'/settings.php';
