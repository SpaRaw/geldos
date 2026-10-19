<?php

declare(strict_types=1);

use App\Domain\Accounts\Exceptions\MainAccountCannotBeArchived;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: \dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(static function (Middleware $middleware): void {
        $middleware->statefulApi();
    })
    ->withExceptions(static function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            static fn(Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            static fn(MainAccountCannotBeArchived $exception): JsonResponse => new JsonResponse(
                ['message' => __('accounts.main_account_cannot_be_archived')],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            ),
        );
    })->create();
