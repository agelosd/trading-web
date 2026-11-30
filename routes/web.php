<?php

use App\Http\Controllers\BacktestController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\InstanceController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PositionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', OverviewController::class)->name('dashboard');
    Route::get('instances', [InstanceController::class, 'index'])->name('instances');
    Route::get('instances/{id}', [InstanceController::class, 'show'])->name('instance');
    Route::get('positions', PositionController::class)->name('positions');
    Route::get('orders', OrderController::class)->name('orders');
    Route::get('backtests', [BacktestController::class, 'index'])->name('backtests');
    Route::get('backtests/{run}', [BacktestController::class, 'show'])->name('backtest');
    Route::get('backtests/{run}/{instance}', [BacktestController::class, 'instance'])->name('backtest.instance');
    Route::get('history', [HistoryController::class, 'prices'])->name('history');
    Route::get('history/instances', [HistoryController::class, 'instances'])->name('history.instances');
    Route::get('history/fills', [HistoryController::class, 'fills'])->name('history.fills');
});

require __DIR__.'/settings.php';
