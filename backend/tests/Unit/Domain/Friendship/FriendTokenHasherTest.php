<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FriendTokenHasher::class)]
final class FriendTokenHasherTest extends TestCase
{
    private const string APP_KEY = 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    public function test_the_hash_is_64_lowercase_hex_characters(): void
    {
        $hash = FriendTokenHasher::fromAppKey(self::APP_KEY)->hash(FriendToken::generate());

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $hash);
    }

    public function test_the_same_token_always_gives_the_same_hash(): void
    {
        $token = FriendToken::generate();

        self::assertSame(
            FriendTokenHasher::fromAppKey(self::APP_KEY)->hash($token),
            FriendTokenHasher::fromAppKey(self::APP_KEY)->hash(new FriendToken($token->value)),
        );
    }

    public function test_it_is_an_hmac_with_a_key_derived_for_this_purpose_only(): void
    {
        $token = new FriendToken(str_repeat('a', 43));
        $purposeKey = hash_hmac('sha256', 'geldos:friend-token-lookup', self::APP_KEY, true);

        $hash = FriendTokenHasher::fromAppKey(self::APP_KEY)->hash($token);

        self::assertSame(hash_hmac('sha256', $token->value, $purposeKey), $hash);
        self::assertNotSame(hash_hmac('sha256', $token->value, self::APP_KEY), $hash);
        self::assertNotSame(hash('sha256', $token->value), $hash);
    }

    public function test_tokens_that_differ_only_in_case_get_different_hashes(): void
    {
        $hasher = FriendTokenHasher::fromAppKey(self::APP_KEY);

        self::assertNotSame(
            $hasher->hash(new FriendToken('A' . str_repeat('b', 42))),
            $hasher->hash(new FriendToken('a' . str_repeat('b', 42))),
        );
    }

    public function test_another_app_key_gives_another_hash(): void
    {
        $token = FriendToken::generate();

        self::assertNotSame(
            FriendTokenHasher::fromAppKey(self::APP_KEY)->hash($token),
            FriendTokenHasher::fromAppKey('base64:ZmVkY2JhOTg3NjU0MzIxMGZlZGNiYTk4NzY1NDMyMTA=')->hash($token),
        );
    }

    public function test_dumping_the_hasher_does_not_show_the_key(): void
    {
        $hasher = FriendTokenHasher::fromAppKey(self::APP_KEY);
        $purposeKey = hash_hmac('sha256', 'geldos:friend-token-lookup', self::APP_KEY, true);

        self::assertStringNotContainsString($purposeKey, print_r($hasher, true));
        ob_start();
        var_dump($hasher);
        $dump = ob_get_clean();
        self::assertIsString($dump);
        self::assertStringNotContainsString($purposeKey, $dump);
    }

    public function test_the_hasher_cannot_be_serialized(): void
    {
        $this->expectException(LogicException::class);

        serialize(FriendTokenHasher::fromAppKey(self::APP_KEY));
    }

    public function test_an_empty_app_key_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FriendTokenHasher::fromAppKey('');
    }
}
