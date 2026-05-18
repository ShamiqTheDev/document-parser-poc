<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Services\AI\Candidate;
use App\Services\DocumentSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase D end-to-end review-state flow:
 *   upload → seed candidates directly (bypassing Prism) →
 *   GET /candidates → POST /confirm → GET /confirmed
 */
final class ReviewFlowTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    private function uploadFixture(): string
    {
        Storage::fake('local');
        $response = $this->postJson('/api/documents', [
            'document' => new UploadedFile(self::FIXTURE, 'sample.docx', null, null, true),
        ]);
        return $response->json('id');
    }

    private function seedCandidates(string $id, array $candidates): void
    {
        $session = new DocumentSession($id);
        $session->storeCandidates(array_map(fn (array $c) => Candidate::fromArray($c), $candidates));
    }

    #[Test]
    public function get_candidates_validates_dedupes_and_returns_them(): void
    {
        $id = $this->uploadFixture();
        $session = new DocumentSession($id);
        $extraction = $session->getExtraction();

        // Find the paragraph that contains "ABC-2026-001" so we can build a real-offset candidate.
        $targetParagraph = null;
        foreach ($extraction['paragraphs'] as $p) {
            if (str_contains($p['text'], 'ABC-2026-001')) {
                $targetParagraph = $p;
                break;
            }
        }
        $this->assertNotNull($targetParagraph);
        $offset = mb_strpos($targetParagraph['text'], 'ABC-2026-001');

        $this->seedCandidates($id, [
            [
                'paragraph_id' => $targetParagraph['id'],
                'span_start' => $offset,
                'span_end' => $offset + 12,
                'text' => 'ABC-2026-001',
                'proposed_label' => 'order_ref',
                'label_origin' => 'existing',
                'type' => 'jit',
                'confidence' => 0.9,
            ],
            // Invalid: bad label.
            [
                'paragraph_id' => $targetParagraph['id'],
                'span_start' => 0,
                'span_end' => 5,
                'text' => 'Order',
                'proposed_label' => 'BadLabel!',
                'label_origin' => 'new',
                'type' => 'input',
                'confidence' => 0.5,
            ],
        ]);

        $response = $this->getJson("/api/documents/{$id}/candidates");

        $response->assertOk()
            ->assertJsonStructure(['id', 'candidates', 'merges', 'rejections']);

        $this->assertCount(1, $response->json('candidates'));
        $this->assertSame('order_ref', $response->json('candidates.0.proposed_label'));
        $this->assertCount(1, $response->json('rejections'));
        $this->assertSame('malformed_label', $response->json('rejections.0.reason'));
    }

    #[Test]
    public function post_confirm_persists_the_users_selections(): void
    {
        $id = $this->uploadFixture();

        $response = $this->postJson("/api/documents/{$id}/confirm", [
            'variables' => [
                [
                    'label' => 'order_ref',
                    'text' => 'ABC-2026-001',
                    'paragraph_id' => 'p_001',
                    'span_start' => 17,
                    'span_end' => 29,
                ],
            ],
        ]);

        $response->assertOk()->assertJsonPath('confirmed_count', 1);

        $confirmed = $this->getJson("/api/documents/{$id}/confirmed");
        $confirmed->assertOk();
        $this->assertSame('order_ref', $confirmed->json('variables.0.label'));
    }

    #[Test]
    public function post_confirm_rejects_a_malformed_label(): void
    {
        $id = $this->uploadFixture();

        $this->postJson("/api/documents/{$id}/confirm", [
            'variables' => [
                ['label' => 'Bad!', 'text' => 'x', 'paragraph_id' => 'p', 'span_start' => 0, 'span_end' => 1],
            ],
        ])->assertUnprocessable();
    }

    #[Test]
    public function review_endpoints_404_for_unknown_documents(): void
    {
        $this->getJson('/api/documents/no-such/candidates')->assertNotFound();
        $this->postJson('/api/documents/no-such/confirm', ['variables' => []])->assertNotFound();
        $this->getJson('/api/documents/no-such/confirmed')->assertNotFound();
    }
}
