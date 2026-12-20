<?php

namespace App\Engine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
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
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     *
     * @throws EngineUnavailable
     * @throws EngineNotFound
     */
    public function get(string $path, array $query = []): array
    {
        try {
            $response = Http::baseUrl($this->url)->timeout($this->timeout)->acceptJson()->get($path, $query);
        } catch (ConnectionException $exception) {
            throw new EngineUnavailable("The engine does not answer at {$this->url}.", previous: $exception);
        }

        return $this->answer($path, $response);
    }

    /**
     * POST a command to the engine's API and return the JSON answer.
     *
     * @param  array<string, mixed>  $body
     * @param  float|null  $timeout  seconds, for a command that takes longer than the others
     * @return array<string, mixed>
     *
     * @throws EngineUnavailable
     * @throws EngineNotFound
     */
    public function post(string $path, array $body = [], ?float $timeout = null): array
    {
        try {
            $response = Http::baseUrl($this->url)->timeout($timeout ?? $this->timeout)->acceptJson()->asJson()->post($path, (object) $body);
        } catch (ConnectionException $exception) {
            throw new EngineUnavailable("The engine does not answer at {$this->url}.", previous: $exception);
        }

        return $this->answer($path, $response);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EngineUnavailable
     * @throws EngineNotFound
     */
    private function answer(string $path, Response $response): array
    {
        $error = $response->json('error') ?? $response->reason();

        if ($response->notFound()) {
            throw new EngineNotFound("The engine does not know {$path}: {$error}");
        }

        if ($response->failed()) {
            throw new EngineUnavailable("The engine answered {$path} with {$response->status()}: {$error}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new EngineUnavailable("The engine answered {$path} with something that is not JSON.");
        }

        return $json;
    }
}
