<?php

/*
|--------------------------------------------------------------------------
| The trading engine
|--------------------------------------------------------------------------
|
| The dashboard never links against the engine. It reads the engine's HTTP
| API (from the server, never from the browser), the backtest result files,
| and later the engine's database through a read-only login ("trade"
| connection in config/database.php).
|
*/

return [

    'engine' => [
        'url' => env('TRADING_ENGINE_URL', 'http://127.0.0.1:8080'),
        'timeout' => (float) env('TRADING_ENGINE_TIMEOUT', 3),
        // Starting an instance takes longer: the engine first loads the past prices its strategy looks back at.
        // That is seconds; it gives up by itself after about half a minute when Alpaca does not answer.
        'start_timeout' => (float) env('TRADING_ENGINE_START_TIMEOUT', 45),
    ],

    'backtest_results_path' => env('TRADING_BACKTEST_RESULTS', base_path('../trade/results')),

];
