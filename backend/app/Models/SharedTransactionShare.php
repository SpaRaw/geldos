<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shared_transaction_id
 * @property int $user_id
 * @property int $share_cents
 * @property int|null $input_value cents in absolute mode, basis points in percent mode, null in equal mode
 */
#[Fillable(['user_id', 'share_cents', 'input_value'])]
final class SharedTransactionShare extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<SharedTransaction, $this>
     */
    public function sharedTransaction(): BelongsTo
    {
        return $this->belongsTo(SharedTransaction::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'share_cents' => 'integer',
            'input_value' => 'integer',
        ];
    }
}
