<?php

declare(strict_types=1);

namespace App\Services\Resolver;

/**
 * The context passed to every Resolver call.
 *
 * `documentId` identifies the in-flight markup session (Phase A).
 * `modelIds` carries the source-model identifiers that JIT lookups need
 * (e.g. `project_id`, `subcontractor_id`, `tender_id`).
 * `meta` carries document-level overrides (from `document.meta` in Nexus).
 *
 * Production implementations will hydrate these from request state; POC
 * tests inject fixtures directly.
 *
 * @see planning/implementation-plan.md §14
 */
final class ResolveContext
{
    /**
     * @param array<string,int|string> $modelIds
     * @param array<string,mixed> $meta
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $modelIds = [],
        public readonly array $meta = [],
    ) {}

    public function modelId(string $source): int|string|null
    {
        return $this->modelIds[$source] ?? null;
    }
}
