<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Models\Shortcode;
use App\Models\Template;
use App\Services\DocumentSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase E end-to-end: upload → confirm → emit → assert template HTML + persistence.
 */
final class EmitTemplateTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    private function uploadFixture(): string
    {
        Storage::fake('local');
        return $this->postJson('/api/documents', [
            'document' => new UploadedFile(self::FIXTURE, 'sample.docx', null, null, true),
        ])->json('id');
    }

    /** @return array{paragraph_id:string,span_start:int} */
    private function locate(string $documentId, string $needle): array
    {
        $extraction = (new DocumentSession($documentId))->getExtraction();
        foreach ($extraction['paragraphs'] as $p) {
            $idx = mb_strpos($p['text'], $needle);
            if ($idx !== false) {
                return ['paragraph_id' => $p['id'], 'span_start' => $idx];
            }
        }
        $this->fail("Needle not found: {$needle}");
    }

    private function seedDictionary(): void
    {
        Shortcode::create([
            'key' => 'order_ref',
            'code' => '{OrderReference}',
            'type' => 'jit',
            'dataref' => 'project.getOrderNo',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);
    }

    #[Test]
    public function it_emits_a_template_with_inlined_shortcode_tokens_and_persists_fields(): void
    {
        $this->seedDictionary();

        $id = $this->uploadFixture();
        $loc = $this->locate($id, 'ABC-2026-001');

        $this->postJson("/api/documents/{$id}/confirm", [
            'variables' => [[
                'label' => 'order_ref',
                'text' => 'ABC-2026-001',
                'paragraph_id' => $loc['paragraph_id'],
                'span_start' => $loc['span_start'],
                'span_end' => $loc['span_start'] + 12,
            ]],
        ])->assertOk();

        $emit = $this->postJson("/api/documents/{$id}/emit", ['name' => 'Subcontract Order']);

        $emit->assertCreated()
            ->assertJsonStructure(['template_id', 'name', 'html_content']);

        $html = $emit->json('html_content');
        $this->assertStringContainsString('<span class="t-var">{OrderReference}</span>', $html);
        $this->assertStringNotContainsString('ABC-2026-001', $html);
        $this->assertStringContainsString('Order Reference:', $html);

        $templateId = $emit->json('template_id');
        $stored = Template::with('versions.fields')->find($templateId);
        $this->assertSame('docx_upload', $stored->origin);
        $this->assertSame($id, $stored->document_id);
        $this->assertCount(1, $stored->versions);
        $this->assertCount(1, $stored->versions->first()->fields);
        $this->assertSame('order_ref', $stored->versions->first()->fields->first()->shortcode_key);
    }

    #[Test]
    public function it_falls_back_to_double_brace_token_for_unknown_labels(): void
    {
        $id = $this->uploadFixture();
        $loc = $this->locate($id, 'ABC-2026-001');

        $this->postJson("/api/documents/{$id}/confirm", [
            'variables' => [[
                'label' => 'totally_new_label',
                'text' => 'ABC-2026-001',
                'paragraph_id' => $loc['paragraph_id'],
                'span_start' => $loc['span_start'],
                'span_end' => $loc['span_start'] + 12,
            ]],
        ])->assertOk();

        $html = $this->postJson("/api/documents/{$id}/emit")->json('html_content');

        $this->assertStringContainsString('{{totally_new_label}}', $html);
    }

    #[Test]
    public function emit_requires_at_least_one_confirmed_variable(): void
    {
        $id = $this->uploadFixture();

        $this->postJson("/api/documents/{$id}/emit")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No confirmed variables — call POST /confirm first');
    }

    #[Test]
    public function show_endpoint_returns_template_metadata(): void
    {
        $id = $this->uploadFixture();
        $loc = $this->locate($id, 'ABC-2026-001');

        $this->postJson("/api/documents/{$id}/confirm", [
            'variables' => [[
                'label' => 'order_ref',
                'text' => 'ABC-2026-001',
                'paragraph_id' => $loc['paragraph_id'],
                'span_start' => $loc['span_start'],
                'span_end' => $loc['span_start'] + 12,
            ]],
        ])->assertOk();

        $templateId = $this->postJson("/api/documents/{$id}/emit")->json('template_id');

        $this->getJson("/api/templates/{$templateId}")
            ->assertOk()
            ->assertJsonPath('document_id', $id)
            ->assertJsonPath('origin', 'docx_upload')
            ->assertJsonPath('fields.0', 'order_ref');
    }
}
