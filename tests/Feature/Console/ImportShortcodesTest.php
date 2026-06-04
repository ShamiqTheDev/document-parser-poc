<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Shortcode;
use App\Models\Template;
use App\Models\TemplateField;
use App\Models\TemplateVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ImportShortcodesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_imports_shortcodes_and_template_mappings_from_local_snapshots(): void
    {
        $exit = $this->artisan('shortcodes:import')->run();

        $this->assertSame(0, $exit);
        $this->assertGreaterThan(1_000, Shortcode::count(), 'Expected at least ~1k shortcodes imported');
        $this->assertGreaterThan(80, Template::count(), 'Expected at least ~80 templates');
        $this->assertGreaterThan(100, TemplateVersion::count());
        $this->assertGreaterThan(3_000, TemplateField::count());
    }

    #[Test]
    public function it_spot_checks_a_known_jit_shortcode(): void
    {
        $this->artisan('shortcodes:import')->run();

        $sc = Shortcode::where('key', 'subcontractor_name')->firstOrFail();

        $this->assertSame('{SubContractorName}', $sc->code);
        $this->assertSame('jit', $sc->type);
        $this->assertSame('subcontractor.name', $sc->dataref);
        $this->assertSame('1.0', $sc->source_version);
        $this->assertTrue($sc->in_scope);
    }

    #[Test]
    public function it_spot_checks_a_known_money_shortcode(): void
    {
        $this->artisan('shortcodes:import')->run();

        $sc = Shortcode::where('key', 'order_value')->firstOrFail();

        $this->assertSame('{OrderPrice}', $sc->code);
        $this->assertSame('money', $sc->type);
        $this->assertSame('What is the Order Value?', $sc->label);
        $this->assertSame('transaction.order_price', $sc->dataref);
        $this->assertTrue($sc->in_scope);
    }

    #[Test]
    public function it_persists_args_for_jit_shortcodes_that_need_them(): void
    {
        $this->artisan('shortcodes:import')->run();

        $sc = Shortcode::where('key', 'date')->firstOrFail();

        $this->assertSame('jit', $sc->type);
        $this->assertSame('util.getDateByFormat', $sc->dataref);
        $this->assertSame(['format' => 'l d F Y'], $sc->args);
    }

    #[Test]
    public function it_persists_options_for_select_shortcodes(): void
    {
        $this->artisan('shortcodes:import')->run();

        $sc = Shortcode::where('key', 'retention')->firstOrFail();

        $this->assertSame('select', $sc->type);
        $this->assertSame(['0', '3', '5'], $sc->options);
    }

    #[Test]
    public function it_flags_out_of_scope_types_as_in_scope_false(): void
    {
        $this->artisan('shortcodes:import')->run();

        $hidden = Shortcode::where('type', 'hidden')->first();
        $this->assertNotNull($hidden);
        $this->assertFalse($hidden->in_scope);

        $multi = Shortcode::where('type', 'select_multilabel')->first();
        $this->assertNotNull($multi);
        $this->assertFalse($multi->in_scope);

        $input = Shortcode::where('type', 'input')->first();
        $this->assertNotNull($input);
        $this->assertTrue($input->in_scope);
    }

    #[Test]
    public function it_imports_template_field_bindings_with_grouping(): void
    {
        $this->artisan('shortcodes:import')->run();

        $template = Template::where('name', 'cjos_minor_subcontract_order')->firstOrFail();
        $version = $template->versions()->where('version', '1.3')->firstOrFail();

        $fields = $version->fields;
        $this->assertGreaterThan(0, $fields->count());

        $orderValueField = $fields->firstWhere('shortcode_key', 'order_value');
        $this->assertNotNull($orderValueField);
        $this->assertSame(2, $orderValueField->group_index);
        $this->assertSame(0, $orderValueField->order_in_group);
    }

    #[Test]
    public function it_is_idempotent_when_run_twice(): void
    {
        $this->artisan('shortcodes:import')->run();
        $first = [
            'shortcodes' => Shortcode::count(),
            'templates' => Template::count(),
            'versions' => TemplateVersion::count(),
            'fields' => TemplateField::count(),
        ];

        $this->artisan('shortcodes:import')->run();
        $second = [
            'shortcodes' => Shortcode::count(),
            'templates' => Template::count(),
            'versions' => TemplateVersion::count(),
            'fields' => TemplateField::count(),
        ];

        $this->assertSame($first, $second);
    }
}
