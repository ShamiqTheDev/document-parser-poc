<?php

declare(strict_types=1);

namespace Tests\Unit\Resolver;

use App\Models\Shortcode;
use App\Services\Resolver\ResolveContext;
use App\Services\Resolver\ResolverRegistry;
use App\Services\Resolver\ShortcodeResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResolverFrameworkTest extends TestCase
{
    use RefreshDatabase;

    private ShortcodeResolverService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(ShortcodeResolverService::class);
    }

    private function ctx(): ResolveContext
    {
        return new ResolveContext(documentId: 'doc-1');
    }

    #[Test]
    public function it_resolves_a_project_property_via_get_prefix(): void
    {
        $sc = Shortcode::create([
            'key' => 'order_ref',
            'code' => '{OrderReference}',
            'type' => 'jit',
            'dataref' => 'project.getOrderNo',
            'source_version' => '1.0',
        ]);

        $this->assertSame('ABC-2026-001', $this->service->resolve($sc, $this->ctx()));
    }

    #[Test]
    public function it_resolves_a_subcontractor_direct_property(): void
    {
        $sc = Shortcode::create([
            'key' => 'subcontractor_name',
            'code' => '{SubContractorName}',
            'type' => 'jit',
            'dataref' => 'subcontractor.name',
            'source_version' => '1.0',
        ]);

        $this->assertSame('XYZ Services Limited', $this->service->resolve($sc, $this->ctx()));
    }

    #[Test]
    public function it_passes_args_through_to_resolvers(): void
    {
        $sc = Shortcode::create([
            'key' => 'subcontractor_address',
            'code' => '{SubContractorAddress}',
            'type' => 'jit',
            'dataref' => 'subcontractor.getAddress',
            'args' => ['separator' => ' | '],
            'source_version' => '1.0',
        ]);

        $this->assertSame(
            '5 Old Bridge Road | Manchester | M1 5XY',
            $this->service->resolve($sc, $this->ctx())
        );
    }

    #[Test]
    public function util_resolver_returns_a_real_formatted_date(): void
    {
        $sc = Shortcode::create([
            'key' => 'date',
            'code' => '{Date}',
            'type' => 'jit',
            'dataref' => 'util.getDateByFormat',
            'args' => ['format' => 'Y-m-d'],
            'source_version' => '1.0',
        ]);

        $value = $this->service->resolve($sc, $this->ctx());

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $value);
    }

    #[Test]
    public function it_returns_null_for_non_jit_types(): void
    {
        $sc = Shortcode::create([
            'key' => 'cj_what_is_order',
            'code' => '{OrderReference}',
            'type' => 'input',
            'source_version' => '1.0',
        ]);

        $this->assertNull($this->service->resolve($sc, $this->ctx()));
    }

    #[Test]
    public function it_returns_the_value_for_settings_type(): void
    {
        $sc = Shortcode::create([
            'key' => 'clause_4_6_2',
            'code' => '{Clause_4_6_2}',
            'type' => 'settings',
            'value' => '4',
            'source_version' => '1.0',
        ]);

        $this->assertSame('4', $this->service->resolve($sc, $this->ctx()));
    }

    #[Test]
    public function it_throws_when_dataref_source_has_no_resolver(): void
    {
        $sc = Shortcode::create([
            'key' => 'mystery',
            'code' => '{Mystery}',
            'type' => 'jit',
            'dataref' => 'unknown_source.getThing',
            'source_version' => '1.0',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->service->resolve($sc, $this->ctx());
    }

    #[Test]
    public function the_registry_lists_registered_sources(): void
    {
        $registry = $this->app->make(ResolverRegistry::class);
        $sources = $registry->sources();

        $this->assertContains('project', $sources);
        $this->assertContains('subcontractor', $sources);
        $this->assertContains('account', $sources);
        $this->assertContains('tender', $sources);
        $this->assertContains('transaction', $sources);
        $this->assertContains('util', $sources);
    }
}
