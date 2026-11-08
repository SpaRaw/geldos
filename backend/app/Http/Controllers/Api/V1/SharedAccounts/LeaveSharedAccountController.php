<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\LeaveSharedAccountAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockLeave;
use App\Domain\SharedAccounts\Exceptions\OpenPaymentsBlockLeave;
use App\Domain\SharedAccounts\Exceptions\PotMoneyBlocksLastMember;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class LeaveSharedAccountController
{
    public function __construct(private LeaveSharedAccountAction $leaveSharedAccount) {}

    /**
     * @throws BalanceNotSettled
     * @throws MoneyOverflow
     * @throws OpenEntriesBlockLeave
     * @throws OpenPaymentsBlockLeave
     * @throws PotMoneyBlocksLastMember
     * @throws UnbalancedLedger
     */
    public function __invoke(SharedAccount $sharedAccount, #[CurrentUser] User $user): Response
    {
        $this->leaveSharedAccount->handle($user, $sharedAccount);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
