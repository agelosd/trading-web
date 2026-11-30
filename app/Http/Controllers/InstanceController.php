<?php

namespace App\Http\Controllers;

use App\Engine\EngineNotFound;
use App\Engine\EngineReader;
use App\Engine\EngineReading;
use Inertia\Inertia;
use Inertia\Response;

class InstanceController extends Controller
{
    /**
     * Every strategy instance with its state and profit.
     */
    public function index(EngineReader $reader): Response
    {
        return Inertia::render('instances/Index', [
            'engine' => fn () => EngineReading::attempt(fn () => $reader->instances()),
        ]);
    }

    /**
     * One instance: its numbers, positions and latest orders.
     */
    public function show(EngineReader $reader, string $id): Response
    {
        return Inertia::render('instances/Show', [
            'id' => $id,
            'engine' => fn () => EngineReading::attempt(function () use ($reader, $id) {
                try {
                    $instance = $reader->instanceById($id);
                } catch (EngineNotFound) {
                    abort(404);
                }

                return ['instance' => $instance, 'orders' => $reader->orders(false, $id, 50)];
            }),
        ]);
    }
}
