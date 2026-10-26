<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Friendship;

use App\Domain\Friendship\FriendToken;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionParameter;
use SensitiveParameter;

#[CoversClass(FriendToken::class)]
final class FriendTokenTest extends TestCase
{
    public function test_is_final_and_readonly(): void
    {
        $reflection = new ReflectionClass(FriendToken::class);

        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
    }

    public function test_the_token_value_is_hidden_from_stack_traces(): void
    {
        $value = new ReflectionParameter([FriendToken::class, '__construct'], 'value');

        self::assertCount(1, $value->getAttributes(SensitiveParameter::class));
    }

    public function test_generated_token_is_43_unpadded_base64url_characters(): void
    {
        $token = FriendToken::generate();

        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token->value);
    }

    public function test_generated_token_encodes_32_random_bytes(): void
    {
        $token = FriendToken::generate();

        $bytes = base64_decode(strtr($token->value, '-_', '+/') . '=', true);

        self::assertIsString($bytes);
        self::assertSame(32, mb_strlen($bytes, '8bit'));
    }

    public function test_generated_tokens_differ(): void
    {
        self::assertNotSame(FriendToken::generate()->value, FriendToken::generate()->value);
    }

    public function test_well_formed_value_is_accepted_verbatim(): void
    {
        $value = str_repeat('aB3_-', 8) . 'xyz';

        self::assertSame($value, new FriendToken($value)->value);
    }

    #[DataProvider('malformedValues')]
    public function test_malformed_value_is_rejected(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FriendToken($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedValues(): iterable
    {
        $valid = str_repeat('a', 43);

        yield 'empty' => [''];

        yield 'too short' => [str_repeat('a', 42)];

        yield 'too long' => [str_repeat('a', 44)];

        yield 'standard base64 plus' => [str_repeat('a', 42) . '+'];

        yield 'standard base64 slash' => [str_repeat('a', 42) . '/'];

        yield 'padding' => [str_repeat('a', 42) . '='];

        yield 'space' => [str_repeat('a', 42) . ' '];

        yield 'trailing newline' => [$valid . "\n"];

        yield 'multibyte' => [str_repeat('a', 42) . 'ä'];
    }
}
