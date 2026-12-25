<?php

namespace App\Http\Controllers;

use App\Engine\EngineReader;
use App\Engine\EngineReading;
use App\History\HistoryReading;
use App\Protection\ProtectionReader;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class ProtectionController extends Controller
{
    /**
     * The limits of the weekly strategy, the stop of a version that has lost too much, and the kill switch. The numbers come
     * from the database, so they are there when the engine is off. Only the engine knows what may be changed, and changes it.
     */
    public function __invoke(ProtectionReader $protection, EngineReader $engine): Response
    {
        return Inertia::render('Protection', [
            'protection' => fn () => HistoryReading::attempt(fn () => $protection->page(CarbonImmutable::now())),
            'engine' => fn () => EngineReading::attempt(fn () => $engine->protection()),
        ]);
    }
}
