<?php

declare(strict_types=1);

namespace App\Services\Pdf;

/**
 * Renders an HTML string to PDF bytes.
 *
 * Production: BrowsershotPdfRenderer (Chromium-backed).
 * Tests/CI:   StubPdfRenderer (returns a tiny valid-PDF placeholder so the
 *             route plumbing is exercisable without Chromium installed).
 */
interface PdfRenderer
{
    public function render(string $html): string;
}
