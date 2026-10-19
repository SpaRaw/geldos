<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Identity;

use App\Actions\Identity\UpdateSettingsAction;
use App\Domain\Identity\Locale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(UpdateSettingsAction::class)]
final class UpdateSettingsActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_changes_keep_every_setting(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En, 'paypal_me_name' => 'Max123']);

        new UpdateSettingsAction()->handle($user, []);

        $stored = User::query()->findOrFail($user->id);
        self::assertSame(Locale::En, $stored->locale);
        self::assertSame('Max123', $stored->paypal_me_name);
    }

    public function test_a_locale_change_keeps_the_paypal_me_name(): void
    {
        $user = User::factory()->createOne(['paypal_me_name' => 'Max123']);

        $updated = new UpdateSettingsAction()->handle($user, ['locale' => Locale::En]);

        self::assertSame(Locale::En, $updated->locale);
        $stored = User::query()->findOrFail($user->id);
        self::assertSame(Locale::En, $stored->locale);
        self::assertSame('Max123', $stored->paypal_me_name);
    }

    public function test_a_paypal_me_name_change_keeps_the_locale(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En]);

        new UpdateSettingsAction()->handle($user, ['paypal_me_name' => 'Max123']);

        $stored = User::query()->findOrFail($user->id);
        self::assertSame('Max123', $stored->paypal_me_name);
        self::assertSame(Locale::En, $stored->locale);
    }

    public function test_a_null_paypal_me_name_removes_it(): void
    {
        $user = User::factory()->createOne(['paypal_me_name' => 'Max123']);

        new UpdateSettingsAction()->handle($user, ['paypal_me_name' => null]);

        self::assertNull(User::query()->findOrFail($user->id)->paypal_me_name);
    }
}
