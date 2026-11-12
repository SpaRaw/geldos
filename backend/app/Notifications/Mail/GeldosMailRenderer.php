<?php

declare(strict_types=1);

namespace App\Notifications\Mail;

use Illuminate\Contracts\Config\Repository;
use Mustache\Engine;
use RuntimeException;

/**
 * Renders a {@see GeldosMail} into a multipart/alternative mailable: the Geldos Mustache template as HTML part
 * and a tag-free text part built from the same blocks. `{{x}}` escapes user data; only the `html` block is raw.
 */
final readonly class GeldosMailRenderer
{
    private const string TEMPLATE = 'mail/geldos-email.mustache';

    public function __construct(private Repository $config) {}

    public function mailable(GeldosMail $mail, string $locale, string $recipient): GeldosMailable
    {
        return new GeldosMailable($mail->subject, $this->html($mail, $locale), $this->text($mail))->to($recipient);
    }

    public function html(GeldosMail $mail, string $locale): string
    {
        $engine = new Engine([
            'escape' => static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);

        $template = file_get_contents(resource_path(self::TEMPLATE));

        if ($template === false) {
            throw new RuntimeException('Mail template ' . self::TEMPLATE . ' is not readable.');
        }

        return $engine->render($template, [
            'lang' => $locale,
            'subject' => $mail->subject,
            'preheader' => $mail->preheader,
            'fonts_url' => $this->apiUrl('/fonts/inter'),
            'brand' => [
                'name' => $this->config->string('app.name'),
                'url' => $this->config->string('app.frontend_url'),
                'logo_url' => null,
            ],
            'kicker' => $mail->kicker,
            'headline' => $mail->headline,
            'blocks' => array_map(static fn(MailBlock $block): array => $block->toTemplateData(), $mail->blocks),
            'footer' => [
                'reason' => $mail->footerReason,
                'links' => $mail->footerLinks,
                'address' => $this->address(),
            ],
        ]);
    }

    public function text(GeldosMail $mail): string
    {
        $links = array_map(static fn(array $link): string => "{$link['label']}: {$link['url']}", $mail->footerLinks);

        $sections = [
            $this->config->string('app.name') . ' - ' . $mail->headline,
            ...array_map(static fn(MailBlock $block): string => $block->toText(), $mail->blocks),
            '--',
            implode("\n", array_filter([$mail->footerReason, ...$links, $this->address()], static fn(string $line): bool => $line !== '')),
        ];

        return implode("\n\n", $sections) . "\n";
    }

    private function address(): string
    {
        return $this->config->string('mail.footer_address');
    }

    private function apiUrl(string $path): string
    {
        return mb_rtrim($this->config->string('app.url'), '/') . $path;
    }
}
