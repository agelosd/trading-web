<?php

namespace App\Providers;

use App\Engine\EngineClient;
use App\History\TradeHistory;
use App\Money\MoneyReader;
use App\Protection\ProtectionReader;
use App\Strategy\StrategyReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EngineClient::class, fn () => new EngineClient(
            url: (string) config('trading.engine.url'),
            timeout: (float) config('trading.engine.timeout'),
        ));

        $this->app->bind(TradeHistory::class, fn () => new TradeHistory(DB::connection('trade')));
        $this->app->bind(StrategyReader::class, fn () => new StrategyReader(DB::connection('trade')));
        $this->app->bind(ProtectionReader::class, fn () => new ProtectionReader(DB::connection('trade')));
        $this->app->bind(MoneyReader::class, fn () => new MoneyReader(DB::connection('trade')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Behind Tailscale's HTTPS (tailscale serve) the requests arrive here as plain http from the PC itself;
        // links and redirects must still use https, the scheme of APP_URL.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
