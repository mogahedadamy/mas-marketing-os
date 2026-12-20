<?php

namespace App\Providers;

use App\Modules\AI\LaravelAiProviderGateway;
use App\Modules\AI\ProviderGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ProviderGateway::class, LaravelAiProviderGateway::class);
    }

    public function boot(): void
    {
        //
    }
}
