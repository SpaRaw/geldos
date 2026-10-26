<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class FriendTokenColumnTest extends TestCase
{
    use RefreshDatabase;

    private const string ADD_MIGRATION = 'database/migrations/2026_10_19_090000_add_friend_token_to_users_table.php';

    private const string ENCRYPT_MIGRATION = 'database/migrations/2026_10_25_120000_encrypt_friend_tokens.php';

    private const string ENCRYPT_MIGRATION_NAME = '2026_10_25_120000_encrypt_friend_tokens';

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

    public function test_a_missing_app_key_stops_the_migration_before_any_change(): void
    {
        $this->rollback(self::ENCRYPT_MIGRATION);
        $user = User::factory()->createOne();
        $plaintext = FriendToken::generate()->value;
        DB::table('users')->where('id', $user->id)->update(['friend_token' => $plaintext]);
        $appKey = config('app.key');
        $this->useAppKey('');

        $this->assertThrows(
            static fn(): int => Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]),
            InvalidArgumentException::class,
        );

        self::assertFalse(Schema::hasColumn('users', 'friend_token_hash'));
        self::assertTrue(Schema::hasIndex('users', ['friend_token'], 'unique'));
        self::assertSame($plaintext, DB::table('users')->where('id', $user->id)->value('friend_token'));

        self::assertIsString($appKey);
        $this->useAppKey($appKey);
        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]));
        self::assertSame($plaintext, $user->refresh()->friend_token);
    }

    public function test_a_rerun_converts_only_rows_that_still_hold_plaintext(): void
    {
        $kept = User::factory()->withFriendToken(FriendToken::generate()->value)->createOne();
        $keptRow = $this->tokenRow($kept);
        $leftOver = User::factory()->createOne();
        $plaintext = FriendToken::generate()->value;
        // As if an earlier run had changed the schema and then crashed before converting this row.
        DB::table('users')->where('id', $leftOver->id)->update(['friend_token' => $plaintext, 'friend_token_hash' => null]);
        DB::table('migrations')->where('migration', self::ENCRYPT_MIGRATION_NAME)->delete();

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]));

        self::assertSame($keptRow, $this->tokenRow($kept));
        self::assertSame($plaintext, $leftOver->refresh()->friend_token);
        self::assertSame(
            $this->app->make(FriendTokenHasher::class)->hash(new FriendToken($plaintext)),
            $this->tokenRow($leftOver)['friend_token_hash'],
        );
    }

    public function test_a_wrong_key_stops_the_rollback_before_any_change(): void
    {
        $user = User::factory()->withFriendToken(FriendToken::generate()->value)->createOne();
        $row = $this->tokenRow($user);
        $encrypter = $this->app->make('encrypter');
        $this->app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));
        Crypt::clearResolvedInstance('encrypter');

        try {
            $this->assertThrows(
                static fn(): int => Artisan::call('migrate:rollback', ['--path' => self::ENCRYPT_MIGRATION]),
                DecryptException::class,
            );
        } finally {
            $this->app->instance('encrypter', $encrypter);
            Crypt::clearResolvedInstance('encrypter');
        }

        self::assertTrue(Schema::hasColumn('users', 'friend_token_hash'));
        self::assertSame($row, $this->tokenRow($user));
    }

    public function test_a_rerun_of_the_rollback_changes_nothing(): void
    {
        $token = FriendToken::generate()->value;
        $user = User::factory()->withFriendToken($token)->createOne();
        $this->rollback(self::ENCRYPT_MIGRATION);
        DB::table('migrations')->insert(['migration' => self::ENCRYPT_MIGRATION_NAME, 'batch' => 1]);

        $this->rollback(self::ENCRYPT_MIGRATION);

        self::assertFalse(Schema::hasColumn('users', 'friend_token_hash'));
        self::assertTrue(Schema::hasIndex('users', ['friend_token'], 'unique'));
        self::assertSame($token, DB::table('users')->where('id', $user->id)->value('friend_token'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => self::ENCRYPT_MIGRATION]));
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

    private function useAppKey(string $key): void
    {
        config()->set('app.key', $key);
        $this->app->forgetInstance(FriendTokenHasher::class);
    }

    /**
     * @return array{friend_token: mixed, friend_token_hash: mixed}
     */
    private function tokenRow(User $user): array
    {
        $row = DB::table('users')->where('id', $user->id)->first(['friend_token', 'friend_token_hash']);
        self::assertNotNull($row);

        return ['friend_token' => $row->friend_token, 'friend_token_hash' => $row->friend_token_hash];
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
