<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Domain\Identity\Locale;
use App\Http\Middleware\SetLocale;
use App\Models\Account;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(SetLocale::class)]
final class SetLocaleTest extends TestCase
{
    use RefreshDatabase;

    private const string PROBE = '/api/v1/locale-probe';

    protected function setUp(): void
    {
        parent::setUp();

        // The framework default differs from every expected result, so a missing middleware cannot pass by accident.
        $this->app->setLocale('fr');

        Route::middleware('api')->get(self::PROBE, static fn(Application $app): string => $app->getLocale());
    }

    /**
     * @return iterable<string, array{Locale, string, string}>
     */
    public static function usersWithHeader(): iterable
    {
        yield 'german user, english header' => [Locale::De, 'en', 'de'];

        yield 'english user, german header' => [Locale::En, 'de', 'en'];

        yield 'english user, unsupported header' => [Locale::En, 'fr', 'en'];

        yield 'german user, no header' => [Locale::De, '', 'de'];
    }

    #[DataProvider('usersWithHeader')]
    public function test_the_user_locale_wins_over_accept_language(Locale $locale, string $header, string $expected): void
    {
        $user = User::factory()->createOne(['locale' => $locale]);
        $headers = $header === '' ? [] : ['Accept-Language' => $header];

        $this->actingAs($user)->get(self::PROBE, $headers)->assertOk()->assertContent($expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function guestHeaders(): iterable
    {
        yield 'english' => ['en', 'en'];

        yield 'german' => ['de', 'de'];

        yield 'regional english' => ['en-US,en;q=0.9,de;q=0.8', 'en'];

        yield 'regional german' => ['de-DE,de;q=0.9', 'de'];

        yield 'best supported language' => ['fr-FR,fr;q=0.9,en;q=0.5', 'en'];

        yield 'quality decides' => ['en;q=0.3, de;q=0.9', 'de'];

        yield 'unsupported only' => ['fr', 'de'];

        yield 'wildcard' => ['*', 'de'];
    }

    #[DataProvider('guestHeaders')]
    public function test_guests_follow_accept_language(string $header, string $expected): void
    {
        $this->get(self::PROBE, ['Accept-Language' => $header])->assertOk()->assertContent($expected);
    }

    public function test_guests_with_an_empty_accept_language_get_german(): void
    {
        $this->get(self::PROBE, ['Accept-Language' => ''])->assertOk()->assertContent('de');
    }

    public function test_the_locale_is_set_before_route_model_binding_fails(): void
    {
        config(['app.debug' => false]);
        Route::middleware('api')->get(self::PROBE . '/{account}', static fn(Account $account): string => (string) $account->id);

        $this->actingAs(User::factory()->createOne(['locale' => Locale::De]))
            ->getJson(self::PROBE . '/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Nicht gefunden.']);
    }

    public function test_the_locale_is_not_applied_outside_the_api(): void
    {
        Route::middleware('web')->get('/sanctum/locale-probe', static fn(Application $app): string => $app->getLocale());

        $this->get('/sanctum/locale-probe', ['Accept-Language' => 'en'])->assertOk()->assertContent('fr');
    }
}
