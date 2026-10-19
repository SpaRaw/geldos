<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\SpaController;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Override;

final class AppServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->when(SpaController::class)
            ->needs('$indexPath')
            ->giveConfig('geldos.spa_index');
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(static fn(): Password => Password::min(10));

        // Keyed by IP only. The default throttle key switches to the user id once a session exists,
        // which would give every freshly registered account its own bucket.
        RateLimiter::for('register', static fn(Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
    }
}
