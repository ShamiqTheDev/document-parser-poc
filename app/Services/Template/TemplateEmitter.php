<?php

declare(strict_types=1);

namespace App\Services\Template;

use App\Models\Shortcode;
use App\Models\Template;
use App\Models\TemplateField;
use App\Models\TemplateVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase E: emits a reusable HTML template from confirmed variables + a
 * paragraph-level HTML scaffold (Phase A output).
 *
 * Persists:
 *   - Template      (origin=docx_upload, html_content=<final HTML>)
 *   - TemplateVersion (version='1.0' for first emission of this document)
 *   - TemplateField rows in confirmed order
 *
 * Tokens:
 *   - When the variable's `label` matches an in-scope Shortcode row, the
 *     emitter uses that row's `code` (e.g. {OrderReference}).
 *   - Otherwise it falls back to `{{snake_case_label}}` so the template
 *     is still renderable later (Phase G handles both forms).
 */
final class TemplateEmitter
{
    /**
     * @param list<array{label:string,text:string,paragraph_id:string,span_start:int,span_end:int}> $confirmed
     */
    public function emit(string $documentId, string $name, string $htmlScaffold, array $confirmed): Template
    {
        $tokenized = $this->tokenize($htmlScaffold, $confirmed);

        return DB::transaction(function () use ($documentId, $name, $tokenized, $confirmed) {
            $template = Template::updateOrCreate(
                ['document_id' => $documentId],
                [
                    'name' => $this->uniqueName($name, $documentId),
                    'html_content' => $tokenized,
                    'origin' => 'docx_upload',
                ],
            );

            $version = TemplateVersion::updateOrCreate(
                ['template_id' => $template->id, 'version' => '1.0'],
            );

            // Replace field bindings.
            TemplateField::where('template_version_id', $version->id)->delete();

            $orderedKeys = $this->dedupeLabelsPreservingOrder($confirmed);
            foreach ($orderedKeys as $i => $label) {
                TemplateField::create([
                    'template_version_id' => $version->id,
                    'shortcode_key' => $label,
                    'group_index' => 0,
                    'order_in_group' => $i,
                ]);
            }

            return $template->refresh();
        });
    }

    /**
     * Replace each confirmed span with a shortcode token wrapped in
     * <span class="t-var">…</span> inside the HTML scaffold.
     *
     * Implementation: rebuild paragraph-by-paragraph from data-pid attributes.
     * Cheaper and safer than HTML parsing for the POC's flat scaffold.
     *
     * @param list<array{label:string,text:string,paragraph_id:string,span_start:int,span_end:int}> $confirmed
     */
    private function tokenize(string $htmlScaffold, array $confirmed): string
    {
        // Group confirmed entries by paragraph_id.
        $byParagraph = [];
        foreach ($confirmed as $c) {
            $byParagraph[$c['paragraph_id']][] = $c;
        }

        // Resolve shortcode tokens once.
        $tokenFor = [];
        foreach ($confirmed as $c) {
            $tokenFor[$c['label']] = $this->tokenForLabel($c['label']);
        }

        // Process every element with data-pid="…" in the scaffold.
        return preg_replace_callback(
            '/(<(?:h[1-6]|p|li)[^>]*data-pid="([^"]+)"[^>]*>)(.*?)(<\/(?:h[1-6]|p|li)>)/s',
            function (array $m) use ($byParagraph, $tokenFor): string {
                $pid = $m[2];
                $inner = $m[3];

                if (! isset($byParagraph[$pid])) {
                    return $m[0];
                }

                // Decode the HTML-escaped inner text back to plain text so
                // offsets line up with paragraph text from DocumentExtractor.
                $plain = htmlspecialchars_decode($inner, ENT_QUOTES | ENT_HTML5);
                $spans = $byParagraph[$pid];

                // Sort by span_start desc so we replace right-to-left and
                // earlier offsets remain valid.
                usort($spans, fn ($a, $b) => $b['span_start'] <=> $a['span_start']);

                // Replace spans right-to-left using sentinel markers so we
                // can htmlspecialchars the surrounding text without escaping
                // our injected <span> tags.
                $openMarker = "\x01TVO\x02";
                $closeMarker = "\x01TVC\x02";

                foreach ($spans as $s) {
                    $token = $tokenFor[$s['label']];
                    $plain = mb_substr($plain, 0, $s['span_start'])
                        . $openMarker . $token . $closeMarker
                        . mb_substr($plain, $s['span_end']);
                }

                $escaped = e($plain);
                $escaped = str_replace(
                    [e($openMarker), e($closeMarker)],
                    ['<span class="t-var">', '</span>'],
                    $escaped,
                );

                return $m[1] . $escaped . $m[4];
            },
            $htmlScaffold
        );
    }

    private function tokenForLabel(string $label): string
    {
        $shortcode = Shortcode::query()
            ->where('key', $label)
            ->where('in_scope', true)
            ->orderByDesc('id')
            ->first();

        return $shortcode?->code ?? '{{' . $label . '}}';
    }

    /**
     * @param list<array{label:string}> $confirmed
     * @return list<string>
     */
    private function dedupeLabelsPreservingOrder(array $confirmed): array
    {
        $seen = [];
        $out = [];
        foreach ($confirmed as $c) {
            if (! isset($seen[$c['label']])) {
                $seen[$c['label']] = true;
                $out[] = $c['label'];
            }
        }
        return $out;
    }

    private function uniqueName(string $base, string $documentId): string
    {
        $slug = Str::slug($base) ?: 'untitled';
        return "{$slug}-" . substr($documentId, 0, 8);
    }
}
