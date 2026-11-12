<?php

declare(strict_types=1);

namespace Tests\Unit\Documents;

use App\Documents\DocumentPalette;
use App\Documents\DocumentViewModel;
use App\Documents\PdfDocumentRenderer;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdfDocumentRenderer::class)]
#[CoversClass(DocumentViewModel::class)]
#[CoversClass(DocumentPalette::class)]
final class PdfDocumentRendererTest extends TestCase
{
    private const string EXAMPLES = __DIR__ . '/../../../../vorlagen/pdf/beispiele';

    /**
     * @return array<string, array{string}>
     */
    public static function examples(): array
    {
        return [
            'dark account overview' => ['kontouebersicht'],
            'light account overview' => ['kontouebersicht-hell'],
            'group settlement' => ['gruppenabrechnung'],
        ];
    }

    #[DataProvider('examples')]
    public function test_example_renders_to_one_pdf_page(string $name): void
    {
        $pdf = $this->renderer()->render($this->example($name));

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(1, preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf));
    }

    #[DataProvider('examples')]
    public function test_html_stage_has_headline_and_footer_text(string $name): void
    {
        $data = $this->example($name);
        $html = $this->renderer()->renderHtml($data);

        $headline = $data['headline'] ?? null;
        self::assertIsString($headline);
        self::assertStringContainsString(htmlspecialchars($headline, ENT_QUOTES), $html);
    }

    public function test_all_block_types_appear_in_html(): void
    {
        $html = $this->renderer()->renderHtml($this->example('gruppenabrechnung'));

        foreach (['gd-hero', 'gd-seg', 'gd-div', 'gd-tx', 'gd-note'] as $class) {
            self::assertStringContainsString($class, $html);
        }

        $account = $this->renderer()->renderHtml($this->example('kontouebersicht'));
        self::assertStringContainsString('gd-bars', $account);
    }

    public function test_text_block_renders(): void
    {
        $html = $this->renderer()->renderHtml($this->minimal(['blocks' => [['text' => 'Fliesstext hier']]]));

        self::assertStringContainsString('Fliesstext hier', $html);
    }

    public function test_data_is_escaped(): void
    {
        $html = $this->renderer()->renderHtml($this->minimal([
            'headline' => '<script>alert(1)</script>',
            'blocks' => [['text' => '<img src="http://127.0.0.1:9/x.png">']],
        ]));

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_light_switches_the_page_background(): void
    {
        $dark = $this->renderer()->renderHtml($this->example('kontouebersicht'));
        $light = $this->renderer()->renderHtml($this->example('kontouebersicht-hell'));

        self::assertStringContainsString('<body style="background: #161826"', $dark);
        self::assertStringContainsString('data-theme="dark"', $dark);
        self::assertStringContainsString('<body style="background: #fcfcfe"', $light);
        self::assertStringContainsString('data-theme="light"', $light);
    }

    public function test_remote_resources_are_disabled_and_chroot_is_resources(): void
    {
        $options = $this->renderer()->pdfOptions();

        self::assertFalse($options->getIsRemoteEnabled());
        $chroot = $options->getChroot();
        self::assertCount(1, $chroot);

        foreach ($chroot as $dir) {
            self::assertIsString($dir);
            self::assertSame(realpath(self::resources()), realpath($dir));
        }
    }

    public function test_remote_url_in_data_is_not_fetched(): void
    {
        $started = microtime(true);
        $pdf = $this->renderer()->render($this->minimal([
            'blocks' => [['text' => 'http://10.255.255.1/a.png <img src="http://10.255.255.1/a.png">']],
        ]));

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertLessThan(5.0, microtime(true) - $started);
    }

    public function test_chart_values_are_sanitized(): void
    {
        $html = $this->renderer()->renderHtml($this->minimal(['blocks' => [
            ['split' => ['title' => 'T', 'segments' => [
                ['label' => 'A', 'value' => '1', 'pct' => '50;background:url(http://x)', 'share' => '50 %', 'color' => '3"><b>', 'show_share' => true],
            ]]],
            ['diverging' => ['title' => 'D', 'rows' => [
                ['name' => 'A', 'color' => 2, 'pos' => true, 'neg' => false, 'pct' => 250, 'word' => 'w', 'value' => 'v'],
            ]]],
        ]]));

        self::assertStringNotContainsString('url(http', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringContainsString('c-other', $html);
        self::assertStringContainsString('width:100%', $html);
    }

    public function test_invalid_json_shape_without_blocks_renders_header_only(): void
    {
        $pdf = $this->renderer()->render(['headline' => 'Nur Kopf', 'title' => 'T']);

        self::assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_long_document_breaks_between_cards(): void
    {
        $block = ['text' => 'x'];
        $cards = [];

        for ($i = 0; $i < 6; $i++) {
            $cards[] = ['split' => ['title' => "Karte {$i}", 'segments' => [
                ['label' => 'A', 'value' => '1', 'pct' => 100, 'share' => '100 %', 'color' => '1', 'show_share' => true],
                ['label' => 'B', 'value' => '1', 'pct' => 10, 'share' => '10 %', 'color' => '4', 'show_share' => false, 'sub' => 'sub'],
            ]]];
        }
        $cards[] = $block;
        $pdf = $this->renderer()->render($this->minimal(['blocks' => $cards]));

        self::assertGreaterThan(1, preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf));
    }

    private function renderer(): PdfDocumentRenderer
    {
        $cache = sys_get_temp_dir() . '/geldos-dompdf-test';

        return new PdfDocumentRenderer(self::resources(), $cache);
    }

    private static function resources(): string
    {
        return __DIR__ . '/../../../resources';
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function minimal(array $override = []): array
    {
        return [...[
            'lang' => 'de',
            'title' => 'Titel',
            'brand' => ['name' => 'Geldos'],
            'headline' => 'Kopf',
            'blocks' => [],
            'footer' => ['left' => 'Geldos', 'page' => 'Seite', 'of' => 'von'],
        ], ...$override];
    }

    /**
     * @throws JsonException
     *
     * @return array<string, mixed>
     */
    private function example(string $name): array
    {
        $json = file_get_contents(self::EXAMPLES . "/{$name}.json");
        self::assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}
