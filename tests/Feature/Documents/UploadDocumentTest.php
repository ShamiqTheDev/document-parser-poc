<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UploadDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    #[Test]
    public function it_accepts_a_docx_upload_and_returns_extraction_summary(): void
    {
        Storage::fake('local');

        $file = new UploadedFile(
            self::FIXTURE,
            'sample-subcontract-order.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $response = $this->postJson('/api/documents', ['document' => $file]);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'path',
                'paragraph_count',
                'outline' => ['headings', 'doc_type_hint'],
            ])
            ->assertJsonPath('outline.doc_type_hint', 'SUBCONTRACT ORDER');

        $this->assertGreaterThan(5, $response->json('paragraph_count'));
        Storage::disk('local')->assertExists($response->json('path'));
    }

    #[Test]
    public function it_rejects_non_docx_uploads(): void
    {
        Storage::fake('local');

        $bogus = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $response = $this->postJson('/api/documents', ['document' => $bogus]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    #[Test]
    public function it_rejects_missing_document_field(): void
    {
        $response = $this->postJson('/api/documents', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }
}
