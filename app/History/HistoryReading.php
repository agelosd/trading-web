<?php

namespace App\History;

use Closure;
use Illuminate\Database\QueryException;
use PDOException;

/**
 * Wraps one read from the engine's database for a page: the data, or why the database could not be read.
 */
final class HistoryReading
{
    /**
     * @param  Closure(): mixed  $read
     * @return array{readable: bool, error: string|null, data: mixed}
     */
    public static function attempt(Closure $read): array
    {
        try {
            return ['readable' => true, 'error' => null, 'data' => $read()];
        } catch (QueryException|PDOException $exception) {
            report($exception);

            return ['readable' => false, 'error' => self::reason($exception), 'data' => null];
        }
    }

    /**
     * The first line of the database's message, without the SQL (the page needs the reason, not the query).
     */
    private static function reason(QueryException|PDOException $exception): string
    {
        $message = $exception instanceof QueryException ? $exception->getPrevious()?->getMessage() ?? '' : $exception->getMessage();
        $firstLine = strtok($message, "\n");

        return $firstLine === false ? 'unknown error' : $firstLine;
    }
}
