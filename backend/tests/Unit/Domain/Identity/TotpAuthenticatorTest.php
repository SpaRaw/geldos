<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Identity;

use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\TotpAuthenticator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PragmaRX\Google2FA\Google2FA;

#[CoversClass(TotpAuthenticator::class)]
final class TotpAuthenticatorTest extends TestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private const int NOW = 1_800_000_000;

    public function test_generated_secrets_are_160_bit_base32_and_unique(): void
    {
        $totp = $this->totp();

        $first = $totp->generateSecret();

        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $first);
        self::assertNotSame($first, $totp->generateSecret());
    }

    public function test_the_otpauth_url_carries_secret_and_escaped_issuer_and_account(): void
    {
        $url = $this->totp()->otpauthUrl('Gel dos', 'ada+1@example.test', self::SECRET);

        self::assertSame(
            'otpauth://totp/Gel%20dos%3Aada%2B1%40example.test?secret=' . self::SECRET
            . '&issuer=Gel%20dos&algorithm=SHA1&digits=6&period=30',
            $url,
        );
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_the_current_code_verifies_and_returns_its_time_step(): void
    {
        $totp = $this->totp();

        $step = $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW), self::NOW, 0);

        self::assertSame(intdiv(self::NOW, 30), $step);
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_one_step_of_clock_drift_is_tolerated(): void
    {
        $totp = $this->totp();

        self::assertSame(intdiv(self::NOW, 30) - 1, $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW - 30), self::NOW, 0));
        self::assertSame(intdiv(self::NOW, 30) + 1, $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW + 30), self::NOW, 0));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function offsetsBeyondTheWindow(): iterable
    {
        yield 'two steps late' => [-60];

        yield 'two steps early' => [60];
    }

    /**
     * @throws InvalidTotpCode
     */
    #[DataProvider('offsetsBeyondTheWindow')]
    public function test_two_steps_of_clock_drift_are_not_tolerated(int $offset): void
    {
        $totp = $this->totp();
        $code = $totp->codeAt(self::SECRET, self::NOW + $offset);

        $this->expectException(InvalidTotpCode::class);

        $totp->verify(self::SECRET, $code, self::NOW, 0);
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_a_wrong_code_is_rejected(): void
    {
        $totp = $this->totp();
        $wrong = $totp->codeAt(self::SECRET, self::NOW) === '000000' ? '000001' : '000000';

        $this->expectException(InvalidTotpCode::class);

        $totp->verify(self::SECRET, $wrong, self::NOW, 0);
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_a_code_whose_step_was_already_used_is_rejected(): void
    {
        $totp = $this->totp();
        $code = $totp->codeAt(self::SECRET, self::NOW);
        $step = $totp->verify(self::SECRET, $code, self::NOW, 0);

        $this->expectException(InvalidTotpCode::class);

        $totp->verify(self::SECRET, $code, self::NOW, $step);
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_older_steps_stay_dead_once_a_newer_one_was_used(): void
    {
        $totp = $this->totp();
        $step = $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW), self::NOW, 0);

        $this->expectException(InvalidTotpCode::class);

        $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW - 30), self::NOW, $step);
    }

    /**
     * @throws InvalidTotpCode
     */
    public function test_a_newer_step_is_accepted_after_an_older_one_was_used(): void
    {
        $totp = $this->totp();
        $used = $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW - 30), self::NOW, 0);

        $next = $totp->verify(self::SECRET, $totp->codeAt(self::SECRET, self::NOW), self::NOW, $used);

        self::assertSame(intdiv(self::NOW, 30), $next);
    }

    private function totp(): TotpAuthenticator
    {
        return new TotpAuthenticator(new Google2FA());
    }
}
