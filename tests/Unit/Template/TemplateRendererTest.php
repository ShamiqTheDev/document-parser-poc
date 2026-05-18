<?php

declare(strict_types=1);

namespace Tests\Unit\Template;

use App\Models\Shortcode;
use App\Models\Template;
use App\Services\Resolver\ResolveContext;
use App\Services\Template\TemplateRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateRendererTest extends TestCase
{
    use RefreshDatabase;

    private function makeTemplate(string $html): Template
    {
        return Template::create([
            'name' => 'test',
            'origin' => 'docx_upload',
            'document_id' => 'doc-1',
            'html_content' => $html,
        ]);
    }

    private function renderer(): TemplateRenderer
    {
        return $this->app->make(TemplateRenderer::class);
    }

    #[Test]
    public function it_resolves_jit_tokens_via_the_resolver_service(): void
    {
        Shortcode::create([
            'key' => 'subcontractor_name',
            'code' => '{SubContractorName}',
            'type' => 'jit',
            'dataref' => 'subcontractor.name',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        $template = $this->makeTemplate(
            '<p class="t-body">Sub: <span class="t-var">{SubContractorName}</span></p>'
        );

        $html = $this->renderer()->render($template, [], new ResolveContext('doc-1'));

        $this->assertStringContainsString('XYZ Services Limited', $html);
        $this->assertStringContainsString('t-var--resolved', $html);
    }

    #[Test]
    public function form_supplied_values_override_dictionary_resolution(): void
    {
        Shortcode::create([
            'key' => 'cj_what_is_order',
            'code' => '{OrderReference}',
            'type' => 'input',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        $template = $this->makeTemplate(
            '<p>Ref: <span class="t-var">{OrderReference}</span></p>'
        );

        $html = $this->renderer()->render(
            $template,
            ['cj_what_is_order' => 'CUSTOM-001'],
            new ResolveContext('doc-1'),
        );

        $this->assertStringContainsString('CUSTOM-001', $html);
        $this->assertStringContainsString('t-var--resolved', $html);
    }

    #[Test]
    public function unresolved_tokens_are_marked_explicitly(): void
    {
        Shortcode::create([
            'key' => 'order_value',
            'code' => '{OrderPrice}',
            'type' => 'money',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        $template = $this->makeTemplate(
            '<p>Value: <span class="t-var">{OrderPrice}</span></p>'
        );

        $html = $this->renderer()->render($template, [], new ResolveContext('doc-1'));

        $this->assertStringContainsString('t-var--unresolved', $html);
        $this->assertStringContainsString('{OrderPrice}', $html);
    }

    #[Test]
    public function it_substitutes_fallback_double_brace_tokens_from_form_values(): void
    {
        $template = $this->makeTemplate(
            '<p>Note: <span class="t-var">{{custom_note}}</span></p>'
        );

        $html = $this->renderer()->render(
            $template,
            ['custom_note' => 'Hello world'],
            new ResolveContext('doc-1'),
        );

        $this->assertStringContainsString('Hello world', $html);
        $this->assertStringContainsString('t-var--resolved', $html);
    }

    #[Test]
    public function preview_endpoint_renders_a_stored_template(): void
    {
        Shortcode::create([
            'key' => 'order_value',
            'code' => '{OrderPrice}',
            'type' => 'money',
            'source_version' => '1.0',
            'in_scope' => true,
        ]);

        $template = $this->makeTemplate(
            '<p>Value: <span class="t-var">{OrderPrice}</span></p>'
        );

        $response = $this->postJson("/api/templates/{$template->id}/preview", [
            'values' => ['order_value' => '£200,000'],
        ]);

        $response->assertOk();
        $this->assertStringContainsString('£200,000', $response->json('html'));
    }
}
