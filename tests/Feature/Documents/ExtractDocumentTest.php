<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Services\DocumentSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

/**
 * Phase C smoke tests for POST /api/documents/{id}/extract.
 *
 * Prism::fake() replaces the manager so no real API call is made. The fake
 * doesn't execute tools — it just returns the canned response — so these
 * tests verify route plumbing + session state, not agent loop behaviour.
 * Tool-level behaviour is fully covered in ExtractorToolFactoryTest.
 */
final class ExtractDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    #[Test]
    public function it_runs_extraction_and_persists_an_empty_candidate_list_when_agent_calls_no_tools(): void
    {
        Storage::fake('local');
        // One fake response per chunk; the agent's default chunk size is 5,
        // and the fixture has 12 paragraphs → 3 chunks. Supply extras for safety.
        Prism::fake(array_fill(0, 10, TextResponseFake::make()));

        $upload = $this->postJson('/api/documents', [
            'document' => new UploadedFile(self::FIXTURE, 'sample.docx', null, null, true),
        ]);
        $id = $upload->json('id');

        $extract = $this->postJson("/api/documents/{$id}/extract");

        $extract->assertOk()
            ->assertJsonStructure(['id', 'candidate_count', 'candidates']);
        $this->assertSame($id, $extract->json('id'));
        $this->assertSame(0, $extract->json('candidate_count'));

        // Session got the (empty) candidate set persisted for Phase D pickup.
        $session = new DocumentSession($id);
        $this->assertSame([], $session->getCandidates());
    }

    #[Test]
    public function it_returns_404_for_an_unknown_document(): void
    {
        Prism::fake([TextResponseFake::make()]);

        $this->postJson('/api/documents/no-such-id/extract')->assertNotFound();
    }
}
