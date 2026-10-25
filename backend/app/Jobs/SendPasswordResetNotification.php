<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use SensitiveParameter;

/**
 * Sends the reset mail off the request. A mail transport error or slow SMTP then cannot change the
 * response of the forgot-password endpoint (always 202, no timing difference for unknown emails).
 */
final class SendPasswordResetNotification implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly User $user,
        #[SensitiveParameter]
        private readonly string $token,
    ) {}

    public function handle(): void
    {
        $this->user->notify(new ResetPassword($this->token));
    }
}
