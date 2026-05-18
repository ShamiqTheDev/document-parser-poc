<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Pdf\BrowsershotPdfRenderer;
use App\Services\Pdf\PdfRenderer;
use App\Services\Pdf\StubPdfRenderer;
use App\Services\Resolver\ResolverRegistry;
use App\Services\Resolver\StubFixtureSource;
use App\Services\Resolver\Stubs\AccountResolver;
use App\Services\Resolver\Stubs\ProjectResolver;
use App\Services\Resolver\Stubs\SubcontractorResolver;
use App\Services\Resolver\Stubs\TenderResolver;
use App\Services\Resolver\Stubs\TransactionResolver;
use App\Services\Resolver\UtilResolver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StubFixtureSource::class, function () {
            return new StubFixtureSource(base_path('tests/Fixtures/resolver-data.json'));
        });

        $this->app->singleton(PdfRenderer::class, function ($app) {
            $driver = $app['config']->get('pdf.renderer', 'stub');
            return match ($driver) {
                'browsershot' => new BrowsershotPdfRenderer($app['config']->get('pdf.browsershot', [])),
                default => new StubPdfRenderer(),
            };
        });

        $this->app->singleton(ResolverRegistry::class, function ($app) {
            $registry = new ResolverRegistry();
            $registry->register($app->make(ProjectResolver::class));
            $registry->register($app->make(SubcontractorResolver::class));
            $registry->register($app->make(AccountResolver::class));
            $registry->register($app->make(TenderResolver::class));
            $registry->register($app->make(TransactionResolver::class));
            $registry->register($app->make(UtilResolver::class));
            return $registry;
        });
    }

    public function boot(): void
    {
        //
    }
}
