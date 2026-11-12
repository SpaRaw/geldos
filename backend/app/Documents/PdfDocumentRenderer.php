<?php

declare(strict_types=1);

namespace App\Documents;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Mustache\Engine;
use RuntimeException;

/**
 * Renders template data (shape of vorlagen/pdf/beispiele/*.json) to PDF bytes with dompdf.
 * Pure PHP, no headless browser, no network: remote resources are off and dompdf may only read from resources/.
 */
final readonly class PdfDocumentRenderer
{
    private const float FOOTER_SIZE = 9.0;

    private const float MARGIN_X = 51.0;

    private const float FOOTER_BASELINE_FROM_BOTTOM = 37.0;

    private DocumentViewModel $viewModel;

    /**
     * @param string $resourcesPath directory with `pdf/` and `fonts/`; also the only dompdf chroot
     * @param string $cachePath writable directory for dompdf's font metrics cache
     */
    public function __construct(private string $resourcesPath, private string $cachePath)
    {
        $this->viewModel = new DocumentViewModel();
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function render(array $data): string
    {
        $model = $this->viewModel->build($data);

        if (! is_dir($this->cachePath)) {
            mkdir($this->cachePath, 0o775, true);
        }
        $dompdf = new Dompdf($this->pdfOptions());
        $dompdf->loadHtml($this->html($model));
        $dompdf->setPaper('A4');
        $this->paintPageBackground($dompdf, $model);
        $dompdf->render();
        $this->drawFooter($dompdf, $model);

        return $dompdf->output();
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function renderHtml(array $data): string
    {
        return $this->html($this->viewModel->build($data));
    }

    public function pdfOptions(): Options
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot($this->resourcesPath);
        $options->setFontDir($this->cachePath);
        $options->setFontCache($this->cachePath);
        $options->setTempDir($this->cachePath);
        $options->setDefaultFont('Inter');

        return $options;
    }

    /**
     * @param array<array-key, mixed> $model
     */
    private function html(array $model): string
    {
        $mustache = new Engine(['entity_flags' => ENT_QUOTES]);
        $template = file_get_contents($this->resourcesPath . '/pdf/geldos-dokument.mustache');
        assert(is_string($template));

        return $mustache->render($template, [...$model, 'fonts' => $this->resourcesPath . '/fonts']);
    }

    /**
     * dompdf has no @page margin boxes: left text and "page x of y" are drawn on every page.
     *
     * @param array<array-key, mixed> $model
     */
    private function drawFooter(Dompdf $dompdf, array $model): void
    {
        $footer = is_array($model['footer'] ?? null) ? $model['footer'] : [];
        $palette = DocumentPalette::for(($model['light'] ?? false) === true);
        $color = $this->rgb($palette->ink3);
        $canvas = $dompdf->getCanvas();
        $fonts = $dompdf->getFontMetrics();
        $font = $fonts->getFont('Inter') ?? throw new RuntimeException('Inter font is not registered with dompdf.');
        $y = $canvas->get_height() - self::FOOTER_BASELINE_FROM_BOTTOM;
        $page = $this->text($footer['page'] ?? '');
        $of = $this->text($footer['of'] ?? '');
        $pager = "{$page} {PAGE_NUM} {$of} {PAGE_COUNT}";
        $width = $fonts->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '9', $pager), $font, self::FOOTER_SIZE);

        $canvas->page_text(self::MARGIN_X, $y, $this->text($footer['left'] ?? ''), $font, self::FOOTER_SIZE, $color);
        $canvas->page_text($canvas->get_width() - self::MARGIN_X - $width, $y, $pager, $font, self::FOOTER_SIZE, $color);
    }

    /**
     * dompdf paints the body background inside the page margins only; the page itself stays white.
     * A rectangle drawn before each page renders fills the page edge to edge.
     *
     * @param array<array-key, mixed> $model
     */
    private function paintPageBackground(Dompdf $dompdf, array $model): void
    {
        $palette = DocumentPalette::for(($model['light'] ?? false) === true);
        $color = $this->rgb($palette->page);
        $dompdf->setCallbacks([[
            'event' => 'begin_page_render',
            'f' => static function (Frame $frame, Canvas $canvas) use ($color): void {
                $canvas->filled_rectangle(0, 0, $canvas->get_width(), $canvas->get_height(), $color);
            },
        ]]);
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return array{float, float, float}
     */
    private function rgb(string $hex): array
    {
        return [
            hexdec(mb_substr($hex, 1, 2)) / 255,
            hexdec(mb_substr($hex, 3, 2)) / 255,
            hexdec(mb_substr($hex, 5, 2)) / 255,
        ];
    }
}
