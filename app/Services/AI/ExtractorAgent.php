<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\Shortcode;
use App\Services\AI\Tools\ExtractorToolFactory;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;

/**
 * Orchestrates Phase C extraction.
 *
 * Per planning/implementation-plan.md §5:
 *   - Per-paragraph batched extraction (chunk size configurable)
 *   - Tool-first: agent uses lookup_shortcode / propose_new_shortcode / get_paragraph
 *   - Multi-model routing: Haiku 4.5 first pass (Sonnet escalation is future work)
 *   - Output: list<Candidate>
 *
 * The agent never produces final markup; it only proposes candidates.
 * PHP validation (Phase D — SpanValidator) is the next stage.
 */
final class ExtractorAgent
{
    public function __construct(
        private readonly string $model = 'claude-haiku-4-5',
        private readonly int $chunkSize = 5,
        private readonly int $maxSteps = 30,
    ) {}

    /**
     * @param list<array{id:string,index:int,text:string,word_style:?string}> $paragraphs
     * @param array{headings:list<string>,doc_type_hint:?string} $outline
     * @return list<Candidate>
     */
    public function extract(array $paragraphs, array $outline): array
    {
        $paragraphsById = [];
        foreach ($paragraphs as $p) {
            $paragraphsById[$p['id']] = $p;
        }

        $collector = new CandidateCollector();
        $tools = (new ExtractorToolFactory($collector, $paragraphsById))->tools();
        $dictionarySummary = $this->dictionarySummary();

        foreach (array_chunk($paragraphs, $this->chunkSize) as $chunk) {
            $this->runChunk($chunk, $outline, $dictionarySummary, $tools);
        }

        return $collector->all();
    }

    /**
     * @param list<array{id:string,index:int,text:string,word_style:?string}> $chunk
     * @param array{headings:list<string>,doc_type_hint:?string} $outline
     * @param list<string> $dictionarySummary
     * @param list<\Prism\Prism\Tool> $tools
     */
    private function runChunk(array $chunk, array $outline, array $dictionarySummary, array $tools): void
    {
        Prism::text()
            ->using(Provider::Anthropic, $this->model)
            ->withSystemPrompt($this->systemPrompt($outline, $dictionarySummary))
            ->withPrompt($this->userPrompt($chunk))
            ->withTools($tools)
            ->withMaxSteps($this->maxSteps)
            ->asText();
    }

    /**
     * @param array{headings:list<string>,doc_type_hint:?string} $outline
     * @param list<string> $dictionarySummary
     */
    private function systemPrompt(array $outline, array $dictionarySummary): string
    {
        $headings = implode("\n  - ", $outline['headings']);
        $docHint = $outline['doc_type_hint'] ?? '(unknown)';
        $dictPreview = implode(', ', array_slice($dictionarySummary, 0, 80));

        return <<<PROMPT
You are extracting dynamic-field candidates from a customer-supplied document
that we are turning into a reusable template.

Document outline:
  doc_type_hint: {$docHint}
  headings:
  - {$headings}

Existing shortcode dictionary (sample of ~80 keys):
  {$dictPreview}

For each dynamic span you identify (a name, date, monetary value, party,
reference number, project description, etc.):
  1. Call lookup_shortcode with a natural-language concept phrase.
  2. If found, call propose_new_shortcode with label_origin="existing" and
     the matched key. Otherwise use label_origin="new" with a fresh snake_case key.
  3. The `text` field MUST be a verbatim substring of the paragraph; do not
     paraphrase or change punctuation.
  4. Choose `type` from the Nexus taxonomy: input, select, date, money, text, jit.
     - jit for fields autofillable from platform models (party names, addresses,
       references, dates that the system generates).
     - input/text for free-form values.
     - select for enumerated values, date for dates, money for currency.
  5. Skip headings, signature lines, generic boilerplate, page numbers.

Make one propose_new_shortcode call per distinct span. Do not call it twice
for the same exact text within the same paragraph.
PROMPT;
    }

    /**
     * @param list<array{id:string,index:int,text:string,word_style:?string}> $chunk
     */
    private function userPrompt(array $chunk): string
    {
        $lines = [];
        foreach ($chunk as $p) {
            $lines[] = "[{$p['id']}] {$p['text']}";
        }
        return "Paragraphs to review:\n\n" . implode("\n", $lines);
    }

    /** @return list<string> */
    private function dictionarySummary(): array
    {
        return Shortcode::query()
            ->where('in_scope', true)
            ->orderBy('key')
            ->limit(120)
            ->pluck('key')
            ->all();
    }
}
