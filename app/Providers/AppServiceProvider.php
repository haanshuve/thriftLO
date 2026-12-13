<?php

namespace App\Providers;

use App\Payments\BookingFeeGateway;
use App\Payments\MidtransGateway;
use App\Payments\QrisStaticGateway;
use App\Payments\SimulationGateway;
use App\Policies\ChatConversationPolicy;
use App\Support\ChatConversation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        // Chat: {conversation} = kunci pasangan pengguna "3-17"; kunci tidak sah -> 404, bukan peserta -> 403 (policy)
        Route::bind('conversation', fn (string $value) => ChatConversation::fromKey($value) ?? abort(404));
        Gate::policy(ChatConversation::class, ChatConversationPolicy::class);

        // Endpoint polling chat: cukup longgar untuk polling normal (pesan tiap 3 dtk = 20/menit),
        // dihitung per pengguna per endpoint supaya beberapa tab/endpoint tidak saling menghabiskan kuota
        RateLimiter::for('chat-poll', fn (Request $request) => Limit::perMinute(60)
            ->by(($request->user()?->id ?? $request->ip()) . '|' . $request->route()?->getName()));

        // Status pembayaran QRIS di halaman bayar (poll tiap 3 dtk = 20/menit), per pengguna
        RateLimiter::for('payment-status', fn (Request $request) => Limit::perMinute(60)
            ->by('qris-status|' . ($request->user()?->id ?? $request->ip())));
    }
}
