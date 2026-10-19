<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AppServiceProvider::class)]
final class AppServiceProviderTest extends TestCase
{
    public function test_dates_are_immutable(): void
    {
        $now = Date::now();
        $tomorrow = $now->addDay();

        self::assertNotSame($now, $tomorrow);
        self::assertTrue($now->lessThan($tomorrow));
    }

    public function test_passwords_need_at_least_ten_characters_by_default(): void
    {
        $rules = ['password' => Password::defaults()];

        self::assertTrue(Validator::make(['password' => str_repeat('a', 9)], $rules)->fails());
        self::assertTrue(Validator::make(['password' => str_repeat('a', 10)], $rules)->passes());
    }

    public function test_eloquent_is_strict_outside_production(): void
    {
        self::assertTrue(Model::preventsLazyLoading());
        self::assertTrue(Model::preventsSilentlyDiscardingAttributes());
        self::assertTrue(Model::preventsAccessingMissingAttributes());
    }
}
