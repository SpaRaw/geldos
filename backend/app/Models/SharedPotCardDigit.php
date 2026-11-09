<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * GEM-22: one card ending of a shared pot.
 *
 * @property int $id
 * @property int $shared_pot_id
 * @property string $digits
 */
#[Fillable(['digits'])]
final class SharedPotCardDigit extends Model
{
    public $timestamps = false;
}
