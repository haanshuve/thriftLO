<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Product;
use App\Models\QrisPayment;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\QrisPaymentApproved;
use App\Notifications\QrisPaymentRejected;
use App\Notifications\QrisProofSubmitted;
use App\Payments\BookingFeeGateway;
use App\Payments\MidtransSignature;
use App\Payments\QrisCharge;
use App\Payments\SubscriptionChargeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\UsesQrisStatic;
use Tests\TestCase;

/**
 * Langganan penjual lewat pembayaran nyata: klik Perpanjang hanya membuat tagihan pending; masa aktif
 * bertambah hanya lewat SubscriptionPayment::markPaid (persetujuan admin QRIS statis, atau webhook Midtrans).
 */
class SubscriptionPaymentFlowTest extends TestCase
{
    use RefreshDatabase;
    use UsesQrisStatic;

    private User $seller;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        $this->useQrisStatic();
        $this->travelTo(now()->startOfSecond());

        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Batam Vintage Hub']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function renew(?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->post(route('subscription.pay'), ['idempotency_key' => (string) Str::uuid()]);
    }

    private function renewAndGetBill(): SubscriptionPayment
    {
        $this->renew();

        return SubscriptionPayment::with('qrisPayment')->latest('id')->firstOrFail();
    }

    private function uploadProof(SubscriptionPayment $bill, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->post(route('subscription.qrisProof', $bill), [
            'bukti' => UploadedFile::fake()->image('bukti.png', 600, 900)->size(200),
        ]);
    }

    private function approve(SubscriptionPayment $bill, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.qris.approve', $bill->qrisPayment));
    }

    public function test_renew_creates_pending_bill_and_does_not_change_expiry(): void
    {
        $expires = now()->addDays(10);
        $this->seller->forceFill(['subscription_expires_at' => $expires])->save();

        $response = $this->renew();

        $bill = SubscriptionPayment::sole();
        $response->assertRedirect(route('subscription.payment', $bill));
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo($expires), 'klik Perpanjang tidak boleh mengubah masa aktif');

        $this->assertSame(SubscriptionPayment::PENDING, $bill->status);
        $this->assertSame((int) config('thriftlo.subscription.price'), $bill->amount);
        $this->assertSame((int) config('thriftlo.subscription.days'), $bill->days);
        $this->assertNull($bill->paid_at);
        $this->assertStringStartsWith(SubscriptionPayment::ORDER_ID_PREFIX, $bill->payment_order_id);

        $qris = $bill->qrisPayment;
        $this->assertNotNull($qris);
        $this->assertTrue($qris->isSubscription());
        $this->assertNull($qris->booking_id);
        $this->assertSame($bill->amount, $qris->base_amount);
        $this->assertSame($bill->amount + $qris->unique_code, $qris->total_amount);
        $this->assertSame($qris->expires_at->timestamp, $bill->payment_expires_at->timestamp);

        $total = 'Rp' . number_format($qris->total_amount, 0, ',', '.');
        $this->actingAs($this->seller)->get(route('subscription.payment', $bill))->assertOk()
            ->assertSee('Bayar langganan penjual')
            ->assertSee('<svg', false)
            ->assertSee($total)
            ->assertSee('payCountdown', false)
            ->assertSee('Kirim bukti bayar')
            ->assertSee(route('subscription.qrisProof', $bill), false);

        $this->actingAs($this->seller)->get(route('subscription.show'))->assertOk()
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Lanjutkan pembayaran');
        $this->actingAs($this->seller)->getJson(route('subscription.payStatus', $bill))->assertExactJson(['status' => 'awaiting']);
    }

    public function test_second_click_shows_existing_pending_bill(): void
    {
        $first = $this->renewAndGetBill();

        $this->renew()->assertRedirect(route('subscription.payment', $first));

        $this->assertSame(1, SubscriptionPayment::count());
        $this->assertSame(1, QrisPayment::count());
    }

    public function test_expired_bill_is_not_reused_and_new_click_creates_new_bill(): void
    {
        $first = $this->renewAndGetBill();
        $this->travel(25)->hours();

        $this->actingAs($this->seller)->get(route('subscription.show'))->assertOk()->assertSee('kedaluwarsa');
        $this->assertSame(SubscriptionPayment::EXPIRED, $first->fresh()->status);
        $this->assertSame(QrisPayment::EXPIRED, $first->qrisPayment->fresh()->status);
        $this->actingAs($this->seller)->get(route('subscription.payment', $first))->assertRedirect(route('subscription.show'));

        $second = $this->renewAndGetBill();
        $this->assertNotSame($first->id, $second->id);
        $this->assertNull($this->seller->fresh()->subscription_expires_at);
    }

    public function test_approval_extends_active_subscription_from_current_end_date(): void
    {
        $this->seller->forceFill(['subscription_expires_at' => now()->addDays(10)])->save();
        $bill = $this->renewAndGetBill();

        $this->uploadProof($bill)->assertRedirect(route('subscription.payment', $bill))->assertSessionHas('success');
        Notification::assertSentTo($this->admin, QrisProofSubmitted::class);
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(10)), 'unggah bukti belum mengubah masa aktif');

        $this->actingAs($this->seller)->get(route('subscription.show'))->assertSee('Menunggu verifikasi');
        $this->actingAs($this->seller)->get(route('subscription.payment', $bill))->assertSee('Menunggu verifikasi admin');

        // Antrean admin: tagihan langganan tampil bersama biaya booking, dengan label jenisnya
        $this->actingAs($this->admin)->get(route('admin.qris'))->assertOk()
            ->assertSee('Langganan penjual')
            ->assertSee('Batam Vintage Hub')
            ->assertSee('Rp' . number_format($bill->qrisPayment->total_amount, 0, ',', '.'));

        $this->travel(2)->hours();
        $this->approve($bill)->assertSessionHas('success', fn ($m) => str_contains($m, 'diperpanjang'));

        // Masih aktif: +30 hari dari tanggal berakhir lama, bukan dari hari ini
        $seller = $this->seller->fresh();
        $this->assertTrue($seller->subscription_expires_at->equalTo(now()->subHours(2)->addDays(40)));
        $bill->refresh();
        $this->assertSame(SubscriptionPayment::PAID, $bill->status);
        $this->assertNotNull($bill->paid_at);
        $this->assertTrue($bill->period_ends_at->equalTo($seller->subscription_expires_at));
        $this->assertSame(QrisPayment::PAID, $bill->qrisPayment->fresh()->status);
        Notification::assertSentToTimes($this->seller, QrisPaymentApproved::class, 1);

        $this->actingAs($this->seller)->getJson(route('subscription.payStatus', $bill))->assertExactJson(['status' => 'paid']);
        $this->actingAs($this->seller)->get(route('subscription.show'))->assertSee('Aktif sampai');
    }

    public function test_approval_after_expiry_counts_thirty_days_from_approval(): void
    {
        $this->seller->forceFill(['subscription_expires_at' => now()->subDays(3)])->save();
        $bill = $this->renewAndGetBill();
        $this->uploadProof($bill);

        $this->travel(5)->hours();
        $this->approve($bill);

        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(30)));
    }

    public function test_first_subscription_counts_thirty_days_from_approval(): void
    {
        $bill = $this->renewAndGetBill();
        $this->uploadProof($bill);
        $this->travel(1)->hour();

        $this->approve($bill);

        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(30)));
    }

    public function test_approving_twice_does_not_extend_twice(): void
    {
        $bill = $this->renewAndGetBill();
        $this->uploadProof($bill);

        $this->approve($bill);
        $expires = $this->seller->fresh()->subscription_expires_at;
        $this->travel(1)->minute();
        $this->approve($bill)->assertSessionHas('success', fn ($m) => str_contains($m, 'tidak diproses ulang'));

        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo($expires));
        // markPaid langsung juga idempotent
        $this->assertSame('already_paid', $bill->fresh()->markPaid());
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo($expires));
        Notification::assertSentToTimes($this->seller, QrisPaymentApproved::class, 1);
    }

    public function test_rejection_does_not_change_expiry_and_shows_reason(): void
    {
        $this->seller->forceFill(['subscription_expires_at' => now()->addDays(4)])->save();
        $bill = $this->renewAndGetBill();
        $this->uploadProof($bill);

        $this->actingAs($this->admin)->post(route('admin.qris.reject', $bill->qrisPayment), ['alasan' => 'Nominal tidak sesuai total'])
            ->assertSessionHas('success');

        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(4)));
        $this->assertSame(SubscriptionPayment::PENDING, $bill->fresh()->status);
        $this->assertSame(QrisPayment::REJECTED, $bill->qrisPayment->fresh()->status);
        Notification::assertSentTo($this->seller, QrisPaymentRejected::class);

        $this->actingAs($this->seller)->get(route('subscription.show'))->assertOk()
            ->assertSee('Bukti bayar ditolak')->assertSee('Nominal tidak sesuai total');
        $this->actingAs($this->seller)->get(route('subscription.payment', $bill))->assertOk()
            ->assertSee('Bukti sebelumnya ditolak admin')->assertSee('Kirim bukti bayar');

        // Unggah ulang lalu disetujui: baru di sini masa aktif bertambah
        $this->uploadProof($bill)->assertSessionHas('success');
        $this->approve($bill);
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(34)));
    }

    public function test_other_users_get_403(): void
    {
        $bill = $this->renewAndGetBill();
        $otherSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified']);
        $buyer = User::factory()->create(['role' => 'pembeli']);

        foreach ([$otherSeller, $buyer] as $stranger) {
            $this->actingAs($stranger)->get(route('subscription.payment', $bill))->assertForbidden();
            $this->actingAs($stranger)->getJson(route('subscription.payStatus', $bill))->assertForbidden();
            $this->uploadProof($bill, $stranger)->assertForbidden();
        }
        $this->assertSame(QrisPayment::PENDING, $bill->qrisPayment->fresh()->status);

        $this->uploadProof($bill);
        foreach ([$otherSeller, $buyer] as $stranger) {
            $this->actingAs($stranger)->get(route('qris.proof', $bill->qrisPayment))->assertForbidden();
            $this->actingAs($stranger)->post(route('admin.qris.approve', $bill->qrisPayment))->assertForbidden();
        }
        // Penjual pemilik pun tidak bisa menyetujui tagihannya sendiri
        $this->approve($bill, $this->seller)->assertForbidden();

        $this->assertNull($this->seller->fresh()->subscription_expires_at);
        $this->assertSame(SubscriptionPayment::PENDING, $bill->fresh()->status);

        // Pembeli tidak bisa membuat tagihan langganan
        $this->renew($buyer)->assertForbidden();
    }

    public function test_simulation_driver_cannot_activate_and_old_route_only_creates_bills(): void
    {
        config(['payment.driver' => 'simulation']);

        $this->renew()->assertRedirect(route('subscription.show'))->assertSessionHas('error');
        $this->assertNull($this->seller->fresh()->subscription_expires_at);
        $this->assertSame(0, SubscriptionPayment::count());
        $this->actingAs($this->seller)->get('/seller/langganan/bayar')->assertStatus(405);

        // Dengan gateway sungguhan, rute lama hanya membuat tagihan pending
        $this->useQrisStatic();
        $this->renew();
        $this->assertNull($this->seller->fresh()->subscription_expires_at);
        $this->assertSame(SubscriptionPayment::PENDING, SubscriptionPayment::sole()->status);
    }

    public function test_booking_and_subscription_unique_totals_do_not_collide(): void
    {
        $bill = $this->renewAndGetBill();
        $buyer = User::factory()->create(['role' => 'pembeli']);
        $product = Product::create(['user_id' => $this->seller->id, 'title' => 'Jaket', 'price' => 1000, 'image_url' => 'p.jpg', 'status' => 'Booked']);
        $booking = Booking::create([
            'product_id' => $product->id, 'user_id' => $buyer->id, 'qr_token' => 'TL-SUBTEST1', 'cod_location' => 'Nagoya',
            'cod_schedule' => now()->addDay(), 'status_cod' => Booking::AWAITING_PAYMENT, 'booking_fee' => 2000, 'fee_status' => Booking::FEE_PENDING,
        ]);
        $bookingQris = QrisPayment::open($booking, QrisPayment::MODE_DYNAMIC, true, now()->addDay());

        $this->assertNotSame($bill->qrisPayment->total_amount, $bookingQris->total_amount);
        $this->actingAs($this->admin)->get(route('admin.qris'))->assertOk();
    }

    public function test_midtrans_webhook_settlement_extends_once(): void
    {
        config(['payment.driver' => 'midtrans', 'midtrans.server_key' => 'kunci-uji', 'midtrans.signature_key' => 'kunci-uji']);
        $this->app->instance(BookingFeeGateway::class, new class implements BookingFeeGateway, SubscriptionChargeGateway {
            public function isSimulation(): bool
            {
                return false;
            }

            public function createQrisCharge(Booking $booking): QrisCharge
            {
                return new QrisCharge('qris-palsu-booking', now()->addMinutes(15));
            }

            public function createSubscriptionCharge(SubscriptionPayment $payment): QrisCharge
            {
                return new QrisCharge('qris-palsu-langganan', now()->addMinutes(15));
            }
        });

        $this->seller->forceFill(['subscription_expires_at' => now()->addDays(2)])->save();
        $this->renew();
        $bill = SubscriptionPayment::sole();
        $this->assertNull($bill->qrisPayment);
        $this->actingAs($this->seller)->get(route('subscription.payment', $bill))->assertOk()->assertSee('<svg', false)->assertSee('Rp5.000');
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(2)));

        $notify = function (string $status, string $code = '200', string $amount = '5000.00') use ($bill) {
            $payload = ['order_id' => $bill->payment_order_id, 'status_code' => $code, 'gross_amount' => $amount, 'transaction_status' => $status];
            $payload['signature_key'] = MidtransSignature::make($payload['order_id'], $code, $amount, 'kunci-uji');

            return $this->postJson(route('payments.midtrans.notification'), $payload);
        };

        // Nominal salah ditolak, masa aktif tetap
        $notify('settlement', '200', '1000.00')->assertStatus(422);
        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(2)));

        $notify('settlement')->assertOk();
        $notify('settlement')->assertOk();

        $this->assertTrue($this->seller->fresh()->subscription_expires_at->equalTo(now()->addDays(32)));
        $this->assertSame(SubscriptionPayment::PAID, $bill->fresh()->status);
    }

    public function test_midtrans_webhook_expire_does_not_extend(): void
    {
        config(['midtrans.server_key' => 'kunci-uji', 'midtrans.signature_key' => 'kunci-uji']);
        $bill = SubscriptionPayment::create([
            'user_id' => $this->seller->id, 'amount' => 5000, 'days' => 30, 'status' => SubscriptionPayment::PENDING,
            'source' => 'midtrans', 'payment_order_id' => 'TL-SUB-UJI1', 'payment_expires_at' => now()->addMinutes(15),
        ]);
        $payload = ['order_id' => 'TL-SUB-UJI1', 'status_code' => '407', 'gross_amount' => '5000.00', 'transaction_status' => 'expire'];
        $payload['signature_key'] = MidtransSignature::make('TL-SUB-UJI1', '407', '5000.00', 'kunci-uji');

        $this->postJson(route('payments.midtrans.notification'), $payload)->assertOk();

        $this->assertSame(SubscriptionPayment::EXPIRED, $bill->fresh()->status);
        $this->assertNull($this->seller->fresh()->subscription_expires_at);
    }
}
