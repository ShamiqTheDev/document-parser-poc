<?php

declare(strict_types=1);

namespace Tests\Unit\AI;

use App\Models\Shortcode;
use App\Services\AI\Candidate;
use App\Services\AI\ShortcodeReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ShortcodeReconcilerTest extends TestCase
{
    use RefreshDatabase;

    private function seedDictionary(): void
    {
        foreach (['order_value', 'subcontractor_name', 'project_description'] as $key) {
            Shortcode::create([
                'key' => $key,
                'code' => '{' . $key . '}',
                'type' => 'input',
                'source_version' => '1.0',
                'in_scope' => true,
            ]);
        }
    }

    private function candidate(string $label, string $origin): Candidate
    {
        return new Candidate(
            paragraphId: 'p_001',
            spanStart: 0,
            spanEnd: 5,
            text: 'value',
            proposedLabel: $label,
            labelOrigin: $origin,
            type: 'input',
            confidence: 0.8,
        );
    }

    #[Test]
    public function it_proposes_a_merge_when_a_new_label_is_close_to_an_existing_one(): void
    {
        $this->seedDictionary();

        $result = (new ShortcodeReconciler())->reconcile([
            $this->candidate('order_valu', 'new'),
        ]);

        $this->assertCount(1, $result['merges']);
        $this->assertSame('order_valu', $result['merges'][0]['from']);
        $this->assertSame('order_value', $result['merges'][0]['to']);
        $this->assertGreaterThan(0.7, $result['merges'][0]['confidence']);
    }

    #[Test]
    public function it_proposes_no_merge_when_the_label_is_too_different(): void
    {
        $this->seedDictionary();

        $result = (new ShortcodeReconciler())->reconcile([
            $this->candidate('completely_unrelated_field', 'new'),
        ]);

        $this->assertSame([], $result['merges']);
    }

    #[Test]
    public function it_ignores_existing_labels(): void
    {
        $this->seedDictionary();

        $result = (new ShortcodeReconciler())->reconcile([
            $this->candidate('order_value', 'existing'),
        ]);

        $this->assertSame([], $result['merges']);
    }

    #[Test]
    public function it_returns_the_input_candidates_unchanged(): void
    {
        $this->seedDictionary();

        $candidates = [$this->candidate('new_thing', 'new')];

        $result = (new ShortcodeReconciler())->reconcile($candidates);

        $this->assertSame($candidates, $result['candidates']);
    }
}
