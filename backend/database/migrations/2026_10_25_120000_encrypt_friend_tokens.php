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
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->dropUnique(['friend_token']);
        });

        Schema::table('users', static function (Blueprint $table): void {
            $table->text('friend_token')->nullable()->change();
            $table->char('friend_token_hash', 64)->nullable()->unique()->after('friend_token');
        });

        $hasher = app(FriendTokenHasher::class);

        foreach ($this->storedTokens() as $id => $plaintext) {
            DB::table('users')->where('id', $id)->update([
                'friend_token' => Crypt::encryptString($plaintext),
                'friend_token_hash' => $hasher->hash(new FriendToken($plaintext)),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->storedTokens() as $id => $encrypted) {
            DB::table('users')->where('id', $id)->update(['friend_token' => Crypt::decryptString($encrypted)]);
        }

        Schema::table('users', static function (Blueprint $table): void {
            $table->dropUnique(['friend_token_hash']);
        });

        Schema::table('users', static function (Blueprint $table): void {
            $table->dropColumn('friend_token_hash');
            $table->char('friend_token', 43)->nullable()->change();
        });

        Schema::table('users', static function (Blueprint $table): void {
            $table->unique('friend_token');
        });
    }

    /**
     * Loaded up front, so updating the rows while iterating is safe.
     *
     * @return iterable<int|string, string>
     */
    private function storedTokens(): iterable
    {
        foreach (DB::table('users')->whereNotNull('friend_token')->pluck('friend_token', 'id') as $id => $value) {
            if (is_string($value)) {
                yield $id => $value;
            }
        }
    }
};
