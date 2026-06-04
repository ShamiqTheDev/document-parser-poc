<?php

declare(strict_types=1);

namespace App\Services\Resolver;

/**
 * Resolves a single Nexus dataref method against a specific model source.
 *
 * One implementation per `source` (project, subcontractor, account, …).
 * POC ships stubs returning fixture data; production swaps in
 * Eloquent-backed implementations without touching call sites.
 *
 * @see planning/implementation-plan.md §14
 */
interface Resolver
{
    /**
     * The dataref source this resolver handles — must match the
     * left-hand side of `dataref` strings in shortcodes-1.0.json
     * (e.g. 'project', 'subcontractor', 'util').
     */
    public function source(): string;

    /**
     * Resolve `$method` on this source given args + context.
     *
     * @param array<string,mixed> $args  matches a shortcode's `args` JSON
     * @return mixed  scalar, array, or formatted string for the template
     */
    public function resolve(string $method, array $args, ResolveContext $context): mixed;
}
