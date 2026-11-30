<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Webhook notifikasi Midtrans: signature, idempotensi notifikasi ganda, dan setiap transaction_status.
 * Semua payload sintetis; server key hanya string palsu khusus test.
 */
class MidtransNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-server-key';
    private const ORDER_ID = 'TL-BKG-01JTESTORDER0000000000001';

    private User $seller;
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.server_key' => self::KEY]);
        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Lapak Nagoya']);
        $this->buyer = User::factory()->create(['role' => 'pembeli']);
    }

    private function awaitingBooking(): Booking
    {
        $product = Product::create(['user_id' => $this->seller->id, 'title' => 'Jaket Denim', 'price' => 50000, 'image_url' => 'products/x.jpg', 'status' => 'Booked']);

        return Booking::create([
            'product_id' => $product->id, 'user_id' => $this->buyer->id, 'qr_token' => 'TL-NOTIF001',
            'cod_location' => 'Nagoya Hill', 'cod_schedule' => now()->addDay(), 'status_cod' => Booking::AWAITING_PAYMENT,
            'booking_fee' => 2000, 'fee_status' => Booking::FEE_PENDING,
            'payment_order_id' => self::ORDER_ID, 'payment_status' => 'pending',
            'payment_qr_string' => 'qris-palsu', 'payment_expires_at' => now()->addMinutes(15),
        ]);
    }

    private function notify(string $status, array $overrides = [], ?string $key = self::KEY)
    {
        $payload = $overrides + [
            'order_id' => self::ORDER_ID, 'status_code' => $status === 'settlement' ? '200' : ($status === 'pending' ? '201' : '202'),
            'gross_amount' => '2000.00', 'transaction_status' => $status, 'payment_type' => 'qris',
        ];
        $payload['signature_key'] ??= hash('sha512', $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . $key);

        return $this->postJson(route('payments.midtrans.notification'), $payload);
    }

    private function adminBookingFees(): int
    {
        $admin = User::factory()->create(['role' => 'admin']);

        return $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->viewData('stats')['bookingFees'];
    }

    public function test_valid_settlement_marks_fee_paid(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);

        $booking->refresh();
        $this->assertSame('Pending', $booking->status_cod);
        $this->assertSame(Booking::FEE_PAID, $booking->fee_status);
        $this->assertNotNull($booking->paid_at);
        $this->assertSame('Booked', $booking->product->status);
        $this->assertSame(2000, $this->adminBookingFees());
    }

    public function test_invalid_signature_is_rejected_without_changes(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement', [], 'kunci-palsu-lain')->assertForbidden();
        $this->notify('settlement', ['signature_key' => str_repeat('0', 128)])->assertForbidden();
        $this->notify('settlement', ['signature_key' => ''])->assertForbidden();

        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);
        $this->assertSame(Booking::FEE_PENDING, $booking->fresh()->fee_status);
    }

    public function test_signature_secret_key_is_used_instead_of_server_key_when_set(): void
    {
        $booking = $this->awaitingBooking();
        config(['midtrans.signature_key' => 'test-signature-secret-key']); // beda dari server key (self::KEY)

        // Ditandatangani dengan server key: ditolak, tanpa perubahan
        $this->notify('settlement')->assertForbidden()->assertExactJson(['message' => 'Forbidden']);
        $this->assertSame(Booking::FEE_PENDING, $booking->fresh()->fee_status);

        // Ditandatangani dengan Signature Secret Key: diterima
        $this->notify('settlement', [], 'test-signature-secret-key')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
    }

    // Body mentah: postJson() selalu mengirim string, jadi angka JSON perlu ditulis sendiri
    private function notifyRaw(string $json)
    {
        return $this->call('POST', route('payments.midtrans.notification'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $json);
    }

    public function test_numeric_gross_amount_keeps_its_original_text_for_the_signature(): void
    {
        $booking = $this->awaitingBooking();
        // json_decode menjadikan 2000.00 float 2000.0; tanda tangan Midtrans dihitung dari teks "2000.00"
        $signature = hash('sha512', self::ORDER_ID . '200' . '2000.00' . self::KEY);

        $this->notifyRaw('{"order_id":"' . self::ORDER_ID . '","status_code":200,"gross_amount":2000.00,'
            . '"transaction_status":"settlement","payment_type":"qris","signature_key":"' . $signature . '"}')
            ->assertOk()->assertExactJson(['status' => 'ok']);

        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
    }

    public function test_numeric_gross_amount_signed_with_other_text_is_still_rejected(): void
    {
        $booking = $this->awaitingBooking();
        // Ditandatangani atas "2000" padahal yang dikirim 2000.00: tetap harus ditolak
        $signature = hash('sha512', self::ORDER_ID . '200' . '2000' . self::KEY);

        $this->notifyRaw('{"order_id":"' . self::ORDER_ID . '","status_code":"200","gross_amount":2000.00,'
            . '"transaction_status":"settlement","signature_key":"' . $signature . '"}')->assertForbidden();

        $this->assertSame(Booking::FEE_PENDING, $booking->fresh()->fee_status);
    }

    public function test_rejected_signature_logs_diagnostics_without_keys_or_full_hashes(): void
    {
        $this->awaitingBooking();
        $signatureKey = ' "SIG-PALSU-KHUSUS-TEST" '; // spasi & kutip di tepi, seperti salah salin ke .env
        config(['midtrans.signature_key' => $signatureKey]);
        Log::spy();

        // Ditandatangani dengan server key, gross_amount dikirim sebagai angka JSON
        $received = hash('sha512', self::ORDER_ID . '200' . '2000.00' . self::KEY);
        $this->notifyRaw('{"order_id":"' . self::ORDER_ID . '","status_code":"200","gross_amount":2000.00,'
            . '"transaction_status":"settlement","signature_key":"' . $received . '"}')->assertForbidden();

        $expectedWithSignatureKey = hash('sha512', self::ORDER_ID . '200' . '2000.00' . $signatureKey);
        $logged = null;
        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use (&$logged) {
            if ($message === 'Diagnostik signature Midtrans (sementara)') {
                $logged = $context;
            }

            return true;
        });

        $this->assertNotNull($logged, 'log diagnostik harus ditulis');
        $this->assertSame(['value' => self::ORDER_ID, 'type_received' => 'string', 'type_used' => 'string'], $logged['order_id']);
        $this->assertSame(['value' => '2000.00', 'type_received' => 'float', 'type_used' => 'string'], $logged['gross_amount']);
        $this->assertSame(['order_id', 'status_code', 'gross_amount', 'transaction_status', 'signature_key'], $logged['payload_fields']);
        $this->assertSame(substr($received, 0, 10), $logged['received_signature_prefix']);
        $this->assertSame(128, $logged['received_signature_length']);
        $this->assertSame(substr($received, 0, 10), $logged['expected_prefix_with_server_key']);
        $this->assertSame(substr($expectedWithSignatureKey, 0, 10), $logged['expected_prefix_with_signature_key']);
        $this->assertSame(['length' => strlen($signatureKey), 'edge_whitespace_or_quote' => true], $logged['signature_key']);
        $this->assertSame(['length' => strlen(self::KEY), 'edge_whitespace_or_quote' => false], $logged['server_key']);

        // Kunci dan hash penuh tidak pernah tercatat
        $dump = json_encode($logged);
        foreach ([self::KEY, 'SIG-PALSU-KHUSUS-TEST', $received, $expectedWithSignatureKey, substr($received, 0, 11)] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_valid_notification_writes_no_diagnostics(): void
    {
        $this->awaitingBooking();
        Log::spy();

        $this->notify('settlement')->assertOk();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_empty_signature_key_falls_back_to_server_key(): void
    {
        $booking = $this->awaitingBooking();
        config(['midtrans.signature_key' => '']);

        $this->notify('settlement')->assertOk();
        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
    }

    public function test_webhook_rejects_everything_when_server_key_is_not_configured(): void
    {
        $booking = $this->awaitingBooking();
        config(['midtrans.server_key' => null]);

        $this->notify('settlement', [], '')->assertForbidden();
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);
    }

    public function test_duplicate_settlement_has_no_double_effect(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);
        $paidAt = $booking->fresh()->paid_at;
        $this->travel(3)->minutes();
        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);

        $booking->refresh();
        $this->assertSame(Booking::FEE_PAID, $booking->fee_status);
        $this->assertEquals($paidAt, $booking->paid_at);
        $this->assertSame(1, Booking::count());
        $this->assertSame(2000, $this->adminBookingFees());
    }

    public function test_expire_releases_product_and_repeated_expire_is_ignored(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('expire')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->notify('expire')->assertOk()->assertExactJson(['status' => 'ok']);

        $booking->refresh();
        $this->assertSame('Cancelled', $booking->status_cod);
        $this->assertSame(Booking::CANCELLED_BY_SYSTEM, $booking->cancelled_by);
        $this->assertSame('Pembayaran QRIS kedaluwarsa', $booking->cancel_reason);
        $this->assertNull($booking->fee_status);
        $this->assertSame('Available', $booking->product->status);
        $this->assertSame(0, $this->adminBookingFees());
    }

    public function test_expire_after_settlement_does_not_undo_payment(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement')->assertOk();
        $this->notify('expire')->assertOk()->assertExactJson(['status' => 'ok']);

        $this->assertSame('Pending', $booking->fresh()->status_cod);
        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
    }

    public function test_late_settlement_after_expire_is_platform_owned_once(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('expire')->assertOk();
        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);

        $booking->refresh();
        $this->assertSame('Cancelled', $booking->status_cod);
        $this->assertSame(Booking::FEE_FORFEITED, $booking->fee_status);
        $this->assertSame(2000, $this->adminBookingFees());
    }

    public function test_cancel_and_deny_release_the_product(): void
    {
        foreach (['cancel' => 'Pembayaran QRIS dibatalkan', 'deny' => 'Pembayaran QRIS ditolak'] as $status => $note) {
            Booking::query()->delete();
            Product::query()->delete();
            $booking = $this->awaitingBooking();

            $this->notify($status)->assertOk()->assertExactJson(['status' => 'ok']);

            $this->assertSame($note, $booking->fresh()->cancel_reason);
            $this->assertSame('Available', $booking->product->fresh()->status);
        }
    }

    public function test_pending_and_refund_change_nothing(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('pending')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);

        // Biaya booking tidak pernah dikembalikan: notifikasi refund tidak mengubah status fee
        $this->notify('settlement')->assertOk();
        $this->notify('refund')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
    }

    public function test_amount_mismatch_is_rejected(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement', ['gross_amount' => '1.00'])->assertStatus(422);

        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);
    }

    // transaction_status tidak ditandatangani: payload pending (201) atau deny (202) yang sah diubah jadi settlement
    public function test_settlement_with_status_code_other_than_200_is_rejected(): void
    {
        $booking = $this->awaitingBooking();

        foreach (['201', '202', '407'] as $code) {
            $this->notify('settlement', ['status_code' => $code])
                ->assertStatus(422)->assertExactJson(['message' => 'Unprocessable']);
        }
        $this->notify('capture', ['status_code' => '201', 'fraud_status' => 'accept'])->assertStatus(422);

        $booking->refresh();
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->status_cod);
        $this->assertSame(Booking::FEE_PENDING, $booking->fee_status);
        $this->assertNull($booking->paid_at);
    }

    public function test_capture_without_explicit_fraud_accept_does_not_mark_paid(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('capture', ['status_code' => '200'])->assertOk()->assertExactJson(['status' => 'ok']);
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);

        $this->notify('capture', ['status_code' => '200', 'fraud_status' => 'accept'])->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_unknown_order_is_acknowledged_and_ignored(): void
    {
        $this->notify('settlement', ['order_id' => 'payment_notif_test_G123'])->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_webhook_path_is_excluded_from_csrf(): void
    {
        // Middleware CSRF dilewati otomatis saat test; matikan pengecualian itu untuk menguji daftar except
        $csrf = new class ($this->app, $this->app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $next = fn () => response('ok');

        $webhook = Request::create('/payments/midtrans/notification', 'POST');
        $webhook->setLaravelSession($this->app['session']->driver());
        $this->assertSame('ok', $csrf->handle($webhook, $next)->getContent());

        $other = Request::create('/seller/verify-qr', 'POST');
        $other->setLaravelSession($this->app['session']->driver());
        $this->expectException(TokenMismatchException::class);
        $csrf->handle($other, $next);
    }

    // --- Signature valid, palsu, notifikasi ganda, dan respons tanpa detail ---

    public function test_valid_signature_is_accepted_with_generic_response(): void
    {
        $booking = $this->awaitingBooking();

        $response = $this->notify('settlement')->assertOk()->assertExactJson(['status' => 'ok']);

        $this->assertSame(Booking::FEE_PAID, $booking->fresh()->fee_status);
        $this->assertStringNotContainsString('paid', $response->getContent());
    }

    public function test_forged_signature_is_rejected_without_revealing_why(): void
    {
        $booking = $this->awaitingBooking();

        // Ditandatangani dengan kunci lain, atau nominal diubah setelah ditandatangani
        $wrongKey = $this->notify('settlement', [], 'kunci-penyerang')->assertForbidden()->assertExactJson(['message' => 'Forbidden']);
        $payload = ['order_id' => self::ORDER_ID, 'status_code' => '200', 'gross_amount' => '2000.00', 'transaction_status' => 'settlement'];
        $payload['signature_key'] = hash('sha512', $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . self::KEY);
        $tampered = $this->postJson(route('payments.midtrans.notification'), [...$payload, 'gross_amount' => '1.00'])
            ->assertForbidden()->assertExactJson(['message' => 'Forbidden']);

        foreach ([$wrongKey, $tampered] as $response) {
            $this->assertStringNotContainsString('signature', strtolower($response->getContent()));
            $this->assertStringNotContainsString(self::KEY, $response->getContent());
        }
        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->fresh()->status_cod);
        $this->assertSame(Booking::FEE_PENDING, $booking->fresh()->fee_status);
    }

    public function test_signed_but_inconsistent_payload_is_rejected_generically(): void
    {
        $booking = $this->awaitingBooking();

        $this->notify('settlement', ['gross_amount' => '1.00'])->assertStatus(422)->assertExactJson(['message' => 'Unprocessable']);
        $this->notify('settlement', ['status_code' => '201'])->assertStatus(422)->assertExactJson(['message' => 'Unprocessable']);

        $this->assertSame(Booking::FEE_PENDING, $booking->fresh()->fee_status);
    }

    public function test_duplicate_notifications_are_processed_once_even_when_interleaved(): void
    {
        $booking = $this->awaitingBooking();

        // Midtrans bisa mengirim ulang notifikasi lama setelah yang baru
        $this->notify('pending')->assertOk();
        $this->notify('settlement')->assertOk();
        $this->notify('pending')->assertOk();
        $this->notify('expire')->assertOk();
        $this->notify('settlement')->assertOk();

        $booking->refresh();
        $this->assertSame(Booking::FEE_PAID, $booking->fee_status);
        $this->assertSame('Pending', $booking->status_cod); // tetap lunas, tidak dilepas oleh expire yang datang belakangan
        $this->assertSame('Booked', $booking->product->fresh()->status);
        $this->assertSame(2000, $this->adminBookingFees());
    }
}
