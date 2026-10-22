<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\FindOrCreateCategoryAction;
use App\Http\Controllers\Api\V1\Ledger\FindOrCreateCategoryController;
use App\Http\Requests\Api\V1\Ledger\FindOrCreateCategoryRequest;
use App\Http\Resources\Api\V1\Ledger\CategoryResource;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(FindOrCreateCategoryController::class)]
#[CoversClass(FindOrCreateCategoryAction::class)]
#[CoversClass(FindOrCreateCategoryRequest::class)]
#[CoversClass(CategoryResource::class)]
final class FindOrCreateCategoryTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/categories';

    public function test_guests_are_rejected(): void
    {
        $this->postJson(self::URL, ['name' => 'Lebensmittel'])->assertUnauthorized();

        self::assertSame(0, Category::query()->count());
    }

    public function test_a_new_category_is_created_and_exposes_the_agreed_fields_only(): void
    {
        $response = $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Lebensmittel'])
            ->assertCreated();

        $category = Category::query()->sole();
        $response->assertExactJson(['data' => ['id' => $category->id, 'name' => 'Lebensmittel']]);
        self::assertSame('lebensmittel', $category->name_normalized);
    }

    public function test_the_display_name_is_stored_trimmed(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => '  Lebens   Mittel '])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Lebens   Mittel');

        self::assertSame('lebens mittel', Category::query()->sole()->name_normalized);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function spellingsOfTheSameCategory(): iterable
    {
        yield 'lower case' => ['Lebensmittel', 'lebensmittel'];

        yield 'upper case' => ['Lebensmittel', 'LEBENSMITTEL'];

        yield 'umlaut' => ['ÄPFEL', 'äpfel'];

        yield 'umlaut the other way round' => ['äpfel', 'ÄPFEL'];

        yield 'inner whitespace' => ['Lebens Mittel', "lebens \u{00A0}  mittel"];

        yield 'surrounding whitespace' => ['Lebensmittel', "  lebensmittel \u{00A0}"];
    }

    #[DataProvider('spellingsOfTheSameCategory')]
    public function test_an_existing_category_is_returned_regardless_of_case_and_spacing(string $first, string $again): void
    {
        $user = User::factory()->createOne();
        $created = $this->actingAs($user)->postJson(self::URL, ['name' => $first])->assertCreated();

        $this->actingAs($user)
            ->postJson(self::URL, ['name' => $again])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $created->json('data.id'), 'name' => $first]]);

        self::assertSame(1, Category::query()->count());
    }

    public function test_the_category_list_is_shared_by_all_users(): void
    {
        $created = $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Lebensmittel'])
            ->assertCreated();

        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'LEBENSMITTEL'])
            ->assertOk()
            ->assertJsonPath('data.id', $created->json('data.id'))
            ->assertJsonPath('data.name', 'Lebensmittel');

        self::assertSame(1, Category::query()->count());
    }

    public function test_names_that_differ_beyond_case_are_different_categories(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson(self::URL, ['name' => 'Apfel'])->assertCreated();
        $this->actingAs($user)->postJson(self::URL, ['name' => 'Äpfel'])->assertCreated();
        $this->actingAs($user)->postJson(self::URL, ['name' => 'Apfel Saft'])->assertCreated();

        self::assertSame(3, Category::query()->count());
    }

    public function test_losing_the_unique_index_race_returns_the_existing_category(): void
    {
        Category::creating(static function (): void {
            // The competing request commits just before this insert reaches the database.
            DB::table('categories')->insert([
                'name' => 'LEBENSMITTEL',
                'name_normalized' => 'lebensmittel',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $response = $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Lebensmittel'])
            ->assertOk();

        $winner = Category::query()->sole();
        $response->assertExactJson(['data' => ['id' => $winner->id, 'name' => 'LEBENSMITTEL']]);
    }

    public function test_names_of_the_maximum_length_are_accepted(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson(self::URL, ['name' => str_repeat('a', 50)])->assertCreated();
        $this->actingAs($user)->postJson(self::URL, ['name' => str_repeat('Ä', 50)])->assertCreated();

        self::assertSame(2, Category::query()->count());
    }

    public function test_the_longest_names_with_dotted_capital_i_still_fit_the_column(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => str_repeat("\u{0130}", 50)])
            ->assertCreated();

        self::assertSame(50, mb_strlen(Category::query()->sole()->name_normalized));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidNames(): iterable
    {
        yield 'missing' => [null];

        yield 'empty' => [''];

        yield 'only spaces' => ['    '];

        yield 'only no-break spaces' => ["\u{00A0}\u{00A0}"];

        yield 'only tabs and line breaks' => ["\n\t\r"];

        yield 'tab inside' => ["Lebens\tMittel"];

        yield 'line break inside' => ["Lebens\nMittel"];

        yield 'NUL inside' => ["Leben\x00smittel"];

        yield 'bell character at the end' => ["Lebensmittel\x07"];

        yield 'too long' => [str_repeat('a', 51)];

        yield 'too long in multibyte characters' => [str_repeat('ä', 51)];

        yield 'integer' => [123];

        yield 'boolean' => [true];

        yield 'array' => [['Lebensmittel']];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_are_rejected(mixed $name): void
    {
        $payload = $name === null ? [] : ['name' => $name];

        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        self::assertSame(0, Category::query()->count());
    }

    public function test_text_that_is_not_valid_utf8_is_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->post(self::URL, ['name' => "Leben\xC3\x28smittel"], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        self::assertSame(0, Category::query()->count());
    }

    public function test_validation_messages_use_the_default_language(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)
            ->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Das Feld Name ist erforderlich.');
        $this->actingAs($user)
            ->postJson(self::URL, ['name' => str_repeat('a', 51)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Das Feld Name darf höchstens 50 Zeichen enthalten.');
    }

    public function test_the_client_cannot_set_internal_columns(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, [
                'name' => 'Lebensmittel',
                'id' => 999,
                'name_normalized' => 'something else',
                'created_at' => '2020-01-01T00:00:00Z',
            ])
            ->assertCreated()
            ->assertJsonMissingPath('data.name_normalized')
            ->assertJsonMissingPath('data.created_at');

        $category = Category::query()->sole();
        self::assertNotSame(999, $category->id);
        self::assertSame('lebensmittel', $category->name_normalized);
        self::assertNotSame('2020-01-01', $category->created_at->toDateString());
    }

    public function test_the_thirty_first_request_within_a_minute_is_throttled(): void
    {
        $user = User::factory()->createOne();

        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->actingAs($user)->postJson(self::URL, ['name' => 'Lebensmittel'])->assertSuccessful();
        }

        $this->actingAs($user)->postJson(self::URL, ['name' => 'Miete'])->assertTooManyRequests();

        self::assertSame(1, Category::query()->count());
    }

    public function test_users_sharing_an_ip_are_throttled_together(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();

        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->actingAs($first)->postJson(self::URL, ['name' => 'Lebensmittel'])->assertSuccessful();
            $this->actingAs($second)->postJson(self::URL, ['name' => 'Lebensmittel'])->assertSuccessful();
        }

        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Miete'])
            ->assertTooManyRequests();

        self::assertSame(1, Category::query()->count());
    }

    public function test_the_ip_throttle_does_not_reach_other_addresses(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();

        for ($attempt = 1; $attempt <= 30; ++$attempt) {
            $this->actingAs($first)->postJson(self::URL, ['name' => 'Lebensmittel'])->assertSuccessful();
            $this->actingAs($second)->postJson(self::URL, ['name' => 'Lebensmittel'])->assertSuccessful();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Miete'])
            ->assertCreated();
    }

    public function test_throttling_is_per_user_and_leaves_the_search_alone(): void
    {
        $user = User::factory()->createOne();

        for ($attempt = 1; $attempt <= 31; ++$attempt) {
            $this->actingAs($user)->postJson(self::URL, ['name' => 'Lebensmittel']);
        }

        $this->actingAs($user)->getJson(self::URL)->assertOk();
        $this->actingAs(User::factory()->createOne())
            ->postJson(self::URL, ['name' => 'Miete'])
            ->assertCreated();
    }

    public function test_an_existing_name_needs_one_query_and_a_new_name_two(): void
    {
        Category::factory()->createOne(['name' => 'Lebensmittel']);
        $this->actingAs(User::factory()->createOne());
        DB::enableQueryLog();

        $this->postJson(self::URL, ['name' => 'LEBENSMITTEL'])->assertOk();
        $existingQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->postJson(self::URL, ['name' => 'Miete'])->assertCreated();
        $newQueries = count(DB::getQueryLog());

        self::assertSame(1, $existingQueries, 'one lookup');
        self::assertSame(2, $newQueries, 'one lookup and one insert');
    }

    public function test_categories_cannot_be_updated_or_deleted(): void
    {
        $category = Category::factory()->createOne(['name' => 'Lebensmittel']);

        $this->actingAs(User::factory()->createOne());
        $this->patchJson(self::URL . "/{$category->id}", ['name' => 'Neu'])->assertNotFound();
        $this->putJson(self::URL . "/{$category->id}", ['name' => 'Neu'])->assertNotFound();
        $this->deleteJson(self::URL . "/{$category->id}")->assertNotFound();
        $this->deleteJson(self::URL)->assertMethodNotAllowed();

        self::assertSame('Lebensmittel', $category->refresh()->name);
    }

    public function test_only_listing_and_find_or_create_are_routed(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn(RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/categories'))
            ->map(static fn(RoutingRoute $route): string => $route->uri() . ' ' . implode('|', $route->methods()))
            ->values()
            ->all();

        self::assertSame(['api/v1/categories GET|HEAD', 'api/v1/categories POST'], $routes);
    }
}
