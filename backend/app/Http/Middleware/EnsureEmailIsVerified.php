<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces the framework `verified` middleware, which redirects to a web route this API-only app does not have.
 */
final readonly class EnsureEmailIsVerified
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail()) {
            return new JsonResponse(['message' => __('errors.email_unverified')], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
