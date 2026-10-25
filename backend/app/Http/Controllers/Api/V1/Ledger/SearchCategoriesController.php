<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\SearchCategoriesAction;
use App\Domain\Ledger\Exceptions\InvalidCategoryName;
use App\Http\Requests\Api\V1\Ledger\SearchCategoriesRequest;
use App\Http\Resources\Api\V1\Ledger\CategoryResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class SearchCategoriesController
{
    public function __construct(private SearchCategoriesAction $searchCategories) {}

    /**
     * @throws InvalidCategoryName
     */
    public function __invoke(SearchCategoriesRequest $request): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            $this->searchCategories->handle($request->string('q')->toString()),
        );
    }
}
