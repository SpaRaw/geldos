<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\LogoutAction;
use Illuminate\Http\Response;

final readonly class LogoutController
{
    public function __construct(private LogoutAction $logout) {}

    public function __invoke(): Response
    {
        $this->logout->handle();

        return response()->noContent();
    }
}
