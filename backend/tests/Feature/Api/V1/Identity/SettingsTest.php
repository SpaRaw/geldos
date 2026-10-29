<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\UpdateSettingsAction;
use App\Domain\Identity\Locale;
use App\Domain\Identity\TwoFactorMethod;
use App\Http\Controllers\Api\V1\Identity\SettingsController;
use App\Http\Requests\Api\V1\Identity\UpdateSettingsRequest;
use App\Http\Resources\Api\V1\Identity\SettingsResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(SettingsController::class)]
#[CoversClass(UpdateSettingsRequest::class)]
#[CoversClass(SettingsResource::class)]
#[CoversClass(UpdateSettingsAction::class)]
final class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_settings(): void
    {
        $this->getJson('/api/v1/settings')->assertUnauthorized();
    }

    public function test_guests_cannot_update_settings(): void
    {
        $this->patchJson('/api/v1/settings', ['locale' => 'en'])->assertUnauthorized();
    }

    public function test_new_users_have_german_and_no_paypal_me_name(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->getJson('/api/v1/settings')
            ->assertOk()
            ->assertExactJson(['locale' => 'de', 'paypal_me_name' => null, 'two_factor' => null]);
    }

    public function test_returns_the_stored_settings(): void
    {
        $user = $this->storedUser(['locale' => Locale::En, 'paypal_me_name' => 'MaxMustermann']);

        $this->actingAs($user)->getJson('/api/v1/settings')
            ->assertOk()
            ->assertExactJson(['locale' => 'en', 'paypal_me_name' => 'MaxMustermann', 'two_factor' => null]);
    }

    public function test_reports_the_confirmed_two_factor_method(): void
    {
        $user = $this->storedUser(['two_factor_method' => TwoFactorMethod::Email, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($user)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('two_factor', 'email');
    }

    public function test_an_unconfirmed_two_factor_setup_reports_off(): void
    {
        $user = $this->storedUser(['two_factor_method' => TwoFactorMethod::Totp, 'two_factor_confirmed_at' => null]);

        $this->actingAs($user)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('two_factor', null);
    }

    public function test_updates_the_locale(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'en'])
            ->assertOk()
            ->assertExactJson(['locale' => 'en', 'paypal_me_name' => null, 'two_factor' => null]);

        self::assertSame(Locale::En, $user->refresh()->locale);
    }

    public function test_updates_the_paypal_me_name(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => 'Max123'])
            ->assertOk()
            ->assertExactJson(['locale' => 'de', 'paypal_me_name' => 'Max123', 'two_factor' => null]);

        self::assertSame('Max123', $user->refresh()->paypal_me_name);
    }

    public function test_updates_both_fields_at_once(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'en', 'paypal_me_name' => 'Max123'])
            ->assertOk()
            ->assertExactJson(['locale' => 'en', 'paypal_me_name' => 'Max123', 'two_factor' => null]);
    }

    public function test_accepts_boundary_lengths(): void
    {
        $user = $this->storedUser();
        $longest = str_repeat('aZ09', 5);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => 'a'])->assertOk();
        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => $longest])
            ->assertOk()
            ->assertJsonPath('paypal_me_name', $longest);
    }

    public function test_an_empty_payload_changes_nothing(): void
    {
        $user = $this->storedUser(['locale' => Locale::En, 'paypal_me_name' => 'Max123']);

        $this->actingAs($user)->patchJson('/api/v1/settings', [])
            ->assertOk()
            ->assertExactJson(['locale' => 'en', 'paypal_me_name' => 'Max123', 'two_factor' => null]);
    }

    public function test_updating_the_locale_keeps_the_paypal_me_name(): void
    {
        $user = $this->storedUser(['paypal_me_name' => 'Max123']);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('paypal_me_name', 'Max123');
    }

    public function test_updating_the_paypal_me_name_keeps_the_locale(): void
    {
        $user = $this->storedUser(['locale' => Locale::En]);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => 'Max123'])
            ->assertOk()
            ->assertJsonPath('locale', 'en');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blankPaypalMeNames(): iterable
    {
        yield 'empty string' => [''];

        yield 'whitespace' => ['   '];
    }

    #[DataProvider('blankPaypalMeNames')]
    public function test_a_blank_paypal_me_name_is_stored_as_null(string $blank): void
    {
        $user = $this->storedUser(['paypal_me_name' => 'Max123']);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => $blank])
            ->assertOk()
            ->assertExactJson(['locale' => 'de', 'paypal_me_name' => null, 'two_factor' => null]);

        self::assertNull($user->refresh()->paypal_me_name);
    }

    public function test_a_null_paypal_me_name_removes_it(): void
    {
        $user = $this->storedUser(['paypal_me_name' => 'Max123']);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['paypal_me_name' => null])
            ->assertOk()
            ->assertExactJson(['locale' => 'de', 'paypal_me_name' => null, 'two_factor' => null]);

        self::assertNull($user->refresh()->paypal_me_name);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'unsupported locale' => [['locale' => 'fr'], 'locale'];

        yield 'locale in upper case' => [['locale' => 'DE'], 'locale'];

        yield 'locale as array' => [['locale' => ['de']], 'locale'];

        yield 'empty locale' => [['locale' => ''], 'locale'];

        yield 'null locale' => [['locale' => null], 'locale'];

        yield 'paypal me name with space' => [['paypal_me_name' => 'a b'], 'paypal_me_name'];

        yield 'paypal me name with dash' => [['paypal_me_name' => 'a-b'], 'paypal_me_name'];

        yield 'paypal me name with umlaut' => [['paypal_me_name' => 'Jörg'], 'paypal_me_name'];

        yield 'paypal me name as link' => [['paypal_me_name' => 'paypal.me/max'], 'paypal_me_name'];

        yield 'paypal me name with 21 characters' => [['paypal_me_name' => str_repeat('a', 21)], 'paypal_me_name'];

        yield 'paypal me name as array' => [['paypal_me_name' => ['max']], 'paypal_me_name'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_values_are_rejected_and_nothing_is_stored(array $payload, string $field): void
    {
        $user = $this->storedUser(['paypal_me_name' => 'Max123']);

        $this->actingAs($user)->patchJson('/api/v1/settings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $user->refresh();
        self::assertSame(Locale::De, $user->locale);
        self::assertSame('Max123', $user->paypal_me_name);
    }

    public function test_the_paypal_me_name_rule_rejects_a_trailing_newline(): void
    {
        // Straight against the rules: the TrimStrings middleware would strip the newline from a real request.
        $validator = Validator::make(['paypal_me_name' => "abc\n"], new UpdateSettingsRequest()->rules());

        self::assertTrue($validator->fails());
        self::assertTrue($validator->errors()->has('paypal_me_name'));
    }

    public function test_one_invalid_field_prevents_the_valid_one_from_being_stored(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'en', 'paypal_me_name' => 'a b'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paypal_me_name')
            ->assertJsonMissingValidationErrors('locale');

        self::assertSame(Locale::De, $user->refresh()->locale);
    }

    public function test_validation_messages_are_german_for_a_german_user(): void
    {
        $user = $this->storedUser(['locale' => Locale::De]);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'fr', 'paypal_me_name' => 'a b'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locale.0', 'Der ausgewählte Wert für Sprache ist ungültig.')
            ->assertJsonPath('errors.paypal_me_name.0', 'Das Format des Feldes PayPal.me-Name ist ungültig.');
    }

    public function test_validation_messages_are_english_for_an_english_user(): void
    {
        $user = $this->storedUser(['locale' => Locale::En]);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'fr', 'paypal_me_name' => 'a b'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.locale.0', 'The selected language is invalid.')
            ->assertJsonPath('errors.paypal_me_name.0', 'The PayPal.me name format is invalid.');
    }

    public function test_other_user_fields_in_the_payload_are_ignored(): void
    {
        $user = $this->storedUser();

        $this->actingAs($user)->patchJson('/api/v1/settings', [
            'locale' => 'en',
            'username' => 'mallory',
            'email' => 'mallory@example.com',
            'password' => 'hunter2hunter2',
        ])->assertOk();

        $fresh = User::query()->findOrFail($user->id);
        self::assertSame($user->username, $fresh->username);
        self::assertSame($user->email, $fresh->email);
        self::assertSame($user->password, $fresh->password);
    }

    public function test_only_the_authenticated_users_settings_change(): void
    {
        $user = $this->storedUser();
        $other = $this->storedUser(['locale' => Locale::En, 'paypal_me_name' => 'Other1']);

        $this->actingAs($user)->patchJson('/api/v1/settings', ['locale' => 'de', 'paypal_me_name' => null])->assertOk();

        $other->refresh();
        self::assertSame(Locale::En, $other->locale);
        self::assertSame('Other1', $other->paypal_me_name);
    }

    public function test_reading_does_not_expose_other_user_data(): void
    {
        $user = $this->storedUser();
        $this->storedUser(['locale' => Locale::En, 'paypal_me_name' => 'Other1']);

        $this->actingAs($user)->getJson('/api/v1/settings')
            ->assertExactJson(['locale' => 'de', 'paypal_me_name' => null, 'two_factor' => null]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function storedUser(array $attributes = []): User
    {
        $id = User::factory()->createOne($attributes)->id;

        return User::query()->findOrFail($id);
    }
}
