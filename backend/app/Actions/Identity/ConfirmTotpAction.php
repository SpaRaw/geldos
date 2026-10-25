<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\TotpAuthenticator;
use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class ConfirmTotpAction
{
    public function __construct(private TotpAuthenticator $totp) {}

    /**
     * Activates two-factor when the code matches the pending secret.
     * The code's time step is stored, so it cannot be reused at the next login.
     *
     * @throws InvalidTotpCode for a wrong code, and when no setup was started or it is already active
     */
    public function handle(User $user, #[SensitiveParameter] string $code): void
    {
        $secret = $user->two_factor_secret;

        if ($secret === null || $user->two_factor_method !== TwoFactorMethod::Totp || $user->hasTwoFactorEnabled()) {
            throw InvalidTotpCode::create();
        }

        $user->two_factor_last_step = $this->totp->verify($secret, $code, CarbonImmutable::now()->getTimestamp(), 0);
        $user->two_factor_confirmed_at = CarbonImmutable::now();
        $user->save();
    }
}
