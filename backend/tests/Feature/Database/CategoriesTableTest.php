<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\Category;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class CategoriesTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_has_the_agreed_columns(): void
    {
        $columns = array_column(Schema::getColumns('categories'), 'name');

        foreach (['id', 'name', 'name_normalized', 'created_at', 'updated_at'] as $column) {
            self::assertContains($column, $columns);
        }
    }

    public function test_the_normalized_name_is_unique(): void
    {
        $indexes = array_filter(
            Schema::getIndexes('categories'),
            static fn(array $index): bool => $index['unique'] && $index['columns'] === ['name_normalized'],
        );

        self::assertCount(1, $indexes);
    }

    public function test_a_second_category_with_the_same_normalized_name_is_rejected(): void
    {
        Category::factory()->createOne(['name' => 'Lebensmittel']);

        $this->expectException(UniqueConstraintViolationException::class);

        Category::factory()->createOne(['name' => 'LEBENSMITTEL']);
    }

    public function test_categories_with_different_names_coexist(): void
    {
        Category::factory()->createOne(['name' => 'Apfel']);
        Category::factory()->createOne(['name' => 'Äpfel']);

        self::assertSame(2, Category::query()->count());
    }

    public function test_migration_is_reversible(): void
    {
        // Later migrations hold foreign keys to this table, and MySQL refuses to drop a referenced table.
        // Roll the whole schema back in reverse order instead, which runs this migration's down() too,
        // and migrate it again (one batch, so later --path rollbacks still find their migration).
        self::assertSame(0, Artisan::call('migrate:reset'));
        self::assertFalse(Schema::hasTable('categories'));

        self::assertSame(0, Artisan::call('migrate'));
        self::assertTrue(Schema::hasTable('categories'));
    }
}
