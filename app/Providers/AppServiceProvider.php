<?php

namespace App\Providers;

use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Gateways\StripeConnectGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tests replace this with a fake, so no test ever calls Stripe
        $this->app->bind(ConnectGateway::class, StripeConnectGateway::class);
    }

    public function boot(): void
    {
        //
    }
}
