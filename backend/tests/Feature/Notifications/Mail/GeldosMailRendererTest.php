<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications\Mail;

use App\Notifications\Mail\Blocks\AmountBlock;
use App\Notifications\Mail\Blocks\ButtonBlock;
use App\Notifications\Mail\Blocks\CodeBlock;
use App\Notifications\Mail\Blocks\HtmlBlock;
use App\Notifications\Mail\Blocks\ListBlock;
use App\Notifications\Mail\Blocks\NoteBlock;
use App\Notifications\Mail\Blocks\ProgressBlock;
use App\Notifications\Mail\Blocks\StatsBlock;
use App\Notifications\Mail\Blocks\TextBlock;
use App\Notifications\Mail\GeldosMail;
use App\Notifications\Mail\GeldosMailRenderer;
use App\Notifications\Mail\MailBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(GeldosMailRenderer::class)]
#[CoversClass(GeldosMail::class)]
#[CoversClass(TextBlock::class)]
#[CoversClass(HtmlBlock::class)]
#[CoversClass(CodeBlock::class)]
#[CoversClass(AmountBlock::class)]
#[CoversClass(StatsBlock::class)]
#[CoversClass(ListBlock::class)]
#[CoversClass(ProgressBlock::class)]
#[CoversClass(ButtonBlock::class)]
#[CoversClass(NoteBlock::class)]
final class GeldosMailRendererTest extends TestCase
{
    private const string EVIL = '<script>alert(1)</script>';

    public function test_every_block_renders_html_and_text_from_the_same_data(): void
    {
        $mail = $this->mailWith([
            new TextBlock('Hallo Corgi'),
            new HtmlBlock('Mit <strong>Fettung</strong> &amp; Link<br>zweite Zeile'),
            new CodeBlock('482913', 'Gilt 10 Minuten.'),
            new AmountBlock('Du schuldest Paul', '− 690,00 €', 'Bis Freitag', 40),
            new StatsBlock([
                ['label' => 'Einnahmen', 'value' => '+ 3.250,00 €'],
                ['label' => 'Ausgaben', 'value' => '− 900,00 €', 'caption' => 'Oktober'],
            ]),
            new ListBlock([
                ['title' => 'Miete', 'value' => '− 600,00 €', 'initial' => 'P', 'meta' => 'Paul', 'highlight' => true],
                ['title' => 'Gehalt', 'value' => '+ 3.250,00 €', 'day' => '28', 'month' => 'Okt', 'positive' => true],
            ], 'Überweisungen'),
            new ProgressBlock([['label' => 'Urlaub', 'value' => '400 €', 'pct' => 40, 'meta' => 'von 1.000 €']], 'Sparziele'),
            new ButtonBlock('Öffnen', 'https://app.example/open', 200, 'Später', 'https://app.example/later'),
            new NoteBlock('Nicht du? Ignorieren.'),
        ]);

        $renderer = $this->app->make(GeldosMailRenderer::class);
        $html = $renderer->html($mail, 'de');
        $text = $renderer->text($mail);

        foreach (['Hallo Corgi', '<strong>Fettung</strong>', '482913', 'Du schuldest Paul', 'width:40%', 'Einnahmen', 'Oktober', 'Miete', '>28<', 'Sparziele', 'width:40%', 'href="https://app.example/open"', 'width:200px', 'Später', 'Nicht du?'] as $needle) {
            self::assertStringContainsString($needle, $html, $needle);
        }

        foreach (['Hallo Corgi', "Mit Fettung & Link\nzweite Zeile", '482913', 'Gilt 10 Minuten.', 'Du schuldest Paul: − 690,00 €', 'Einnahmen: + 3.250,00 €', 'Ausgaben: − 900,00 € (Oktober)', 'Überweisungen', '- Miete (Paul): − 600,00 €', '- Gehalt: + 3.250,00 €', 'Sparziele', '- Urlaub: 400 € (40 %) von 1.000 €', 'Öffnen: https://app.example/open', 'Später: https://app.example/later', 'Nicht du? Ignorieren.'] as $needle) {
            self::assertStringContainsString($needle, $text, $needle);
        }

        self::assertSame($text, strip_tags($text));
    }

    public function test_user_data_is_escaped_in_every_text_slot(): void
    {
        $mail = new GeldosMail(
            subject: self::EVIL,
            preheader: self::EVIL,
            kicker: self::EVIL,
            headline: self::EVIL,
            blocks: [
                new TextBlock(self::EVIL),
                new CodeBlock(self::EVIL, self::EVIL),
                new AmountBlock(self::EVIL, self::EVIL, self::EVIL, 0),
                new ListBlock([['title' => self::EVIL, 'value' => self::EVIL, 'meta' => self::EVIL]], self::EVIL),
                new NoteBlock(self::EVIL),
            ],
            footerReason: self::EVIL,
            footerLinks: [['label' => self::EVIL, 'url' => 'https://x.example/"onmouseover="alert(1)']],
        );

        $html = $this->app->make(GeldosMailRenderer::class)->html($mail, 'de');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('"onmouseover="', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_the_footer_uses_the_configured_address_and_the_frontend_origin(): void
    {
        config()->set('mail.footer_address', 'Geldos · Musterweg 1 · 12345 Musterstadt');

        $renderer = $this->app->make(GeldosMailRenderer::class);
        $html = $renderer->html($this->mailWith([new TextBlock('x')]), 'en');
        $text = $renderer->text($this->mailWith([new TextBlock('x')]));

        self::assertStringContainsString('Geldos · Musterweg 1 · 12345 Musterstadt', $html);
        self::assertStringContainsString('Geldos · Musterweg 1 · 12345 Musterstadt', $text);
        self::assertStringContainsString('href="http://app.geldos.test"', $html);
        self::assertStringContainsString('<html lang="en"', $html);
        self::assertStringNotContainsString('fonts.googleapis.com', $html);
    }

    public function test_the_mailable_carries_recipient_subject_and_both_parts(): void
    {
        $mailable = $this->app->make(GeldosMailRenderer::class)->mailable($this->mailWith([new TextBlock('x')]), 'de', 'corgi@example.com');

        $mailable->assertTo('corgi@example.com');
        $mailable->assertHasSubject('Betreff');
        $mailable->assertSeeInHtml('Titel');
    }

    public function test_a_list_without_title_and_a_button_without_second_action_render_plain(): void
    {
        $mail = $this->mailWith([
            new ListBlock([['title' => 'Miete', 'value' => '1 €']], ''),
            new ProgressBlock([['label' => 'Urlaub', 'value' => '4 €', 'pct' => 4]], ''),
            new ButtonBlock('Öffnen', 'https://app.example/open', 0, '', ''),
        ]);

        $text = $this->app->make(GeldosMailRenderer::class)->text($mail);

        self::assertStringContainsString("- Miete: 1 €\n\n- Urlaub: 4 € (4 %)\n\nÖffnen: https://app.example/open\n", $text);
    }

    /**
     * @param list<MailBlock> $blocks
     */
    private function mailWith(array $blocks): GeldosMail
    {
        return new GeldosMail('Betreff', 'Vorschau', 'Kicker', 'Titel', $blocks, 'Grund', [['label' => 'Hilfe', 'url' => 'https://app.example/hilfe']]);
    }
}
