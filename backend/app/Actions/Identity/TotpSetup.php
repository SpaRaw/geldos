<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use SensitiveParameter;

final readonly class TotpSetup
{
    public function __construct(
        #[SensitiveParameter]
        public string $secret,
        #[SensitiveParameter]
        public string $otpauthUrl,
    ) {}
}
