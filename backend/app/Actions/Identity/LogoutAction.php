<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;

final readonly class LogoutAction
{
    public function __construct(private StatefulGuard $guard, private Session $session) {}

    /**
     * Ends the login, drops the whole session and rotates the CSRF token so nothing of the
     * old session can be replayed.
     */
    public function handle(): void
    {
        $this->guard->logout();
        $this->session->invalidate();
        $this->session->regenerateToken();
    }
}
