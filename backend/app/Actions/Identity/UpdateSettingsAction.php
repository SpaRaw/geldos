<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Locale;
use App\Models\User;

/**
 * @phpstan-type SettingsChanges array{locale?: Locale, paypal_me_name?: string|null}
 */
final readonly class UpdateSettingsAction
{
    /**
     * Applies only the keys present in `$changes`; a `paypal_me_name` of `null` removes the name.
     *
     * @param SettingsChanges $changes
     */
    public function handle(User $user, array $changes): User
    {
        if (array_key_exists('locale', $changes)) {
            $user->locale = $changes['locale'];
        }

        if (array_key_exists('paypal_me_name', $changes)) {
            $user->paypal_me_name = $changes['paypal_me_name'];
        }

        $user->save();

        return $user;
    }
}
