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
    private const SIGNATURE_KEY = 'SIG-PALSUHANYAUNTUKTEST789';

    /** @return array{0: int, 1: string} exit code dan output */
    private function check(array $config): array
    {
        config(['app.url' => 'https://thriftlo.my.id', 'app.env' => 'local', 'midtrans.signature_key' => self::SIGNATURE_KEY, ...$config]);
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

    public function test_signature_key_is_shown_only_as_prefix_and_length(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.is_production' => false, 'midtrans.server_key' => self::SANDBOX_KEY]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('MIDTRANS_SIGNATURE_KEY', $output);
        $this->assertStringContainsString('terisi: SIG-… (' . strlen(self::SIGNATURE_KEY) . ' karakter)', $output);
        $this->assertStringNotContainsString(self::SIGNATURE_KEY, $output);
        $this->assertStringNotContainsString('PALSU', $output);
    }

    public function test_warns_when_signature_key_is_empty_with_midtrans_driver(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.server_key' => self::SANDBOX_KEY, 'midtrans.signature_key' => '']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('MIDTRANS_SIGNATURE_KEY kosong: webhook diverifikasi dengan server key', $output);
        $this->assertStringContainsString('(webhook memakai server key)', $output);

        // Mode simulasi tidak butuh signature key
        [$exitCode] = $this->check(['payment.driver' => 'simulation', 'midtrans.server_key' => null, 'midtrans.signature_key' => null]);
        $this->assertSame(0, $exitCode);
    }

    public function test_warns_when_signature_key_equals_server_key(): void
    {
        [$exitCode, $output] = $this->check(['payment.driver' => 'midtrans', 'midtrans.server_key' => self::SANDBOX_KEY, 'midtrans.signature_key' => self::SANDBOX_KEY]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('MIDTRANS_SIGNATURE_KEY sama dengan MIDTRANS_SERVER_KEY', $output);
        $this->assertStringNotContainsString(self::SANDBOX_KEY, $output);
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
