<?php

declare(strict_types=1);

namespace App\Services\Pdf;

/**
 * Returns a minimal-but-valid PDF. Used in tests and as the default when
 * Chromium is unavailable.
 *
 * The bytes here are a hand-built one-page PDF with the literal text
 * "STUB" — enough to validate that callers receive PDF content without
 * spinning up Chromium.
 */
final class StubPdfRenderer implements PdfRenderer
{
    public function render(string $html): string
    {
        // The HTML is intentionally ignored; the stub returns a fixed PDF.
        // (We can't trivially render HTML to PDF without a real engine.)
        return <<<PDF
%PDF-1.4
1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj
2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj
3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj
4 0 obj << /Length 44 >> stream
BT /F1 24 Tf 200 400 Td (STUB PDF) Tj ET
endstream endobj
5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj
xref
0 6
0000000000 65535 f
0000000010 00000 n
0000000060 00000 n
0000000111 00000 n
0000000211 00000 n
0000000303 00000 n
trailer << /Size 6 /Root 1 0 R >>
startxref
370
%%EOF
PDF;
    }
}
