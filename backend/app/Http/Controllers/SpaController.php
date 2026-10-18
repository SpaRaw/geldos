<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Serves the built SPA entry point for every client-side route.
 */
final readonly class SpaController
{
    public function __construct(
        private string $indexPath,
        private Filesystem $files,
    ) {}

    public function __invoke(): Response
    {
        if (! $this->files->isFile($this->indexPath)) {
            throw new ServiceUnavailableHttpException(message: 'Frontend is not built.');
        }

        return new Response(
            $this->files->get($this->indexPath),
            Response::HTTP_OK,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }
}
