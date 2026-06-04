<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Template;
use App\Services\DocumentSession;
use App\Services\Template\TemplateEmitter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase E + later — reusable template emission and retrieval.
 *
 *   POST /api/documents/{id}/emit   → emit & persist the HTML template
 *   GET  /api/templates/{id}        → load a stored template + ordered field list
 */
final class TemplateController extends Controller
{
    public function __construct(private readonly TemplateEmitter $emitter) {}

    public function emit(Request $request, string $id): JsonResponse
    {
        $session = new DocumentSession($id);
        if (! $session->exists()) {
            return new JsonResponse(['message' => "Unknown document: {$id}"], 404);
        }

        $extraction = $session->getExtraction();
        $confirmed = $session->getConfirmed();

        if ($confirmed === []) {
            return new JsonResponse(
                ['message' => 'No confirmed variables — call POST /confirm first'],
                422,
            );
        }

        $name = (string) $request->input('name', $extraction['outline']['doc_type_hint'] ?? 'Untitled');

        $template = $this->emitter->emit(
            documentId: $id,
            name: $name,
            htmlScaffold: $extraction['html_scaffold'],
            confirmed: $confirmed,
        );

        return new JsonResponse([
            'template_id' => $template->id,
            'name' => $template->name,
            'html_content' => $template->html_content,
        ], 201);
    }

    public function show(int $templateId): JsonResponse
    {
        $template = Template::with(['versions.fields'])->findOrFail($templateId);

        $latest = $template->versions->sortByDesc('created_at')->first();
        $fields = $latest?->fields->map(fn ($f) => $f->shortcode_key)->all() ?? [];

        return new JsonResponse([
            'id' => $template->id,
            'name' => $template->name,
            'origin' => $template->origin,
            'document_id' => $template->document_id,
            'html_content' => $template->html_content,
            'fields' => $fields,
        ]);
    }
}
