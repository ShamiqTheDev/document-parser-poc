<?php

declare(strict_types=1);

namespace App\Services\AI\Tools;

use App\Models\Shortcode;
use App\Services\AI\Candidate;
use App\Services\AI\CandidateCollector;
use Prism\Prism\Tool;

/**
 * Builds the Prism Tool instances the Extractor agent calls.
 *
 * Per planning/implementation-plan.md §5:
 *   - lookup_shortcode      → search the imported dictionary
 *   - propose_new_shortcode → record a candidate (new label, agent commits)
 *   - get_paragraph         → fetch any paragraph by id for cross-reference
 *
 * Tools write into a shared CandidateCollector — Prism's Tool API returns
 * text back into the model's context, so structured candidate data has to
 * round-trip through a side channel.
 */
final class ExtractorToolFactory
{
    /**
     * @param array<string, array{id:string,index:int,text:string,word_style:?string}> $paragraphsById
     */
    public function __construct(
        private readonly CandidateCollector $collector,
        private readonly array $paragraphsById,
    ) {}

    /** @return list<Tool> */
    public function tools(): array
    {
        return [
            $this->lookupShortcode(),
            $this->proposeNewShortcode(),
            $this->getParagraph(),
        ];
    }

    private function lookupShortcode(): Tool
    {
        return (new Tool())
            ->as('lookup_shortcode')
            ->for(
                'Search the canonical shortcode dictionary for an existing shortcode '
                . 'matching a concept phrase (e.g. "the order value", "contractor name"). '
                . 'Returns the matching shortcode key + metadata if found, or "no match".'
            )
            ->withStringParameter('concept', 'Natural-language phrase describing the dynamic field, e.g. "the main contractor name".')
            ->using(function (string $concept): string {
                $needle = $this->normalize($concept);

                $match = Shortcode::where('in_scope', true)
                    ->where(function ($q) use ($needle) {
                        $q->where('label', 'like', "%{$needle}%")
                          ->orWhere('key', 'like', '%' . str_replace(' ', '_', $needle) . '%');
                    })
                    ->orderBy('key')
                    ->first();

                if ($match === null) {
                    return 'no match';
                }

                return json_encode([
                    'key' => $match->key,
                    'code' => $match->code,
                    'label' => $match->label,
                    'type' => $match->type,
                    'dataref' => $match->dataref,
                ], JSON_THROW_ON_ERROR);
            });
    }

    private function proposeNewShortcode(): Tool
    {
        return (new Tool())
            ->as('propose_new_shortcode')
            ->for(
                'Record a candidate dynamic field for human review. Call this once per dynamic span '
                . 'you identify in the document. If lookup_shortcode returned a match, set '
                . 'label_origin=existing and use that key; otherwise set label_origin=new and propose '
                . 'a fresh snake_case key.'
            )
            ->withStringParameter('paragraph_id', 'Id of the paragraph containing the span, e.g. "p_003".')
            ->withStringParameter('text', 'The exact substring from the paragraph (must match verbatim).')
            ->withStringParameter('proposed_label', 'snake_case shortcode key (existing or new).')
            ->withEnumParameter('label_origin', 'Whether proposed_label matches an existing dictionary row.', ['existing', 'new'])
            ->withEnumParameter('type', 'Nexus shortcode type.', ['input', 'select', 'date', 'money', 'text', 'jit'])
            ->withNumberParameter('confidence', 'Confidence 0.0–1.0.')
            ->withStringParameter('rationale', 'Brief one-line reason — what makes this dynamic.', required: false)
            ->using(function (
                string $paragraph_id,
                string $text,
                string $proposed_label,
                string $label_origin,
                string $type,
                float $confidence,
                ?string $rationale = null,
            ): string {
                if (! isset($this->paragraphsById[$paragraph_id])) {
                    return "error: unknown paragraph_id '{$paragraph_id}'";
                }

                $paragraph = $this->paragraphsById[$paragraph_id]['text'];
                $offset = mb_strpos($paragraph, $text);
                if ($offset === false) {
                    return "error: text '{$text}' not found in paragraph '{$paragraph_id}'";
                }

                $this->collector->add(new Candidate(
                    paragraphId: $paragraph_id,
                    spanStart: $offset,
                    spanEnd: $offset + mb_strlen($text),
                    text: $text,
                    proposedLabel: $proposed_label,
                    labelOrigin: $label_origin,
                    type: $type,
                    confidence: $confidence,
                    rationale: $rationale,
                ));

                return 'recorded';
            });
    }

    private function getParagraph(): Tool
    {
        return (new Tool())
            ->as('get_paragraph')
            ->for(
                'Fetch a specific paragraph by id when you need surrounding context. '
                . 'Returns the paragraph text and its Word style name, or "not found".'
            )
            ->withStringParameter('paragraph_id', 'Id of the paragraph, e.g. "p_007".')
            ->using(function (string $paragraph_id): string {
                if (! isset($this->paragraphsById[$paragraph_id])) {
                    return 'not found';
                }
                $p = $this->paragraphsById[$paragraph_id];
                return json_encode([
                    'id' => $p['id'],
                    'text' => $p['text'],
                    'word_style' => $p['word_style'] ?? null,
                ], JSON_THROW_ON_ERROR);
            });
    }

    private function normalize(string $concept): string
    {
        $concept = strtolower(trim($concept));
        $concept = preg_replace('/^(the|a|an)\s+/', '', $concept) ?? $concept;
        return $concept;
    }
}
