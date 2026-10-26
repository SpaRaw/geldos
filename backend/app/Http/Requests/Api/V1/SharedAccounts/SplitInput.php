<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\BasisPoints;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Turns the validated `split` object into the domain value.
 */
final readonly class SplitInput
{
    public static function from(FormRequest $request): Split
    {
        $mode = SplitMode::from($request->string('split.mode')->toString());
        $participants = [];

        foreach (array_keys($request->array('split.participants')) as $index) {
            $userId = $request->integer("split.participants.{$index}.user_id");
            $valuePath = "split.participants.{$index}.value";

            $participants[] = match ($mode) {
                SplitMode::Equal => SplitParticipant::equalShare($userId),
                SplitMode::Absolute => new SplitParticipant($userId, $request->integer($valuePath)),
                SplitMode::Percent => new SplitParticipant($userId, BasisPoints::fromPercent($request->string($valuePath)->toString())),
            };
        }

        return new Split($mode, $participants);
    }
}
