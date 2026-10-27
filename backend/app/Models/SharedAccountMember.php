<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int|null $target_account_id
 */
final class SharedAccountMember extends Pivot
{
    protected $table = 'shared_account_members';
}
