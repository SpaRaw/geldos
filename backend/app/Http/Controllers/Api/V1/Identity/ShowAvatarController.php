<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ReadAvatarAction;
use App\Domain\Identity\Exceptions\AvatarNotFound;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ShowAvatarController
{
    public function __construct(private ReadAvatarAction $readAvatar) {}

    /**
     * Any signed-in user may fetch any avatar: friends and shared-account members need each other's pictures.
     * Guests are stopped by the auth middleware, so the image is never public.
     */
    public function __invoke(Request $request, User $user): Response
    {
        try {
            $avatar = $this->readAvatar->handle($user);
        } catch (AvatarNotFound) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $response = new Response($avatar->contents, Response::HTTP_OK, [
            // Fixed on purpose: the server only ever stores WebP it encoded itself.
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            // The URL stays the same when the image is replaced, so browsers must revalidate (cheap 304).
            'Cache-Control' => 'private, no-cache',
        ]);
        $response->setEtag($avatar->version);
        $response->isNotModified($request);

        return $response;
    }
}
