<?php

use App\Http\Controllers\OverviewController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', OverviewController::class)->name('dashboard');
    Route::inertia('instances', 'Upcoming', ['title' => 'Instances', 'step' => 'W3', 'description' => 'The strategy instances: state, settings and profit.'])->name('instances');
    Route::inertia('positions', 'Upcoming', ['title' => 'Positions', 'step' => 'W3', 'description' => 'What the engine holds, next to what Alpaca reports.'])->name('positions');
    Route::inertia('orders', 'Upcoming', ['title' => 'Orders', 'step' => 'W3', 'description' => 'Open and recent orders.'])->name('orders');
    Route::inertia('backtests', 'Upcoming', ['title' => 'Backtests', 'step' => 'W4', 'description' => 'Backtest runs with their summary, trades and profit curves.'])->name('backtests');
    Route::inertia('history', 'Upcoming', ['title' => 'History', 'step' => 'W5', 'description' => 'Past fills, profit curves of live instances and the price chart.'])->name('history');
});

require __DIR__.'/settings.php';
