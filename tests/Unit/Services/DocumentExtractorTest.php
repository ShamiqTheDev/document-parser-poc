<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\DocumentExtractor;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DocumentExtractorTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../Fixtures/sample-subcontract-order.docx';

    #[Test]
    public function it_extracts_paragraphs_from_the_fixture_docx(): void
    {
        $result = (new DocumentExtractor())->extract(self::FIXTURE);

        $this->assertNotEmpty($result['paragraphs']);
        $this->assertSame('p_000', $result['paragraphs'][0]['id']);

        $texts = array_column($result['paragraphs'], 'text');
        $this->assertContains('SUBCONTRACT ORDER', $texts);
        $this->assertContains('Order Reference: ABC-2026-001', $texts);
        $this->assertContains('Project: Skyline Tower Development', $texts);
        $this->assertContains('Main Contractor: ABC Construction Ltd', $texts);
        $this->assertContains('Subcontractor: XYZ Services Limited', $texts);
        $this->assertContains('Order Value: £125,000', $texts);
        $this->assertContains('Retention: 5%', $texts);
        $this->assertContains('Completion Date: 30 September 2026', $texts);
    }

    #[Test]
    public function it_identifies_the_title_as_a_heading(): void
    {
        $result = (new DocumentExtractor())->extract(self::FIXTURE);

        $this->assertContains('SUBCONTRACT ORDER', $result['outline']['headings']);
        $this->assertSame('SUBCONTRACT ORDER', $result['outline']['doc_type_hint']);
    }

    #[Test]
    public function it_emits_an_html_scaffold_with_paragraph_ids(): void
    {
        $result = (new DocumentExtractor())->extract(self::FIXTURE);

        $this->assertStringContainsString('<section class="t-doc">', $result['html_scaffold']);
        $this->assertStringContainsString('data-pid="p_000"', $result['html_scaffold']);
        $this->assertStringContainsString('<h1 class="t-h1"', $result['html_scaffold']);
        $this->assertStringContainsString('SUBCONTRACT ORDER', $result['html_scaffold']);
    }

    #[Test]
    public function it_assigns_zero_padded_sequential_ids(): void
    {
        $result = (new DocumentExtractor())->extract(self::FIXTURE);

        foreach ($result['paragraphs'] as $i => $paragraph) {
            $this->assertSame(
                sprintf('p_%03d', $i),
                $paragraph['id'],
                "Paragraph at index {$i} has unexpected id"
            );
            $this->assertSame($i, $paragraph['index']);
        }
    }

    #[Test]
    public function it_throws_when_the_file_is_missing(): void
    {
        $this->expectException(\RuntimeException::class);
        (new DocumentExtractor())->extract('/nonexistent/path.docx');
    }
}
