<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Category;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Category::class)]
final class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_derives_the_normalized_name_from_the_final_name(): void
    {
        $category = Category::factory()->createOne(['name' => '  Lebens   Mittel ']);

        self::assertSame('lebens mittel', $category->refresh()->name_normalized);
    }

    public function test_factory_creates_distinct_categories(): void
    {
        Category::factory()->createMany(5);

        self::assertSame(5, Category::query()->count());
    }

    public function test_only_names_are_mass_assignable(): void
    {
        $this->expectException(MassAssignmentException::class);

        Category::query()->create(['id' => 99, 'name' => 'Lebensmittel', 'name_normalized' => 'lebensmittel']);
    }
}
