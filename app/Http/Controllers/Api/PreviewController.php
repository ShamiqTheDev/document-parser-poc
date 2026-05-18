<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Template;
use App\Services\Resolver\ResolveContext;
use App\Services\Template\TemplateRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase G live HTML preview endpoint.
 *
 *   POST /api/templates/{templateId}/preview  { values: {...} } → resolved HTML
 */
final class PreviewController extends Controller
{
    public function __construct(private readonly TemplateRenderer $renderer) {}

    public function preview(Request $request, int $templateId): JsonResponse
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

        return new JsonResponse([
            'template_id' => $template->id,
            'html' => $html,
        ]);
    }
}
