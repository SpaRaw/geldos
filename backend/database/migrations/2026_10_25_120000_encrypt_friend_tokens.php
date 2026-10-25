<?php

declare(strict_types=1);

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Friend tokens move from plaintext to an encrypted value (shown again by GET /friend-link) plus an HMAC
 * lookup hash. Existing tokens are converted in place, so links that were already shared keep working.
 *
 * MySQL commits every schema change at once, so both directions are written to be rerun after a failure:
 * everything that can fail (app key, decryption, token format) runs before the first write, every schema step
 * checks the current state, and only rows that still need converting are touched.
 */
return new class extends Migration {
    public function up(): void
    {
        $hasher = app(FriendTokenHasher::class);

        if (Schema::hasIndex('users', ['friend_token'], 'unique')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->dropUnique(['friend_token']);
            });
        }

        Schema::table('users', static function (Blueprint $table): void {
            $table->text('friend_token')->nullable()->change();
        });

        if (! Schema::hasColumn('users', 'friend_token_hash')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->char('friend_token_hash', 64)->nullable()->unique()->after('friend_token');
            });
        }

        // Rows without a hash still hold the plaintext token.
        $converted = [];

        foreach ($this->tokens(hashed: false) as $id => $plaintext) {
            $converted[$id] = [
                'friend_token' => Crypt::encryptString($plaintext),
                'friend_token_hash' => $hasher->hash(new FriendToken($plaintext)),
            ];
        }

        $this->write($converted);
    }

    public function down(): void
    {
        $restored = [];

        if (Schema::hasColumn('users', 'friend_token_hash')) {
            foreach ($this->tokens(hashed: true) as $id => $encrypted) {
                $restored[$id] = ['friend_token' => Crypt::decryptString($encrypted), 'friend_token_hash' => null];
            }
        }

        $this->write($restored);

        if (Schema::hasColumn('users', 'friend_token_hash')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->dropUnique(['friend_token_hash']);
            });

            Schema::table('users', static function (Blueprint $table): void {
                $table->dropColumn('friend_token_hash');
            });
        }

        Schema::table('users', static function (Blueprint $table): void {
            $table->char('friend_token', 43)->nullable()->change();
        });

        if (! Schema::hasIndex('users', ['friend_token'], 'unique')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->unique('friend_token');
            });
        }
    }

    /**
     * Stored tokens by user id, loaded up front so the rows can be updated afterwards.
     *
     * @return iterable<int|string, string>
     */
    private function tokens(bool $hashed): iterable
    {
        $query = DB::table('users')->whereNotNull('friend_token');
        $hashed ? $query->whereNotNull('friend_token_hash') : $query->whereNull('friend_token_hash');

        foreach ($query->pluck('friend_token', 'id') as $id => $value) {
            if (is_string($value)) {
                yield $id => $value;
            }
        }
    }

    /**
     * @param array<int|string, array<string, string|null>> $rows
     */
    private function write(array $rows): void
    {
        DB::transaction(static function () use ($rows): void {
            foreach ($rows as $id => $values) {
                DB::table('users')->where('id', $id)->update($values);
            }
        });
    }
};
