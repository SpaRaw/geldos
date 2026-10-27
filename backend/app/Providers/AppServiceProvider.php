<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Friendship\FriendQrSigner;
use App\Domain\Friendship\FriendTokenHasher;
use App\Http\Controllers\SpaController;
use App\Http\RateLimiting\LoginRateLimit;
use App\Notifications\PasswordResetLink;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use LogicException;
use Override;
use RuntimeException;

final class AppServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->when(SpaController::class)
            ->needs('$indexPath')
            ->giveConfig('geldos.spa_index');

        $this->app->singleton(
            FriendTokenHasher::class,
            static fn(Application $app): FriendTokenHasher => FriendTokenHasher::fromAppKey(
                $app->make(Config::class)->string('app.key'),
            ),
        );

        $this->app->singleton(
            FriendQrSigner::class,
            static fn(Application $app): FriendQrSigner => FriendQrSigner::fromAppKey(
                $app->make(Config::class)->string('app.key'),
            ),
        );

        // The SPA authenticates with the session-based "web" guard.
        $this->app->bind(StatefulGuard::class, static function (Application $app): StatefulGuard {
            $guard = $app->make(AuthFactory::class)->guard('web');

            return $guard instanceof StatefulGuard
                ? $guard
                : throw new LogicException('The "web" guard must be a session guard.');
        });

        // The login checks credentials itself, so it can hold the session back for a second factor.
        $this->app->bind(UserProvider::class, static function (Application $app): UserProvider {
            $guard = $app->make(AuthFactory::class)->guard('web');

            return $guard instanceof SessionGuard
                ? $guard->getProvider()
                : throw new LogicException('The "web" guard must be a session guard.');
        });
    }

    public function boot(): void
    {
        $this->guardProductionSession();

        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(static fn(): Password => Password::min(10));

        // Keyed by IP only. The default throttle key switches to the user id once a session exists,
        // which would give every freshly registered account its own bucket.
        RateLimiter::for('register', static fn(Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        // The reset link opens the SPA route, not a backend route.
        ResetPassword::createUrlUsing(PasswordResetLink::url(...));
        ResetPassword::toMailUsing(PasswordResetLink::mail(...));

        $app = $this->app;
        RateLimiter::for(
            LoginRateLimit::NAME,
            static fn(Request $request): array => $app->make(LoginRateLimit::class)->limit($request),
        );
        RateLimiter::for('categories', self::categoryLimits(...));
    }

    /**
     * Production must not start with an insecure session cookie. docs/deploy.md lists the values.
     */
    private function guardProductionSession(): void
    {
        if (! $this->app->isProduction()) {
            return;
        }

        $config = $this->app->make(Config::class);

        foreach (['session.secure', 'session.encrypt'] as $key) {
            if ($config->get($key) !== true) {
                throw new RuntimeException(
                    "Insecure production config: {$key} must be true. Set SESSION_SECURE_COOKIE=true and SESSION_ENCRYPT=true (see docs/deploy.md).",
                );
            }
        }
    }

    /**
     * Categories are shared by all users and cannot be deleted, so creating them is capped per user and per IP.
     * The user cap alone would let one client register accounts and give each its own bucket.
     *
     * @return list<Limit>
     */
    private static function categoryLimits(Request $request): array
    {
        return [
            Limit::perMinute(30)->by($request->user()?->getAuthIdentifier()),
            Limit::perMinute(60)->by($request->ip()),
        ];
    }
}
