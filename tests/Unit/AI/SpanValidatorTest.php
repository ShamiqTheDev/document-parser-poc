<?php

declare(strict_types=1);

namespace Tests\Unit\AI;

use App\Services\AI\Candidate;
use App\Services\AI\SpanValidator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SpanValidatorTest extends TestCase
{
    private function paragraphs(): array
    {
        return [
            'p_001' => ['id' => 'p_001', 'index' => 1, 'text' => 'Order Reference: ABC-2026-001', 'word_style' => 'Body'],
            'p_002' => ['id' => 'p_002', 'index' => 2, 'text' => 'Order Value: £125,000', 'word_style' => 'Body'],
        ];
    }

    private function candidate(array $overrides = []): Candidate
    {
        return new Candidate(
            paragraphId: $overrides['paragraph_id'] ?? 'p_001',
            spanStart: $overrides['span_start'] ?? 17,
            spanEnd: $overrides['span_end'] ?? 29,
            text: $overrides['text'] ?? 'ABC-2026-001',
            proposedLabel: $overrides['proposed_label'] ?? 'order_ref',
            labelOrigin: $overrides['label_origin'] ?? 'existing',
            type: $overrides['type'] ?? 'jit',
            confidence: $overrides['confidence'] ?? 0.9,
        );
    }

    #[Test]
    public function it_accepts_a_well_formed_candidate(): void
    {
        $result = (new SpanValidator())->validate($this->paragraphs(), [$this->candidate()]);

        $this->assertCount(1, $result);
        $this->assertSame('order_ref', $result[0]->proposedLabel);
    }

    #[Test]
    public function it_rejects_a_malformed_label(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['proposed_label' => 'OrderRef!']),
        ]);

        $this->assertCount(0, $result);
        $this->assertSame('malformed_label', $v->rejections()[0]['reason']);
    }

    #[Test]
    public function it_rejects_an_unknown_paragraph(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['paragraph_id' => 'p_999']),
        ]);

        $this->assertCount(0, $result);
        $this->assertSame('unknown_paragraph', $v->rejections()[0]['reason']);
    }

    #[Test]
    public function it_rejects_when_offsets_do_not_match_the_source_text(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['span_start' => 0, 'span_end' => 5, 'text' => 'Order']),
            $this->candidate(['span_start' => 0, 'span_end' => 12, 'text' => 'NotInThere!!']),
        ]);

        $this->assertCount(1, $result);
        $this->assertSame('Order', $result[0]->text);
    }

    #[Test]
    public function overlap_resolution_higher_confidence_wins(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['proposed_label' => 'short_ref', 'span_start' => 17, 'span_end' => 20, 'text' => 'ABC', 'confidence' => 0.6]),
            $this->candidate(['proposed_label' => 'order_ref', 'confidence' => 0.95]),
        ]);

        $this->assertCount(1, $result);
        $this->assertSame('order_ref', $result[0]->proposedLabel);
    }

    #[Test]
    public function overlap_tie_rejects_both(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['proposed_label' => 'order_ref_a', 'span_start' => 17, 'span_end' => 29, 'text' => 'ABC-2026-001', 'confidence' => 0.8]),
            $this->candidate(['proposed_label' => 'order_ref_b', 'span_start' => 17, 'span_end' => 29, 'text' => 'ABC-2026-001', 'confidence' => 0.8]),
        ]);

        $this->assertCount(0, $result);
        $this->assertCount(2, $v->rejections());
    }

    #[Test]
    public function it_keeps_non_overlapping_spans_in_the_same_paragraph(): void
    {
        $v = new SpanValidator();
        $result = $v->validate($this->paragraphs(), [
            $this->candidate(['proposed_label' => 'order_ref', 'span_start' => 17, 'span_end' => 29, 'text' => 'ABC-2026-001']),
            $this->candidate(['proposed_label' => 'order_value', 'paragraph_id' => 'p_002', 'span_start' => 13, 'span_end' => 21, 'text' => '£125,000', 'type' => 'money']),
        ]);

        $this->assertCount(2, $result);
    }
}
