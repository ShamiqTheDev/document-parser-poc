<?php

declare(strict_types=1);

namespace App\Services\Pdf;

use Spatie\Browsershot\Browsershot;

/**
 * Production PDF renderer — runs HTML → Chromium → PDF via Spatie\Browsershot.
 *
 * Requires Node + Puppeteer/Chromium installed (see README). If those are
 * missing, the service container should fall back to StubPdfRenderer.
 */
final class BrowsershotPdfRenderer implements PdfRenderer
{
    public function __construct(
        /** @var array<string,mixed> $config */
        private readonly array $config = []
    ) {}

    public function render(string $html): string
    {
        $shot = Browsershot::html($html)
            ->format('A4')
            ->margins(15, 15, 15, 15)
            ->showBackground();

        if (isset($this->config['node_binary'])) {
            $shot->setNodeBinary((string) $this->config['node_binary']);
        }
        if (isset($this->config['chrome_path'])) {
            $shot->setChromePath((string) $this->config['chrome_path']);
        }
        if (isset($this->config['npm_binary'])) {
            $shot->setNpmBinary((string) $this->config['npm_binary']);
        }

        return $shot->pdf();
    }
}
