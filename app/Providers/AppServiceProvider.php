<?php

namespace App\Providers;

use App\Domain\Invoicing\InvoiceCalculator;
use App\Domain\Money\RoundingMode;
use App\Services\DocumentNumberGenerator;
use App\Services\InvoiceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(InvoiceCalculator::class, fn () => new InvoiceCalculator(
            RoundingMode::from(config('ledgerly.rounding', 'half_up')),
        ));

        $this->app->bind(InvoiceService::class, fn ($app) => new InvoiceService(
            $app->make(InvoiceCalculator::class),
            $app->make(DocumentNumberGenerator::class),
            (int) config('ledgerly.payment_terms_days', 30),
        ));
    }

    public function boot(): void
    {
        // Catch N+1 queries and silently-dropped attributes during development and tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The API docs are public in this portfolio project.
        Gate::define('viewApiDocs', fn ($user = null) => true);
    }
}
