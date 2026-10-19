<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class FriendTokenColumnTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'database/migrations/2026_10_19_090000_add_friend_token_to_users_table.php';

    public function test_users_have_a_nullable_char_43_friend_token_column(): void
    {
        $column = $this->friendTokenColumn();

        self::assertMatchesRegularExpression('/\A(var)?char(\(43\))?\z/', $column['type']);
        self::assertTrue($column['nullable']);
    }

    public function test_friend_token_is_unique(): void
    {
        $token = str_repeat('a', 43);
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();
        $first->friend_token = $token;
        $first->save();
        $second->friend_token = $token;

        $this->expectException(QueryException::class);

        $second->save();
    }

    public function test_many_users_may_have_no_friend_token(): void
    {
        User::factory()->count(2)->create();

        self::assertSame(2, User::query()->whereNull('friend_token')->count());
    }

    public function test_migration_is_reversible(): void
    {
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]));
        self::assertFalse(Schema::hasColumn('users', 'friend_token'));

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION]));
        self::assertTrue(Schema::hasColumn('users', 'friend_token'));
    }

    /**
     * @return array{type: string, nullable: bool, ...}
     */
    private function friendTokenColumn(): array
    {
        foreach (Schema::getColumns('users') as $column) {
            if ($column['name'] === 'friend_token') {
                return $column;
            }
        }

        self::fail('users.friend_token does not exist.');
    }
}
