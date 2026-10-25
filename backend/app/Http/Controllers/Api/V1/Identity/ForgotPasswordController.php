<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\SendPasswordResetLinkAction;
use App\Http\Requests\Api\V1\Identity\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ForgotPasswordController
{
    public function __construct(private SendPasswordResetLinkAction $sendLink) {}

    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $this->sendLink->handle($request->email());

        // Same body for known, unknown and throttled emails.
        return response()->json(['message' => __('auth.reset_link_sent')], Response::HTTP_ACCEPTED);
    }
}
