<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\AbstractElement;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;

/**
 * Extracts paragraphs, Word style names, and a structural HTML scaffold
 * from a .docx file. Output is the input to the Extractor agent (Phase C)
 * and the seed for the reusable HTML template (Phase E).
 *
 * Phase A of planning/implementation-plan.md.
 */
final class DocumentExtractor
{
    /**
     * @return array{
     *   paragraphs: list<array{id: string, index: int, text: string, word_style: ?string}>,
     *   html_scaffold: string,
     *   outline: array{headings: list<string>, doc_type_hint: ?string}
     * }
     */
    public function extract(string $path): array
    {
        if (! is_readable($path)) {
            throw new \RuntimeException("Document not readable: {$path}");
        }

        $reader = IOFactory::createReader('Word2007');
        $word = $reader->load($path);

        $paragraphs = [];
        $headings = [];
        $htmlParts = [];
        $index = 0;

        foreach ($word->getSections() as $section) {
            $this->walk($section, $paragraphs, $headings, $htmlParts, $index);
        }

        $htmlScaffold = '<section class="t-doc">' . "\n"
            . implode("\n", $htmlParts) . "\n"
            . '</section>';

        return [
            'paragraphs' => $paragraphs,
            'html_scaffold' => $htmlScaffold,
            'outline' => [
                'headings' => $headings,
                'doc_type_hint' => $headings[0] ?? null,
            ],
        ];
    }

    /**
     * @param list<array{id: string, index: int, text: string, word_style: ?string}> $paragraphs
     * @param list<string> $headings
     * @param list<string> $htmlParts
     */
    private function walk(
        AbstractContainer $container,
        array &$paragraphs,
        array &$headings,
        array &$htmlParts,
        int &$index,
    ): void {
        foreach ($container->getElements() as $element) {
            if ($element instanceof Title) {
                $text = trim($this->collectText($element));
                if ($text === '') {
                    continue;
                }
                $id = $this->paragraphId($index);
                $depth = $element->getDepth();
                $paragraphs[] = [
                    'id' => $id,
                    'index' => $index,
                    'text' => $text,
                    'word_style' => "Heading {$depth}",
                ];
                $headings[] = $text;
                $htmlParts[] = sprintf(
                    '  <h%d class="t-h%d" data-pid="%s">%s</h%d>',
                    $depth, $depth, $id, e($text), $depth
                );
                $index++;
                continue;
            }

            if ($element instanceof Text || $element instanceof TextRun) {
                $text = trim($this->collectText($element));
                if ($text === '') {
                    continue;
                }
                $id = $this->paragraphId($index);
                $paragraphs[] = [
                    'id' => $id,
                    'index' => $index,
                    'text' => $text,
                    'word_style' => $this->resolveParagraphStyle($element),
                ];
                $htmlParts[] = sprintf(
                    '  <p class="t-body" data-pid="%s">%s</p>',
                    $id, e($text)
                );
                $index++;
                continue;
            }

            if ($element instanceof Table) {
                // POC: flatten table cells to paragraphs; full table support is post-POC.
                foreach ($element->getRows() as $row) {
                    foreach ($row->getCells() as $cell) {
                        $this->walk($cell, $paragraphs, $headings, $htmlParts, $index);
                    }
                }
                continue;
            }

            if ($element instanceof AbstractContainer) {
                $this->walk($element, $paragraphs, $headings, $htmlParts, $index);
            }
        }
    }

    private function collectText(AbstractElement $element): string
    {
        if ($element instanceof Title) {
            $raw = $element->getText();

            return $raw instanceof TextRun
                ? $this->collectText($raw)
                : (string) $raw;
        }
        if ($element instanceof Text) {
            return (string) $element->getText();
        }
        if ($element instanceof TextRun) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                if (method_exists($child, 'getText')) {
                    $parts[] = (string) $child->getText();
                }
            }
            return implode('', $parts);
        }
        return '';
    }

    private function resolveParagraphStyle(AbstractElement $element): ?string
    {
        if (! method_exists($element, 'getParagraphStyle')) {
            return null;
        }
        $style = $element->getParagraphStyle();
        if (is_string($style) && $style !== '') {
            return $style;
        }
        if (is_object($style) && method_exists($style, 'getStyleName')) {
            $name = $style->getStyleName();
            return $name !== null && $name !== '' ? $name : null;
        }
        return null;
    }

    private function paragraphId(int $index): string
    {
        return 'p_' . str_pad((string) $index, 3, '0', STR_PAD_LEFT);
    }
}
