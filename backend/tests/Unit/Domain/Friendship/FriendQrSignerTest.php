<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Friendship;

use App\Domain\Friendship\FriendQrSigner;
use App\Domain\Friendship\FriendToken;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FriendQrSigner::class)]
final class FriendQrSignerTest extends TestCase
{
    private const string APP_KEY = 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=';

    public function test_the_code_is_64_lowercase_hex_characters(): void
    {
        $code = FriendQrSigner::fromAppKey(self::APP_KEY)->sign(7, FriendToken::generate(), 1_000);

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $code);
    }

    public function test_it_is_an_hmac_over_owner_token_and_expiry_with_a_purpose_key(): void
    {
        $token = new FriendToken(str_repeat('a', 43));
        $purposeKey = hash_hmac('sha256', 'geldos:friend-qr-code', self::APP_KEY, true);

        $code = FriendQrSigner::fromAppKey(self::APP_KEY)->sign(7, $token, 1_000);

        self::assertSame(hash_hmac('sha256', '7|' . $token->value . '|1000', $purposeKey), $code);
    }

    public function test_a_genuine_code_verifies(): void
    {
        $signer = FriendQrSigner::fromAppKey(self::APP_KEY);
        $token = FriendToken::generate();

        self::assertTrue($signer->verify(7, $token, 1_000, $signer->sign(7, $token, 1_000)));
    }

    public function test_any_changed_part_fails(): void
    {
        $signer = FriendQrSigner::fromAppKey(self::APP_KEY);
        $token = FriendToken::generate();
        $code = $signer->sign(7, $token, 1_000);

        self::assertFalse($signer->verify(8, $token, 1_000, $code));
        self::assertFalse($signer->verify(7, FriendToken::generate(), 1_000, $code));
        self::assertFalse($signer->verify(7, $token, 1_001, $code));
        self::assertFalse($signer->verify(7, $token, 1_000, mb_strtoupper($code)));
        self::assertFalse($signer->verify(7, $token, 1_000, ''));
        self::assertFalse(FriendQrSigner::fromAppKey('other')->verify(7, $token, 1_000, $code));
    }

    public function test_it_needs_the_app_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FriendQrSigner::fromAppKey('');
    }

    public function test_it_hides_its_key_and_cannot_be_serialized(): void
    {
        $signer = FriendQrSigner::fromAppKey(self::APP_KEY);

        self::assertSame(['key' => '[hidden]'], $signer->__debugInfo());
        $this->expectException(LogicException::class);
        serialize($signer);
    }
}
