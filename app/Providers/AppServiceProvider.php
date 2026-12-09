<?php

namespace App\Providers;

use App\Payments\BookingFeeGateway;
use App\Payments\MidtransGateway;
use App\Payments\QrisStaticGateway;
use App\Payments\SimulationGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Biaya booking COD: simulasi (default), Midtrans, atau QRIS statis; lihat config/payment.php
        $this->app->bind(BookingFeeGateway::class, fn () => match (config('payment.driver')) {
            'midtrans'    => new MidtransGateway(),
            'qris_static' => new QrisStaticGateway(),
            default       => new SimulationGateway(),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
