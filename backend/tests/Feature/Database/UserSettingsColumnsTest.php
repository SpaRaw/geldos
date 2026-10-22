<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Domain\Identity\Locale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(User::class)]
final class UserSettingsColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_without_settings_default_to_german_and_no_paypal_me_name(): void
    {
        DB::table('users')->insert([
            'username' => 'max',
            'email' => 'max@example.com',
            'password' => 'secret',
        ]);

        $user = User::query()->firstOrFail();

        self::assertSame(Locale::De, $user->locale);
        self::assertNull($user->paypal_me_name);
    }

    public function test_the_migration_is_reversible(): void
    {
        $path = 'database/migrations/2026_10_19_100000_add_settings_to_users_table.php';

        self::assertTrue(Schema::hasColumns('users', ['locale', 'paypal_me_name']));

        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path]));

        self::assertFalse(Schema::hasColumn('users', 'locale'));
        self::assertFalse(Schema::hasColumn('users', 'paypal_me_name'));

        self::assertSame(0, Artisan::call('migrate'));

        self::assertTrue(Schema::hasColumns('users', ['locale', 'paypal_me_name']));
    }
}
