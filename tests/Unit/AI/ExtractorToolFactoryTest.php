<?php

declare(strict_types=1);

namespace Tests\Unit\AI;

use App\Models\Shortcode;
use App\Services\AI\CandidateCollector;
use App\Services\AI\Tools\ExtractorToolFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\ValueObjects\ToolError;
use Tests\TestCase;

final class ExtractorToolFactoryTest extends TestCase
{
    use RefreshDatabase;

    private CandidateCollector $collector;
    private ExtractorToolFactory $factory;

    /** @var array<string, array{id:string,index:int,text:string,word_style:?string}> */
    private array $paragraphs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paragraphs = [
            'p_000' => ['id' => 'p_000', 'index' => 0, 'text' => 'SUBCONTRACT ORDER', 'word_style' => 'Heading 1'],
            'p_001' => ['id' => 'p_001', 'index' => 1, 'text' => 'Order Reference: ABC-2026-001', 'word_style' => 'Body'],
            'p_002' => ['id' => 'p_002', 'index' => 2, 'text' => 'Order Value: £125,000', 'word_style' => 'Body'],
        ];

        $this->collector = new CandidateCollector();
        $this->factory = new ExtractorToolFactory($this->collector, $this->paragraphs);
    }

    /** @param array<string,mixed> $args */
    private function callTool(\Prism\Prism\Tool $tool, array $args): string
    {
        // Variadic splat with named keys → named-argument call.
        $result = $tool->handle(...$args);
        if ($result instanceof ToolError) {
            $this->fail("Tool returned ToolError: " . $result->message);
        }
        return (string) $result;
    }

    #[Test]
    public function lookup_shortcode_finds_an_existing_dictionary_entry(): void
    {
        Shortcode::create([
            'key' => 'order_value',
            'code' => '{OrderPrice}',
            'label' => 'What is the Order Value?',
            'type' => 'money',
            'dataref' => 'transaction.order_price',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        $tool = $this->factory->tools()[0]; // lookup_shortcode

        $result = $this->callTool($tool, ['concept' => 'the order value']);

        $payload = json_decode($result, true);
        $this->assertSame('order_value', $payload['key']);
        $this->assertSame('money', $payload['type']);
    }

    #[Test]
    public function lookup_shortcode_returns_no_match_when_nothing_found(): void
    {
        $tool = $this->factory->tools()[0];

        $result = $this->callTool($tool, ['concept' => 'something exotic']);

        $this->assertSame('no match', $result);
    }

    #[Test]
    public function lookup_shortcode_ignores_out_of_scope_rows(): void
    {
        Shortcode::create([
            'key' => 'hidden_thing',
            'code' => '{HiddenThing}',
            'label' => 'a hidden thing',
            'type' => 'hidden',
            'source_version' => '1.0',
            'in_scope' => false,
        ]);

        $tool = $this->factory->tools()[0];

        $this->assertSame('no match', $this->callTool($tool, ['concept' => 'a hidden thing']));
    }

    #[Test]
    public function propose_new_shortcode_records_a_candidate_with_correct_offsets(): void
    {
        $tool = $this->factory->tools()[1]; // propose_new_shortcode

        $result = $this->callTool($tool, [
            'paragraph_id' => 'p_001',
            'text' => 'ABC-2026-001',
            'proposed_label' => 'order_ref',
            'label_origin' => 'existing',
            'type' => 'jit',
            'confidence' => 0.92,
            'rationale' => 'order reference number',
        ]);

        $this->assertSame('recorded', $result);

        $candidates = $this->collector->all();
        $this->assertCount(1, $candidates);
        $c = $candidates[0];

        $this->assertSame('p_001', $c->paragraphId);
        $this->assertSame('ABC-2026-001', $c->text);
        $this->assertSame(17, $c->spanStart);
        $this->assertSame(29, $c->spanEnd);
        $this->assertSame('order_ref', $c->proposedLabel);
        $this->assertSame('existing', $c->labelOrigin);
        $this->assertSame('jit', $c->type);
        $this->assertEqualsWithDelta(0.92, $c->confidence, 0.0001);
        $this->assertSame('order reference number', $c->rationale);
    }

    #[Test]
    public function propose_new_shortcode_rejects_unknown_paragraph_id(): void
    {
        $tool = $this->factory->tools()[1];

        $result = $this->callTool($tool, [
            'paragraph_id' => 'p_999',
            'text' => 'foo',
            'proposed_label' => 'foo',
            'label_origin' => 'new',
            'type' => 'input',
            'confidence' => 0.5,
        ]);

        $this->assertStringStartsWith('error: unknown paragraph_id', $result);
        $this->assertCount(0, $this->collector->all());
    }

    #[Test]
    public function propose_new_shortcode_rejects_text_not_in_paragraph(): void
    {
        $tool = $this->factory->tools()[1];

        $result = $this->callTool($tool, [
            'paragraph_id' => 'p_001',
            'text' => 'this is not in there',
            'proposed_label' => 'foo',
            'label_origin' => 'new',
            'type' => 'input',
            'confidence' => 0.5,
        ]);

        $this->assertStringStartsWith('error: text', $result);
        $this->assertCount(0, $this->collector->all());
    }

    #[Test]
    public function get_paragraph_returns_known_paragraphs(): void
    {
        $tool = $this->factory->tools()[2]; // get_paragraph

        $result = $this->callTool($tool, ['paragraph_id' => 'p_001']);

        $payload = json_decode($result, true);
        $this->assertSame('p_001', $payload['id']);
        $this->assertSame('Order Reference: ABC-2026-001', $payload['text']);
        $this->assertSame('Body', $payload['word_style']);
    }

    #[Test]
    public function get_paragraph_returns_not_found_for_unknown_ids(): void
    {
        $tool = $this->factory->tools()[2];

        $this->assertSame('not found', $this->callTool($tool, ['paragraph_id' => 'p_999']));
    }
}
