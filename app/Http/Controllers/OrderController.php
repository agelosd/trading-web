<?php

namespace App\Http\Controllers;

use App\Engine\EngineReader;
use App\Engine\EngineReading;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public const LIMIT = 200;

    /**
     * Open orders, or the most recent ones of every instance.
     */
    public function __invoke(Request $request, EngineReader $reader): Response
    {
        $openOnly = $request->boolean('open');

        return Inertia::render('Orders', [
            'open' => $openOnly,
            'limit' => self::LIMIT,
            'engine' => fn () => EngineReading::attempt(fn () => $reader->orders($openOnly, null, self::LIMIT)),
        ]);
    }
}
