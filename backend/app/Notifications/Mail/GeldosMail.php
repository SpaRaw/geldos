<?php

declare(strict_types=1);

namespace App\Notifications\Mail;

/**
 * Content of one app mail, shaped like the top-level fields of `vorlagen/README.md`. Brand, language, fonts and
 * the footer address are added by {@see GeldosMailRenderer}.
 */
final readonly class GeldosMail
{
    /**
     * @param list<MailBlock> $blocks
     * @param list<array{label: string, url: string}> $footerLinks
     */
    public function __construct(
        public string $subject,
        public string $preheader,
        public string $kicker,
        public string $headline,
        public array $blocks,
        public string $footerReason,
        public array $footerLinks,
    ) {}
}
