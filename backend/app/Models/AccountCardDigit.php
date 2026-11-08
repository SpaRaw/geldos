<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $account_id
 * @property string $digits
 */
#[Fillable(['digits'])]
final class AccountCardDigit extends Model
{
    public $timestamps = false;
}
