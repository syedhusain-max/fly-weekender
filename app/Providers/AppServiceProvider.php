<?php

namespace App\Providers;

use App\Contracts\AffiliateLinkBuilderInterface;
use App\Contracts\FlightProviderInterface;
use App\Contracts\IntentParserInterface;
use App\Services\Affiliate\TravelpayoutsLinkBuilder;
use App\Services\AI\GeminiIntentParser;
use App\Services\AI\RuleBasedFallbackParser;
use App\Services\Flights\FixtureFlightProvider;
use App\Services\Flights\ResilientFlightProvider;
use App\Services\Flights\TravelpayoutsFlightProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(IntentParserInterface::class, function ($app) {
            $mode = (string) config('travel.ai_parser', 'auto');
            $hasKey = trim((string) config('travel.gemini.api_key', '')) !== '';

            if ($mode === 'gemini' || ($mode === 'auto' && $hasKey)) {
                return $app->make(GeminiIntentParser::class);
            }

            return $app->make(RuleBasedFallbackParser::class);
        });

        $this->app->bind(FlightProviderInterface::class, function ($app) {
            $mode = (string) config('travel.flight_provider', 'auto');
            $hasToken = trim((string) config('travel.travelpayouts.api_token', ''), " \t\n\r\0\x0B\"'") !== '';

            if ($mode === 'travelpayouts') {
                return $app->make(TravelpayoutsFlightProvider::class);
            }

            if ($mode === 'auto' && $hasToken) {
                return $app->make(ResilientFlightProvider::class);
            }

            return $app->make(FixtureFlightProvider::class);
        });

        $this->app->bind(AffiliateLinkBuilderInterface::class, TravelpayoutsLinkBuilder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('travel-search', function (Request $request): Limit {
            $perMinute = max(1, (int) config('travel.rate_limit_per_minute', 30));

            return Limit::perMinute($perMinute)->by((string) $request->ip());
        });

        RateLimiter::for('outbound-click', function (Request $request): Limit {
            return Limit::perMinute(60)->by((string) $request->ip());
        });
    }
}
