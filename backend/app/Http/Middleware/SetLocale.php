<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the locale of an API request: the signed-in user's setting, else Accept-Language, else the default.
 */
final readonly class SetLocale
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolve($request)->value);

        return $next($request);
    }

    private function resolve(Request $request): Locale
    {
        $user = $request->user('sanctum');

        if ($user instanceof User) {
            return $user->locale;
        }

        $preferred = $request->getPreferredLanguage(array_column(Locale::cases(), 'value'));

        return Locale::tryFrom((string) $preferred) ?? Locale::DEFAULT;
    }
}
