<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\FindOrCreateCategoryAction;
use App\Domain\Ledger\Exceptions\InvalidCategoryName;
use App\Http\Requests\Api\V1\Ledger\FindOrCreateCategoryRequest;
use App\Http\Resources\Api\V1\Ledger\CategoryResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class FindOrCreateCategoryController
{
    public function __construct(private FindOrCreateCategoryAction $findOrCreateCategory) {}

    /**
     * @throws InvalidCategoryName
     */
    public function __invoke(FindOrCreateCategoryRequest $request): JsonResponse
    {
        $category = $this->findOrCreateCategory->handle($request->string('name')->toString());

        return new CategoryResource($category)->response()->setStatusCode(
            $category->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}
