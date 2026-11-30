<?php

namespace App\Engine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the trading engine's HTTP API (see config/trading.php).
 *
 * Only the server talks to the engine; the browser never does, because the engine's API has no login.
 */
class EngineClient
{
    public function __construct(
        private readonly string $url,
        private readonly float $timeout,
    ) {}

    /**
     * GET a path of the engine's API and return the JSON answer.
     *
     * @return array<string, mixed>
     *
     * @throws EngineUnavailable
     */
    public function get(string $path): array
    {
        try {
            $response = Http::baseUrl($this->url)->timeout($this->timeout)->acceptJson()->get($path);
        } catch (ConnectionException $exception) {
            throw new EngineUnavailable("The engine does not answer at {$this->url}.", previous: $exception);
        }

        if ($response->failed()) {
            $error = $response->json('error') ?? $response->reason();
            throw new EngineUnavailable("The engine answered {$path} with {$response->status()}: {$error}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new EngineUnavailable("The engine answered {$path} with something that is not JSON.");
        }

        return $json;
    }
}
