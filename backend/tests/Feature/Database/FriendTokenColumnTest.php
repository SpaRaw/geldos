<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class FriendTokenColumnTest extends TestCase
{
    use RefreshDatabase;

    private const string ADD_MIGRATION = 'database/migrations/2026_10_19_090000_add_friend_token_to_users_table.php';

    private const string ENCRYPT_MIGRATION = 'database/migrations/2026_10_25_120000_encrypt_friend_tokens.php';

    public function test_friend_token_is_a_nullable_text_column_for_the_encrypted_value(): void
    {
        $column = $this->column('friend_token');

        self::assertSame('text', $column['type']);
        self::assertTrue($column['nullable']);
    }

    public function test_friend_token_hash_is_a_nullable_char_64_column(): void
    {
        $column = $this->column('friend_token_hash');

        // SQLite stores CHAR as varchar without a length.
        self::assertSame(DB::getDriverName() === 'mysql' ? 'char(64)' : 'varchar', $column['type']);
        self::assertTrue($column['nullable']);
    }

    public function test_friend_token_hash_is_unique(): void
    {
        $hash = str_repeat('a', 64);
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();
        $first->friend_token_hash = $hash;
        $first->save();
        $second->friend_token_hash = $hash;

        $this->expectException(QueryException::class);

        $second->save();
    }

    public function test_many_users_may_have_no_friend_token(): void
    {
        User::factory()->count(2)->create();

        self::assertSame(2, User::query()->whereNull('friend_token')->whereNull('friend_token_hash')->count());
    }

    public function test_the_migration_encrypts_and_hashes_existing_plaintext_tokens(): void
    {
        $this->rollback(self::ENCRYPT_MIGRATION);
        $user = User::factory()->createOne();
        $plaintext = FriendToken::generate()->value;
        DB::table('users')->where('id', $user->id)->update(['friend_token' => $plaintext]);

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]));

        $row = DB::table('users')->where('id', $user->id)->first(['friend_token', 'friend_token_hash']);
        self::assertNotNull($row);
        self::assertIsString($row->friend_token);
        self::assertStringNotContainsString($plaintext, $row->friend_token);
        self::assertSame($plaintext, Crypt::decryptString($row->friend_token));
        self::assertSame($this->app->make(FriendTokenHasher::class)->hash(new FriendToken($plaintext)), $row->friend_token_hash);
    }

    public function test_a_link_shared_before_the_migration_still_resolves(): void
    {
        $this->rollback(self::ENCRYPT_MIGRATION);
        $owner = User::factory()->createOne(['username' => 'anna']);
        $plaintext = FriendToken::generate()->value;
        DB::table('users')->where('id', $owner->id)->update(['friend_token' => $plaintext]);
        Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]);

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/friend-link/{$plaintext}")
            ->assertOk()
            ->assertExactJson(['user' => ['id' => $owner->id, 'username' => 'anna']]);
        $this->actingAs($owner)->getJson('/api/v1/friend-link')->assertOk()->assertJsonPath('token', $plaintext);
    }

    public function test_rolling_back_restores_plaintext_tokens(): void
    {
        $token = FriendToken::generate()->value;
        $user = User::factory()->withFriendToken($token)->createOne();

        $this->rollback(self::ENCRYPT_MIGRATION);

        self::assertFalse(Schema::hasColumn('users', 'friend_token_hash'));
        self::assertSame($token, DB::table('users')->where('id', $user->id)->value('friend_token'));
        self::assertMatchesRegularExpression('/\A(var)?char(\(43\))?\z/', $this->column('friend_token')['type']);
    }

    public function test_both_friend_token_migrations_are_reversible(): void
    {
        $this->rollback(self::ENCRYPT_MIGRATION);
        $this->rollback(self::ADD_MIGRATION);
        self::assertFalse(Schema::hasColumn('users', 'friend_token'));

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ADD_MIGRATION]));
        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]));
        self::assertTrue(Schema::hasColumn('users', 'friend_token'));
        self::assertTrue(Schema::hasColumn('users', 'friend_token_hash'));
    }

    private function rollback(string $migration): void
    {
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => $migration]));
    }

    /**
     * @return array{type: string, nullable: bool, ...}
     */
    private function column(string $name): array
    {
        foreach (Schema::getColumns('users') as $column) {
            if ($column['name'] === $name) {
                return $column;
            }
        }

        self::fail("users.{$name} does not exist.");
    }
}
