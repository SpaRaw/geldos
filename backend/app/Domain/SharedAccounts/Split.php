<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * How a shared transaction is divided: the mode and the members taking part with their input values.
 */
final readonly class Split
{
    /**
     * @param list<SplitParticipant> $participants
     */
    public function __construct(
        public SplitMode $mode,
        public array $participants,
    ) {}

    /**
     * The value a member typed, kept to show the split again. Equal mode has none.
     *
     * @return array<int, int|null> keyed by user id
     */
    public function inputValues(): array
    {
        $values = [];

        foreach ($this->participants as $participant) {
            $values[$participant->userId] = $this->mode === SplitMode::Equal ? null : $participant->value;
        }

        return $values;
    }
}
