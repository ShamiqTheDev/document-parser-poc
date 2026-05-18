<?php

declare(strict_types=1);

namespace Tests\Feature\Templates;

use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase H: PDF endpoint smoke test against the StubPdfRenderer.
 *
 * Browsershot path is exercised manually with a real Chromium install
 * (README documents the steps); this test verifies route + content type.
 */
final class PdfRenderTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_pdf_bytes_for_a_stored_template(): void
    {
        $template = Template::create([
            'name' => 'demo',
            'origin' => 'docx_upload',
            'document_id' => 'doc-1',
            'html_content' => '<p>Hello world</p>',
        ]);

        $response = $this->postJson("/api/templates/{$template->id}/pdf", [
            'values' => [],
        ]);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }
}
