<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * thriftlo:payment-check memakai kunci palsu khusus test dan tidak pernah memanggil API Midtrans.
 */
class PaymentCheckCommandTest extends TestCase
{
    private const SANDBOX_KEY = 'SB-Mid-server-PALSUHANYAUNTUKTEST123';
    private const PRODUCTION_KEY = 'Mid-server-PALSUHANYAUNTUKTEST456';

    /** @return array{0: int, 1: string} exit code dan output */
    private function check(array $config): array
    {
        config(['app.url' => 'https://thriftlo.my.id', 'app.env' => 'local', ...$config]);
        $exitCode = Artisan::call('thriftlo:payment-check');

        return [$exitCode, Artisan::output()];
    }

    public function test_default_simulation_has_no_warnings(): void
    {
        $this->assertSame('simulation', config('payment.driver')); // default dari phpunit.xml/.env.example

        [$exitCode, $output] = $this->check(['midtrans.server_key' => null, 'midtrans.client_key' => null]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('simulation', $output);
        $this->assertStringContainsString('(kosong)', $output);
        $this->assertStringContainsString('https://thriftlo.my.id/payments/midtrans/notification', $output);
        $this->assertStringContainsString('Mode simulasi', $output);
        $this->assertStringNotContainsString('PERINGATAN', $output);
    }

    public function test_keys_are_masked_to_first_four_characters(): void
    {
        [$exitCode, $output] = $this->check([
            'payment.driver' => 'midtrans', 'midtrans.is_production' => false,
            'midtrans.server_key' => self::SANDBOX_KEY, 'midtrans.client_key' => 'SB-Mid-client-PALSU999',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('terisi: SB-M…', $output);
        $this->assertStringNotContainsString(self::SANDBOX_KEY, $output);
        $this->assertStringNotContainsString('PALSU', $output);
        $this->assertStringContainsString('sandbox', $output);
        $this->assertStringContainsString('Siap: biaya booking COD dibayar lewat Midtrans.', $output);
    }

    public function test_warns_when_midtrans_driver_has_no_server_key(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.server_key' => '']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('PAYMENT_DRIVER=midtrans tapi MIDTRANS_SERVER_KEY kosong', $output);
    }

    public function test_warns_when_production_app_uses_sandbox_key(): void
    {
        [$exitCode, $output] = $this->check([
            'app.env' => 'production', 'payment.driver' => 'midtrans',
            'midtrans.is_production' => false, 'midtrans.server_key' => self::SANDBOX_KEY,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('APP_ENV=production masih memakai kunci/mode sandbox Midtrans', $output);
        $this->assertStringNotContainsString(self::SANDBOX_KEY, $output);
    }

    public function test_warns_when_mode_and_key_type_do_not_match(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.is_production' => true, 'midtrans.server_key' => self::SANDBOX_KEY]);
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('MIDTRANS_IS_PRODUCTION=true tapi server key berawalan SB-', $output);

        // Kunci tanpa awalan SB- bisa kunci sandbox akun baru: bukan alasan untuk memperingatkan
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.is_production' => false, 'midtrans.server_key' => self::PRODUCTION_KEY]);
        $this->assertSame(0, $exitCode);
        $this->assertStringNotContainsString('PERINGATAN', $output);
        $this->assertStringContainsString('terisi: Mid-…', $output);
        $this->assertStringNotContainsString(self::PRODUCTION_KEY, $output);
    }

    public function test_production_app_in_sandbox_mode_warns_even_without_sb_prefix(): void
    {
        [$exitCode, $output] = $this->check([
            'app.env' => 'production', 'payment.driver' => 'midtrans',
            'midtrans.is_production' => false, 'midtrans.server_key' => self::PRODUCTION_KEY,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('APP_ENV=production masih memakai kunci/mode sandbox Midtrans', $output);
    }

    public function test_warns_on_unknown_driver_and_non_https_webhook(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'xendit']);
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('PAYMENT_DRIVER "xendit" tidak dikenal', $output);

        [$exitCode, $output] = $this->check([
            'app.url' => 'http://localhost', 'payment.driver' => 'midtrans',
            'midtrans.server_key' => self::SANDBOX_KEY, 'midtrans.is_production' => false,
        ]);
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('URL webhook bukan https', $output);
    }
}
