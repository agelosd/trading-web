<?php

namespace App\Engine;

use Closure;

/**
 * Wraps one read from the engine for a page: the data, or why the engine could not be read, and when.
 */
final class EngineReading
{
    /**
     * @param  Closure(): mixed  $read
     * @return array{reachable: bool, error: string|null, checked_at: string, data: mixed}
     */
    public static function attempt(Closure $read): array
    {
        $checkedAt = now()->toIso8601String();

        try {
            $data = $read();
        } catch (EngineUnavailable $exception) {
            return ['reachable' => false, 'error' => $exception->getMessage(), 'checked_at' => $checkedAt, 'data' => null];
        }

        return ['reachable' => true, 'error' => null, 'checked_at' => $checkedAt, 'data' => $data];
    }
}
