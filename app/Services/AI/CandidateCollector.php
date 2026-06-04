<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Shared collector that Extractor agent tools write into.
 *
 * The Prism Tool API doesn't have a built-in way to return structured
 * data from a tool back into our PHP layer (it returns text into the
 * model's context). So we route candidates via this object — one
 * instance per ExtractorAgent::extract() call.
 */
final class CandidateCollector
{
    /** @var list<Candidate> */
    private array $candidates = [];

    public function add(Candidate $candidate): void
    {
        $this->candidates[] = $candidate;
    }

    /** @return list<Candidate> */
    public function all(): array
    {
        return $this->candidates;
    }

    public function reset(): void
    {
        $this->candidates = [];
    }
}
