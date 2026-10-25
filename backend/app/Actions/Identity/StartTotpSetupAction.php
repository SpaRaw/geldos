<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\TwoFactorAlreadyEnabled;
use App\Domain\Identity\TotpAuthenticator;
use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;

final readonly class StartTotpSetupAction
{
    public function __construct(private TotpAuthenticator $totp) {}

    /**
     * Creates a fresh secret for the user. Two-factor stays off until the secret is confirmed
     * with a valid code. Starting again replaces an unconfirmed secret.
     *
     * @throws TwoFactorAlreadyEnabled when two-factor is active: it must be disabled first
     */
    public function handle(User $user, string $issuer): TotpSetup
    {
        if ($user->hasTwoFactorEnabled()) {
            throw TwoFactorAlreadyEnabled::create();
        }

        $secret = $this->totp->generateSecret();

        $user->two_factor_method = TwoFactorMethod::Totp;
        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_last_step = null;
        $user->save();

        return new TotpSetup($secret, $this->totp->otpauthUrl($issuer, $user->email, $secret));
    }
}
