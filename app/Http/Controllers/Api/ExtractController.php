<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AI\ExtractorAgent;
use App\Services\DocumentSession;
use Illuminate\Http\JsonResponse;

/**
 * Runs the Extractor agent on a previously-uploaded document.
 *
 * Phase C of planning/implementation-plan.md.
 *
 * Flow:
 *   1. Load extraction state from DocumentSession (cached on upload).
 *   2. Run ExtractorAgent per-chunk via Prism + Anthropic.
 *   3. Persist candidate list to DocumentSession.
 *   4. Return candidates as JSON.
 */
final class ExtractController extends Controller
{
    public function __construct(private readonly ExtractorAgent $agent) {}

    public function __invoke(string $id): JsonResponse
    {
        set_time_limit(config('extraction.max_execution_time'));

        $session = new DocumentSession($id);

        if (! $session->exists()) {
            return new JsonResponse(['message' => "Unknown document: {$id}"], 404);
        }

        $extraction = $session->getExtraction();
        $candidates = $this->agent->extract(
            paragraphs: $extraction['paragraphs'],
            outline: $extraction['outline'],
        );

        $session->storeCandidates($candidates);

        return new JsonResponse([
            'id' => $id,
            'candidate_count' => count($candidates),
            'candidates' => array_map(fn ($c) => $c->toArray(), $candidates),
        ]);
    }
}
