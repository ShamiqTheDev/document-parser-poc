<?php

declare(strict_types=1);

namespace Tests\Feature\EndToEnd;

use App\Models\Shortcode;
use App\Services\AI\Candidate;
use App\Services\DocumentSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\TextResponseFake;
use Tests\TestCase;

/**
 * Phase I: full upload → extract → confirm → emit → preview → PDF loop
 * exercised end-to-end with fake Prism + stub PDF renderer.
 *
 * The extractor's tools aren't invoked by the fake provider, so we seed
 * the candidate list directly to simulate what the agent would produce
 * after running on the fixture. Tool-level behaviour is covered separately
 * in ExtractorToolFactoryTest.
 */
final class FullLoopTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    #[Test]
    public function full_upload_to_pdf_loop_succeeds_on_the_fixture(): void
    {
        Storage::fake('local');
        Prism::fake(array_fill(0, 10, TextResponseFake::make()));

        // Seed the dictionary entries the test cares about.
        Shortcode::create([
            'key' => 'order_ref',
            'code' => '{OrderReference}',
            'type' => 'jit',
            'dataref' => 'project.getOrderNo',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);
        Shortcode::create([
            'key' => 'subcontractor_name',
            'code' => '{SubContractorName}',
            'type' => 'jit',
            'dataref' => 'subcontractor.name',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);
        Shortcode::create([
            'key' => 'order_value',
            'code' => '{OrderPrice}',
            'label' => 'What is the Order Value?',
            'type' => 'money',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        // 1. Upload .docx (Phase A).
        $upload = $this->postJson('/api/documents', [
            'document' => new UploadedFile(self::FIXTURE, 'sample.docx', null, null, true),
        ])->assertCreated();
        $docId = $upload->json('id');

        // 2. Extract (Phase C) — fake returns no tool calls, so candidates is empty.
        //    We seed candidates manually to simulate a successful agent run.
        $this->postJson("/api/documents/{$docId}/extract")->assertOk();

        $session = new DocumentSession($docId);
        $paragraphs = $session->getExtraction()['paragraphs'];

        $seededCandidates = [];
        foreach (
            [
                ['needle' => 'ABC-2026-001', 'label' => 'order_ref', 'type' => 'jit'],
                ['needle' => 'XYZ Services Limited', 'label' => 'subcontractor_name', 'type' => 'jit'],
                ['needle' => '£125,000', 'label' => 'order_value', 'type' => 'money'],
            ] as $target
        ) {
            foreach ($paragraphs as $p) {
                $idx = mb_strpos($p['text'], $target['needle']);
                if ($idx !== false) {
                    $seededCandidates[] = new Candidate(
                        paragraphId: $p['id'],
                        spanStart: $idx,
                        spanEnd: $idx + mb_strlen($target['needle']),
                        text: $target['needle'],
                        proposedLabel: $target['label'],
                        labelOrigin: 'existing',
                        type: $target['type'],
                        confidence: 0.95,
                    );
                    break;
                }
            }
        }
        $session->storeCandidates($seededCandidates);

        // 3. Review (Phase D) — validation + dedupe.
        $candidates = $this->getJson("/api/documents/{$docId}/candidates")->assertOk();
        $this->assertCount(3, $candidates->json('candidates'));

        // 4. Confirm all three.
        $confirmedPayload = array_map(fn ($c) => [
            'label' => $c['proposed_label'],
            'text' => $c['text'],
            'paragraph_id' => $c['paragraph_id'],
            'span_start' => $c['span_start'],
            'span_end' => $c['span_end'],
        ], $candidates->json('candidates'));

        $this->postJson("/api/documents/{$docId}/confirm", ['variables' => $confirmedPayload])
            ->assertOk()
            ->assertJsonPath('confirmed_count', 3);

        // 5. Emit reusable HTML template (Phase E).
        $emit = $this->postJson("/api/documents/{$docId}/emit", ['name' => 'Subcontract Order']);
        $emit->assertCreated();
        $templateId = $emit->json('template_id');
        $html = $emit->json('html_content');

        $this->assertStringContainsString('{OrderReference}', $html);
        $this->assertStringContainsString('{SubContractorName}', $html);
        $this->assertStringContainsString('{OrderPrice}', $html);
        $this->assertStringNotContainsString('ABC-2026-001', $html);

        // 6. Preview (Phase G) — JIT shortcodes resolve via stubs;
        //    user-supplied order_value overrides the dictionary.
        $preview = $this->postJson("/api/templates/{$templateId}/preview", [
            'values' => ['order_value' => '£200,000'],
        ]);
        $preview->assertOk();
        $previewHtml = $preview->json('html');

        $this->assertStringContainsString('ABC-2026-001', $previewHtml);          // jit project.getOrderNo
        $this->assertStringContainsString('XYZ Services Limited', $previewHtml);  // jit subcontractor.name
        $this->assertStringContainsString('£200,000', $previewHtml);              // form-supplied
        $this->assertStringNotContainsString('t-var--unresolved', $previewHtml);

        // 7. PDF (Phase H) — stub renderer, just verifies route plumbing.
        $pdf = $this->postJson("/api/templates/{$templateId}/pdf", [
            'values' => ['order_value' => '£200,000'],
        ]);
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }
}
