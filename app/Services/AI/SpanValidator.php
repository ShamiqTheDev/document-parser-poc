<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Phase D stage 3: server-side validation + overlap dedupe of agent
 * candidates. Agents propose; this class commits.
 *
 * Behaviour (planning/implementation-plan.md §5):
 *   - Verify each span's offsets correspond to an actual occurrence of `text`
 *     in the source paragraph; reject otherwise.
 *   - Reject malformed labels (must be snake_case, non-empty, < 64 chars).
 *   - Reject overlapping spans within the same paragraph:
 *       higher confidence wins; on tie, longer span wins; on tie, reject both.
 *
 * Returns a tuple of accepted candidates + rejection reasons for diagnostics.
 */
final class SpanValidator
{
    /** @var list<array{candidate: Candidate, reason: string}> */
    private array $rejections = [];

    /**
     * @param array<string, array{id:string,index:int,text:string,word_style:?string}> $paragraphsById
     * @param list<Candidate> $candidates
     * @return list<Candidate>
     */
    public function validate(array $paragraphsById, array $candidates): array
    {
        $this->rejections = [];

        $validated = [];
        foreach ($candidates as $c) {
            if (! $this->labelIsWellFormed($c->proposedLabel)) {
                $this->reject($c, 'malformed_label');
                continue;
            }
            if (! isset($paragraphsById[$c->paragraphId])) {
                $this->reject($c, 'unknown_paragraph');
                continue;
            }
            if (! $this->offsetsMatch($paragraphsById[$c->paragraphId]['text'], $c)) {
                $this->reject($c, 'offset_mismatch');
                continue;
            }
            $validated[] = $c;
        }

        return $this->dedupeOverlaps($validated);
    }

    /** @return list<array{candidate: Candidate, reason: string}> */
    public function rejections(): array
    {
        return $this->rejections;
    }

    private function labelIsWellFormed(string $label): bool
    {
        return $label !== ''
            && strlen($label) < 64
            && preg_match('/^[a-z][a-z0-9_]*$/', $label) === 1;
    }

    private function offsetsMatch(string $paragraphText, Candidate $c): bool
    {
        if ($c->spanStart < 0 || $c->spanEnd <= $c->spanStart) {
            return false;
        }
        if ($c->spanEnd > mb_strlen($paragraphText)) {
            return false;
        }
        $slice = mb_substr($paragraphText, $c->spanStart, $c->spanEnd - $c->spanStart);
        return $slice === $c->text;
    }

    /**
     * @param list<Candidate> $candidates
     * @return list<Candidate>
     */
    private function dedupeOverlaps(array $candidates): array
    {
        // Group by paragraph, then resolve within each group.
        $byParagraph = [];
        foreach ($candidates as $c) {
            $byParagraph[$c->paragraphId][] = $c;
        }

        $kept = [];

        foreach ($byParagraph as $group) {
            // Sort by confidence desc, length desc.
            usort($group, function (Candidate $a, Candidate $b) {
                $cmp = $b->confidence <=> $a->confidence;
                if ($cmp !== 0) {
                    return $cmp;
                }
                return ($b->spanEnd - $b->spanStart) <=> ($a->spanEnd - $a->spanStart);
            });

            $accepted = [];
            foreach ($group as $c) {
                $overlapping = $this->findOverlap($c, $accepted);
                if ($overlapping === null) {
                    $accepted[] = $c;
                    continue;
                }
                // Already-accepted span wins (higher in sort order).
                // If it's a tie on confidence + length, reject both.
                if ($this->isTie($overlapping, $c)) {
                    $accepted = array_values(array_filter($accepted, fn ($x) => $x !== $overlapping));
                    $this->reject($overlapping, 'overlap_tie');
                    $this->reject($c, 'overlap_tie');
                    continue;
                }
                $this->reject($c, 'overlap_loser');
            }

            foreach ($accepted as $c) {
                $kept[] = $c;
            }
        }

        return $kept;
    }

    /** @param list<Candidate> $accepted */
    private function findOverlap(Candidate $c, array $accepted): ?Candidate
    {
        foreach ($accepted as $a) {
            if ($a->spanStart < $c->spanEnd && $c->spanStart < $a->spanEnd) {
                return $a;
            }
        }
        return null;
    }

    private function isTie(Candidate $a, Candidate $b): bool
    {
        return abs($a->confidence - $b->confidence) < 0.0001
            && ($a->spanEnd - $a->spanStart) === ($b->spanEnd - $b->spanStart);
    }

    private function reject(Candidate $c, string $reason): void
    {
        $this->rejections[] = ['candidate' => $c, 'reason' => $reason];
    }
}
