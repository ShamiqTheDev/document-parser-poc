<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * A single proposed dynamic-field span emitted by the Extractor agent.
 *
 * Shape mirrors planning/implementation-plan.md §8.
 *
 * `type` is constrained to the Nexus taxonomy:
 *   input | select | date | money | text | jit
 *
 * `label_origin`:
 *   - 'existing': proposed_label matches a row in the `shortcodes` table
 *   - 'new':      the agent invoked propose_new_shortcode with no existing match
 */
final class Candidate
{
    public function __construct(
        public readonly string $paragraphId,
        public readonly int $spanStart,
        public readonly int $spanEnd,
        public readonly string $text,
        public readonly string $proposedLabel,
        public readonly string $labelOrigin,
        public readonly string $type,
        public readonly float $confidence,
        public readonly ?string $rationale = null,
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'paragraph_id' => $this->paragraphId,
            'span_start' => $this->spanStart,
            'span_end' => $this->spanEnd,
            'text' => $this->text,
            'proposed_label' => $this->proposedLabel,
            'label_origin' => $this->labelOrigin,
            'type' => $this->type,
            'confidence' => $this->confidence,
            'rationale' => $this->rationale,
        ];
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            paragraphId: (string) $data['paragraph_id'],
            spanStart: (int) $data['span_start'],
            spanEnd: (int) $data['span_end'],
            text: (string) $data['text'],
            proposedLabel: (string) $data['proposed_label'],
            labelOrigin: (string) $data['label_origin'],
            type: (string) $data['type'],
            confidence: (float) $data['confidence'],
            rationale: isset($data['rationale']) ? (string) $data['rationale'] : null,
        );
    }
}
