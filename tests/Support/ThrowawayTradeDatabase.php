<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Points the "trade" connection at a throwaway PostgreSQL database with the engine's tables (only the columns the
 * dashboard reads), and drops it afterwards. Never the real "trade" database.
 *
 * The server comes from TEST_PGSQL_HOST/PORT/USERNAME/PASSWORD (default: the local socket as the current user, who
 * may create databases); without a server the test is skipped.
 */
trait ThrowawayTradeDatabase
{
    private ?string $throwawayDatabase = null;

    protected function createThrowawayTradeDatabase(): void
    {
        $server = [
            'driver' => 'pgsql',
            'host' => getenv('TEST_PGSQL_HOST') ?: '/var/run/postgresql',
            'port' => getenv('TEST_PGSQL_PORT') ?: '5432',
            'username' => getenv('TEST_PGSQL_USERNAME') ?: get_current_user(),
            'password' => getenv('TEST_PGSQL_PASSWORD') ?: '',
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ];
        config()->set('database.connections.throwaway_admin', $server + ['database' => 'postgres']);

        $name = 'trade_web_test_'.Str::lower(Str::random(10));
        try {
            DB::connection('throwaway_admin')->statement("CREATE DATABASE {$name}");
        } catch (Throwable $exception) {
            // A server that was named (as in GitHub's test run) must work; only a machine without one skips.
            if (getenv('TEST_PGSQL_HOST')) {
                throw $exception;
            }
            $this->markTestSkipped('No PostgreSQL server for the history tests: '.strtok($exception->getMessage(), "\n"));
        }
        $this->throwawayDatabase = $name;

        config()->set('database.connections.trade', $server + ['database' => $name]);
        DB::purge('trade');
        DB::connection('trade')->unprepared(<<<'SQL'
            CREATE SCHEMA trading;
            CREATE TABLE trading.equity (
                time timestamptz NOT NULL, instance_id text NOT NULL,
                realized_pnl double precision NOT NULL, unrealized_pnl double precision NOT NULL,
                simulated boolean NOT NULL DEFAULT false
            );
            CREATE TABLE trading.instance_runs (
                instance_id text NOT NULL, run_token text NOT NULL, type text NOT NULL, mode text NOT NULL,
                symbols text[] NOT NULL, started_at timestamptz NOT NULL, ended_at timestamptz, failed boolean, error text,
                PRIMARY KEY (instance_id, run_token)
            );
            CREATE TABLE trading.fills (
                id bigserial PRIMARY KEY, instance_id text NOT NULL, client_order_id text NOT NULL, symbol text NOT NULL,
                side text NOT NULL, quantity double precision NOT NULL, price double precision NOT NULL,
                fill_time timestamptz NOT NULL, fee double precision NOT NULL DEFAULT 0, simulated boolean NOT NULL DEFAULT false
            );
            SQL);
    }

    /**
     * Adds the tables of the weekly program, which come from another repo than the engine's.
     */
    protected function createStrategyTables(): void
    {
        DB::connection('trade')->unprepared((string) file_get_contents(__DIR__.'/strategy-tables.sql'));
    }

    /**
     * Adds the engine's tables of the weekly strategy and its protection.
     */
    protected function createProtectionTables(): void
    {
        DB::connection('trade')->unprepared((string) file_get_contents(__DIR__.'/protection-tables.sql'));
    }

    protected function dropThrowawayTradeDatabase(): void
    {
        if ($this->throwawayDatabase === null) {
            return;
        }

        DB::purge('trade');
        // The server itself sometimes looks into a new database for a moment, to clean it up. Nobody may end that, so it is tried again.
        retry(100, fn () => DB::connection('throwaway_admin')->statement("DROP DATABASE IF EXISTS {$this->throwawayDatabase} WITH (FORCE)"), 100);
        DB::purge('throwaway_admin');
        $this->throwawayDatabase = null;
    }
}
