<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\SearchCategoriesAction;
use App\Http\Controllers\Api\V1\Ledger\SearchCategoriesController;
use App\Http\Requests\Api\V1\Ledger\SearchCategoriesRequest;
use App\Http\Resources\Api\V1\Ledger\CategoryResource;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(SearchCategoriesController::class)]
#[CoversClass(SearchCategoriesAction::class)]
#[CoversClass(SearchCategoriesRequest::class)]
#[CoversClass(CategoryResource::class)]
final class SearchCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/categories';

    public function test_guests_are_rejected(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_an_empty_category_list_is_an_empty_collection(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=leb')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_categories_expose_the_agreed_fields_only(): void
    {
        $category = Category::factory()->createOne(['name' => 'Lebensmittel']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=leb')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $category->id, 'name' => 'Lebensmittel']]]);
    }

    public function test_prefix_matches_come_before_contains_matches_then_by_name(): void
    {
        foreach (['Kleber', 'Leber', 'Ablebensversicherung', 'Lebensmittel', 'Miete'] as $name) {
            Category::factory()->createOne(['name' => $name]);
        }

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=leb')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Lebensmittel', 'Leber', 'Ablebensversicherung', 'Kleber']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function spellingsOfTheTerm(): iterable
    {
        yield 'lower case' => ['leb'];

        yield 'upper case' => ['LEB'];

        yield 'mixed case' => ['LeB'];

        yield 'surrounding whitespace' => ['  leb '];
    }

    #[DataProvider('spellingsOfTheTerm')]
    public function test_the_term_ignores_case_and_surrounding_whitespace(string $term): void
    {
        Category::factory()->createOne(['name' => 'Lebensmittel']);
        Category::factory()->createOne(['name' => 'Miete']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . rawurlencode($term))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Lebensmittel']);
    }

    public function test_umlauts_match_regardless_of_case(): void
    {
        Category::factory()->createOne(['name' => 'Äpfel']);
        Category::factory()->createOne(['name' => 'Apfelsaft']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . rawurlencode('ÄPF'))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Äpfel']);
    }

    public function test_inner_whitespace_of_the_term_is_collapsed(): void
    {
        Category::factory()->createOne(['name' => 'Lebens Mittel']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . rawurlencode('lebens   mit'))
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Lebens Mittel']);
    }

    public function test_at_most_ten_categories_are_returned(): void
    {
        foreach (range(12, 1) as $number) {
            Category::factory()->createOne(['name' => sprintf('Kategorie %02d', $number)]);
        }

        $names = $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=kat')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->json('data.*.name');

        self::assertSame(
            array_map(static fn(int $number): string => sprintf('Kategorie %02d', $number), range(1, 10)),
            $names,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyQueries(): iterable
    {
        yield 'no query' => [''];

        yield 'empty term' => ['?q='];

        yield 'blank term' => ['?q=%20%20'];
    }

    #[DataProvider('emptyQueries')]
    public function test_an_empty_term_lists_the_first_ten_categories_by_name(string $query): void
    {
        foreach (range(12, 1) as $number) {
            Category::factory()->createOne(['name' => sprintf('Kategorie %02d', $number)]);
        }

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . $query)
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.name', 'Kategorie 01')
            ->assertJsonPath('data.9.name', 'Kategorie 10');
    }

    public function test_names_that_do_not_match_are_left_out(): void
    {
        Category::factory()->createOne(['name' => 'Miete']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=leb')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_categories_of_every_user_are_suggested(): void
    {
        Category::factory()->createOne(['name' => 'Lebensmittel']);

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=leb')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function wildcardTerms(): iterable
    {
        yield 'percent' => ['100%', ['100% Sparen']];

        yield 'underscore' => ['fix_', ['Fix_Kosten']];

        yield 'escape character' => ['!', ['Wow! Preis']];

        yield 'lone percent' => ['%', ['100% Sparen']];

        yield 'lone underscore' => ['_', ['Fix_Kosten']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('wildcardTerms')]
    public function test_like_wildcards_in_the_term_match_literally(string $term, array $expected): void
    {
        foreach (['100% Sparen', 'Fix_Kosten', 'Fixkosten', 'Wow! Preis', '1000 Sparen'] as $name) {
            Category::factory()->createOne(['name' => $name]);
        }

        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . rawurlencode($term))
            ->assertOk()
            ->assertJsonPath('data.*.name', $expected);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTerms(): iterable
    {
        yield 'one character too many' => ['?q=' . str_repeat('b', 51)];

        yield 'array' => ['?q[]=leb'];
    }

    #[DataProvider('invalidTerms')]
    public function test_invalid_terms_are_rejected(string $query): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . $query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);
    }

    public function test_a_term_of_the_maximum_length_is_accepted(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . str_repeat('a', 50))
            ->assertOk();
    }

    public function test_text_that_is_not_valid_utf8_is_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->get(self::URL . '?q=' . rawurlencode("leb\xC3\x28"), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);
    }

    public function test_validation_messages_use_the_default_language(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson(self::URL . '?q=' . str_repeat('a', 51))
            ->assertUnprocessable()
            ->assertJsonPath('errors.q.0', 'Das Feld Suchbegriff darf höchstens 50 Zeichen enthalten.');
    }

    public function test_searching_needs_one_query_however_many_categories_exist(): void
    {
        foreach (range(1, 3) as $number) {
            Category::factory()->createOne(['name' => "Kategorie {$number}"]);
        }

        $this->actingAs(User::factory()->createOne());
        DB::enableQueryLog();

        $this->getJson(self::URL . '?q=kat')->assertOk()->assertJsonCount(3, 'data');
        $fewQueries = count(DB::getQueryLog());

        foreach (range(4, 15) as $number) {
            Category::factory()->createOne(['name' => "Kategorie {$number}"]);
        }
        DB::flushQueryLog();
        $this->getJson(self::URL . '?q=kat')->assertOk()->assertJsonCount(10, 'data');

        $manyQueries = count(DB::getQueryLog());

        self::assertSame(1, $fewQueries);
        self::assertSame(1, $manyQueries);
    }
}
