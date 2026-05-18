<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Template;
use App\Services\Pdf\PdfRenderer;
use App\Services\Resolver\ResolveContext;
use App\Services\Template\TemplateRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase H: HTML → PDF for a stored template.
 *
 *   POST /api/templates/{templateId}/pdf  { values: {...} } → application/pdf
 *
 * The interface (PdfRenderer) is bound from config/pdf.php — Browsershot
 * in production, stub in tests.
 */
final class PdfController extends Controller
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly PdfRenderer $pdf,
    ) {}

    public function pdf(Request $request, int $templateId): Response
    {
        $template = Template::findOrFail($templateId);

        $data = $request->validate([
            'values' => ['nullable', 'array'],
        ]);

        $html = $this->renderer->render(
            $template,
            $data['values'] ?? [],
            new ResolveContext(documentId: $template->document_id ?? (string) $template->id),
        );

        $bytes = $this->pdf->render($this->wrapPrintable($html));

        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="template-' . $template->id . '.pdf"',
        ]);
    }

    private function wrapPrintable(string $body): string
    {
        // Minimal print stylesheet — the token-palette from planning §15.
        $css = <<<CSS
            body { font-family: 'Helvetica', Arial, sans-serif; color: #111; line-height: 1.5; padding: 20px; }
            .t-doc { max-width: 720px; }
            .t-h1 { font-size: 22px; font-weight: 700; margin: 16px 0 8px; }
            .t-h2 { font-size: 18px; font-weight: 600; margin: 12px 0 6px; }
            .t-body { margin: 6px 0; }
            .t-var--resolved { background: #eef7ee; padding: 1px 4px; border-radius: 3px; }
            .t-var--unresolved { background: #fdecec; color: #a00; padding: 1px 4px; border-radius: 3px; }
        CSS;

        return "<!doctype html><html><head><meta charset=\"utf-8\"><style>{$css}</style></head><body>{$body}</body></html>";
    }
}
