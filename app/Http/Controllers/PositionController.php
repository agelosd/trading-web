<?php

namespace App\Http\Controllers;

use App\Engine\EngineReader;
use App\Engine\EngineReading;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    /**
     * What the engine holds per symbol, next to what the Alpaca account holds.
     */
    public function __invoke(EngineReader $reader): Response
    {
        return Inertia::render('Positions', [
            'engine' => fn () => EngineReading::attempt(fn () => $reader->positions()),
        ]);
    }
}
