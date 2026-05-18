<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Shortcode;

/**
 * Phase D stage 4: similarity-match "new" labels against the dictionary
 * and propose merges into existing keys.
 *
 * Pure PHP implementation (Levenshtein + label substring). Escalation to
 * an LLM for ambiguous cases is future work — see implementation-plan.md §5.
 */
final class ShortcodeReconciler
{
    /**
     * Threshold for `1 - levenshtein/max_len` similarity. Above this we flag
     * the merge proposal; the UI surfaces it for human confirmation.
     */
    private const SIMILARITY_THRESHOLD = 0.7;

    /**
     * @param list<Candidate> $candidates
     * @return array{
     *   candidates: list<Candidate>,
     *   merges: list<array{from:string,to:string,confidence:float}>
     * }
     */
    public function reconcile(array $candidates): array
    {
        $newLabels = $this->collectNewLabels($candidates);
        if ($newLabels === []) {
            return ['candidates' => $candidates, 'merges' => []];
        }

        $dictionaryKeys = Shortcode::query()
            ->where('in_scope', true)
            ->pluck('key')
            ->all();

        $merges = [];
        foreach ($newLabels as $new) {
            $best = $this->bestMatch($new, $dictionaryKeys);
            if ($best === null) {
                continue;
            }
            $merges[] = [
                'from' => $new,
                'to' => $best['key'],
                'confidence' => $best['score'],
            ];
        }

        return ['candidates' => $candidates, 'merges' => $merges];
    }

    /**
     * @param list<Candidate> $candidates
     * @return list<string>
     */
    private function collectNewLabels(array $candidates): array
    {
        $labels = [];
        foreach ($candidates as $c) {
            if ($c->labelOrigin === 'new') {
                $labels[$c->proposedLabel] = true;
            }
        }
        return array_keys($labels);
    }

    /**
     * @param list<string> $keys
     * @return array{key:string,score:float}|null
     */
    private function bestMatch(string $label, array $keys): ?array
    {
        $bestKey = null;
        $bestScore = 0.0;

        foreach ($keys as $key) {
            $score = $this->similarity($label, $key);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestKey = $key;
            }
        }

        if ($bestKey === null || $bestScore < self::SIMILARITY_THRESHOLD) {
            return null;
        }
        return ['key' => $bestKey, 'score' => $bestScore];
    }

    private function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }
        $maxLen = max(strlen($a), strlen($b));
        if ($maxLen === 0) {
            return 0.0;
        }
        $distance = levenshtein($a, $b);
        return 1.0 - ($distance / $maxLen);
    }
}
