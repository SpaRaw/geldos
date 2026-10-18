<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Controllers\SpaController;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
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
    }
}
