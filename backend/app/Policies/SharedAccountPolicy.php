<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SharedAccount;
use App\Models\User;

final readonly class SharedAccountPolicy
{
    public function view(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * GEM-02: every member records transactions.
     */
    public function bookTransaction(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * GEM-02: every member invites friends.
     */
    public function invite(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * Any member may change the settings (Requirements §8, assumption 4).
     */
    public function update(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * GEM-08: any member triggers a settlement, in both modes.
     */
    public function settle(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * GEM-23: every member books Einzahlungen and Auszahlungen.
     */
    public function managePot(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }

    /**
     * GEM-09: any member may try to leave; the zero-balance rule lives in LeaveSharedAccountAction.
     */
    public function leave(User $user, SharedAccount $sharedAccount): bool
    {
        return $sharedAccount->hasMember($user);
    }
}
