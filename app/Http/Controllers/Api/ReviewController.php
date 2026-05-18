<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AI\Candidate;
use App\Services\AI\ShortcodeReconciler;
use App\Services\AI\SpanValidator;
use App\Services\DocumentSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase D review-state endpoints.
 *
 *  GET  /api/documents/{id}/candidates  → validated candidates + reconciler merges
 *  POST /api/documents/{id}/confirm     → persists CS-confirmed variables
 *  GET  /api/documents/{id}/confirmed   → loads previously-confirmed variables
 *
 * Validation + reconciliation happens server-side on every GET so the UI
 * never trusts agent output directly.
 */
final class ReviewController extends Controller
{
    public function __construct(
        private readonly SpanValidator $validator,
        private readonly ShortcodeReconciler $reconciler,
    ) {}

    public function candidates(string $id): JsonResponse
    {
        $session = new DocumentSession($id);
        if (! $session->exists()) {
            return new JsonResponse(['message' => "Unknown document: {$id}"], 404);
        }

        $extraction = $session->getExtraction();
        $rawCandidates = $session->getCandidates();

        $paragraphsById = [];
        foreach ($extraction['paragraphs'] as $p) {
            $paragraphsById[$p['id']] = $p;
        }

        $validated = $this->validator->validate($paragraphsById, $rawCandidates);
        $reconciliation = $this->reconciler->reconcile($validated);

        return new JsonResponse([
            'id' => $id,
            'candidates' => array_map(fn (Candidate $c) => $c->toArray(), $reconciliation['candidates']),
            'merges' => $reconciliation['merges'],
            'rejections' => array_map(
                fn (array $r) => ['reason' => $r['reason'], 'candidate' => $r['candidate']->toArray()],
                $this->validator->rejections(),
            ),
        ]);
    }

    public function confirm(Request $request, string $id): JsonResponse
    {
        $session = new DocumentSession($id);
        if (! $session->exists()) {
            return new JsonResponse(['message' => "Unknown document: {$id}"], 404);
        }

        $data = $request->validate([
            'variables' => ['required', 'array'],
            'variables.*.label' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]*$/'],
            'variables.*.text' => ['required', 'string'],
            'variables.*.paragraph_id' => ['required', 'string'],
            'variables.*.span_start' => ['required', 'integer', 'min:0'],
            'variables.*.span_end' => ['required', 'integer', 'min:1'],
        ]);

        $session->storeConfirmed($data['variables']);

        return new JsonResponse([
            'id' => $id,
            'confirmed_count' => count($data['variables']),
        ]);
    }

    public function confirmed(string $id): JsonResponse
    {
        $session = new DocumentSession($id);
        if (! $session->exists()) {
            return new JsonResponse(['message' => "Unknown document: {$id}"], 404);
        }

        return new JsonResponse([
            'id' => $id,
            'variables' => $session->getConfirmed(),
        ]);
    }
}
