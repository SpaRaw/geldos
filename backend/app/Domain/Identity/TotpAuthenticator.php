<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Identity\Exceptions\InvalidTotpCode;
use PragmaRX\Google2FA\Google2FA;

use function intdiv;
use function is_int;
use function rawurlencode;

/**
 * RFC 6238 time-based one-time passwords with a replay guard.
 *
 * Time is always passed in, so callers and tests control the clock.
 */
final readonly class TotpAuthenticator
{
    public const int PERIOD_SECONDS = 30;

    /** Accepted steps before and after the current one, to tolerate clock drift. */
    private const int WINDOW = 1;

    /** 32 base32 characters carry 160 bits. */
    private const int SECRET_LENGTH = 32;

    public function __construct(private Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(self::SECRET_LENGTH);
    }

    public function otpauthUrl(string $issuer, string $account, string $secret): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=6&period=' . self::PERIOD_SECONDS;
    }

    /**
     * Returns the time step the code belongs to. Callers must store it and pass it as
     * `$lastUsedStep` next time (0 when no code was used yet), which makes a code work once.
     *
     * @param int<0, max> $lastUsedStep
     *
     * @throws InvalidTotpCode when the code is wrong or its step is not newer than `$lastUsedStep`
     *
     * @return int<0, max>
     */
    public function verify(string $secret, string $code, int $unixTime, int $lastUsedStep): int
    {
        $step = $this->google2fa->verifyKey(
            $secret,
            $code,
            self::WINDOW,
            intdiv($unixTime, self::PERIOD_SECONDS),
            $lastUsedStep,
        );

        if (! is_int($step) || $step < 0) {
            throw InvalidTotpCode::create();
        }

        return $step;
    }

    /**
     * The code valid at the given moment. Needed by tests and by nothing else.
     */
    public function codeAt(string $secret, int $unixTime): string
    {
        return $this->google2fa->oathTotp($secret, intdiv($unixTime, self::PERIOD_SECONDS));
    }
}
