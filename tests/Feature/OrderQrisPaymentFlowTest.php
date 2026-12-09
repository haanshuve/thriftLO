<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\QrisPayment;
use App\Models\User;
use App\Notifications\QrisPaymentApproved;
use App\Notifications\QrisPaymentRejected;
use App\Notifications\QrisProofSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesQrisStatic;
use Tests\TestCase;

/**
 * Pesanan Kirim (escrow) lewat QRIS statis: checkout -> Menunggu Pembayaran (barang ditahan, penjual
 * belum bisa mengirim) -> pembeli unggah bukti -> admin setujui (Order::markPaid) -> dibayar ->
 * dikirim -> diterima -> dana dicairkan. Ditolak setelah batas / kedaluwarsa -> dibatalkan, barang dilepas.
 */
class OrderQrisPaymentFlowTest extends TestCase
{
    use RefreshDatabase;
    use UsesQrisStatic;

    private User $seller;
    private User $buyer;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        $this->useQrisStatic();

        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Jakarta Retro', 'lokasi_lapak' => 'Luar Batam']);
        $this->buyer = User::factory()->create(['name' => 'Budi', 'role' => 'pembeli']);
        $this->admin = User::factory()->create(['role' => 'admin']);

        // Rp150.000 + ongkir Rp15.000 = Rp165.000 (+ kode unik)
        $this->product = Product::create([
            'user_id' => $this->seller->id, 'title' => 'Sepatu Jakarta', 'price' => 150000, 'image_url' => 'products/barang.jpg',
            'status' => 'Available', 'shipping_options' => [['courier' => 'JNE Reguler', 'cost' => 15000]],
        ]);
    }

    private function checkout(?User $as = null)
    {
        return $this->actingAs($as ?? $this->buyer)->post(route('order.store', $this->product), [
            'idempotency_key' => $this->formKey(), 'shipping_option' => 0, 'tujuan_pengiriman' => 'luar', 'shipping_address' => 'Jl. Sudirman No. 1, Pekanbaru',
        ]);
    }

    private function uploadProof(Order $order, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->buyer)->post(route('order.qrisProof', $order), [
            'bukti' => UploadedFile::fake()->image('bukti.jpg'),
        ]);
    }

    private function ship(Order $order)
    {
        return $this->actingAs($this->seller)->from('/dashboard')->patch(route('order.ship', $order), ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
    }

    private function legacyOrder(): Order
    {
        // Seperti baris yang dibuat sebelum alur pembayaran: langsung Awaiting Shipment, tanpa paid_at/QRIS
        $this->product->update(['status' => 'Booked']);

        return Order::create([
            'product_id' => $this->product->id, 'user_id' => $this->buyer->id, 'courier' => 'JNE Reguler', 'shipping_cost' => 15000,
            'item_price' => 150000, 'total_price' => 165000, 'shipping_address' => 'Pekanbaru', 'status' => Order::AWAITING_SHIPMENT,
        ]);
    }

    // ---------------------------------------------------------------- Checkout: menunggu pembayaran

    public function test_checkout_creates_pending_order_with_qris_bill_for_total_and_holds_item(): void
    {
        $this->checkout()->assertRedirect(route('order.payment', Order::sole()));

        $order = Order::sole();
        $qris = $order->qrisPayment;
        $this->assertSame(Order::AWAITING_PAYMENT, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame('Booked', $this->product->fresh()->status);

        $this->assertSame(QrisPayment::PENDING, $qris->status);
        $this->assertSame(165000, $qris->base_amount);
        $this->assertGreaterThanOrEqual(1, $qris->unique_code);
        $this->assertSame(165000 + $qris->unique_code, $qris->total_amount);
        $this->assertSame('Pesanan Kirim', $qris->typeLabel());

        $total = 'Rp' . number_format($qris->total_amount, 0, ',', '.');
        $this->actingAs($this->buyer)->get(route('order.payment', $order))->assertOk()
            ->assertSee('Bayar pesanan Kirim')
            ->assertSee($total)
            ->assertSee('Harga barang + ongkir Rp165.000')
            ->assertSee('id="payCountdown"', false)
            ->assertSee('<svg', false)
            ->assertSee('Kirim bukti bayar');
    }

    public function test_seller_cannot_ship_unpaid_order(): void
    {
        $this->checkout();
        $order = Order::sole();

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()
            ->assertSee('Menunggu Pembayaran')
            ->assertSee('jangan dikirim dulu', false)
            ->assertDontSee('Tandai Sudah Dikirim');

        $this->ship($order)->assertSessionHas('error', fn ($msg) => str_contains($msg, 'belum dibayar'));
        $this->assertSame(Order::AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertNull($order->fresh()->dikirim_at);

        // Model juga menolak, bukan hanya tampilan
        $this->assertFalse($order->fresh()->markShipped(['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']));
        $this->assertSame('Booked', $this->product->fresh()->status);
    }

    public function test_buyer_card_shows_pay_button_that_reopens_the_same_bill(): void
    {
        $this->checkout();
        $order = Order::sole();

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Menunggu Pembayaran')
            ->assertSee('data-payment-state="awaiting_payment"', false)
            ->assertSee('Bayar sekarang')
            ->assertSee(route('order.payment', $order), false)
            ->assertDontSee('Barang Sudah Diterima');

        $this->actingAs($this->buyer)->get(route('order.payment', $order))->assertOk();
        $this->actingAs($this->buyer)->get(route('order.payment', $order))->assertOk();
        $this->assertSame(1, QrisPayment::count());
    }

    // ---------------------------------------------------------------- Alur lengkap sampai dana cair

    public function test_full_flow_pay_approve_ship_confirm_releases_funds(): void
    {
        $this->checkout();
        $order = Order::sole();

        $this->uploadProof($order)->assertRedirect(route('order.payment', $order))->assertSessionHas('success');
        $qris = $order->qrisPayment->fresh();
        $this->assertSame(QrisPayment::SUBMITTED, $qris->status);
        Storage::disk('local')->assertExists($qris->proof_path);
        Notification::assertSentTo($this->admin, QrisProofSubmitted::class);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('data-payment-state="awaiting_verification"', false)
            ->assertSee('Menunggu verifikasi admin');
        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertDontSee('Tandai Sudah Dikirim');

        // Antrean admin memberi label jenis tagihan
        $this->actingAs($this->admin)->get(route('admin.qris'))->assertOk()
            ->assertSee('Pesanan Kirim')
            ->assertSee('Sepatu Jakarta')
            ->assertSee('Harga barang + ongkir');

        $this->actingAs($this->admin)->post(route('admin.qris.approve', $qris))
            ->assertRedirect(route('admin.qris'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Pesanan Kirim sudah dibayar'));

        $order->refresh();
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->status);
        $this->assertTrue($order->isPaid());
        $this->assertNotNull($order->paid_at);
        $this->assertSame(QrisPayment::PAID, $qris->fresh()->status);
        Notification::assertSentToTimes($this->buyer, QrisPaymentApproved::class, 1);

        $this->actingAs($this->buyer)->get(route('order.payment', $order))->assertRedirect(route('bookings.index'));
        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertSee('Tandai Sudah Dikirim');

        $this->ship($order)->assertSessionHas('success');
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
        $this->assertSame('Sold Out', $this->product->fresh()->status);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Dibayar')
            ->assertSee('Barang Sudah Diterima');

        $this->actingAs($this->buyer)->patch(route('order.confirm', $order))->assertSessionHas('success');
        $order->refresh();
        $this->assertSame(Order::COMPLETED, $order->status);
        $this->assertSame(Order::RELEASED_BY_BUYER, $order->release_method);
        $this->assertSame(Order::platformFeeFor((int) $order->total_price), $order->biaya_platform);
    }

    public function test_paid_order_is_auto_released_after_escrow_period(): void
    {
        $this->checkout();
        $order = $this->payOrder(Order::sole());
        $this->ship($order)->assertSessionHas('success');

        $this->travel((int) config('thriftlo.escrow.auto_release_days'))->days();
        $this->travel(1)->minutes();
        $this->artisan('thriftlo:release-escrow')->assertSuccessful();

        $order->refresh();
        $this->assertSame(Order::COMPLETED, $order->status);
        $this->assertSame(Order::RELEASED_AUTOMATICALLY, $order->release_method);
    }

    public function test_approving_twice_does_not_process_again(): void
    {
        $this->checkout();
        $order = Order::sole();
        $this->uploadProof($order);
        $qris = $order->qrisPayment->fresh();

        $this->actingAs($this->admin)->post(route('admin.qris.approve', $qris))->assertSessionHas('success');
        $paidAt = $order->fresh()->paid_at;

        $this->travel(5)->minutes();
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $qris))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'tidak diproses ulang'));

        $this->assertEquals($paidAt, $order->fresh()->paid_at);
        $this->assertSame('already_paid', $order->fresh()->markPaid());
        Notification::assertSentToTimes($this->buyer, QrisPaymentApproved::class, 1);

        // Setelah dikirim, persetujuan ulang tetap tidak memundurkan status
        $this->ship($order);
        $this->assertSame('already_paid', $qris->fresh()->approve($this->admin));
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
    }

    // ---------------------------------------------------------------- Ditolak / kedaluwarsa

    public function test_rejected_proof_shows_reason_and_buyer_can_reupload(): void
    {
        $this->checkout();
        $order = Order::sole();
        $this->uploadProof($order);
        $qris = $order->qrisPayment->fresh();

        $this->actingAs($this->admin)->post(route('admin.qris.reject', $qris), ['alasan' => 'Nominal tidak sesuai'])->assertSessionHas('success');
        Notification::assertSentTo($this->buyer, QrisPaymentRejected::class);

        $this->assertSame(Order::AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertSame('Booked', $this->product->fresh()->status);
        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('data-payment-state="rejected"', false)
            ->assertSee('Bukti bayar ditolak')
            ->assertSee('Nominal tidak sesuai')
            ->assertSee('Bayar sekarang');

        $this->uploadProof($order)->assertSessionHas('success');
        $this->assertSame(QrisPayment::SUBMITTED, $qris->fresh()->status);
    }

    public function test_rejection_after_deadline_cancels_order_and_releases_item(): void
    {
        $this->checkout();
        $order = Order::sole();
        $this->uploadProof($order);

        $this->travel(25)->hours();
        $this->actingAs($this->admin)->post(route('admin.qris.reject', $order->qrisPayment), ['alasan' => 'Tidak ada di mutasi']);

        $this->assertSame(Order::CANCELLED, $order->fresh()->status);
        $this->assertSame(QrisPayment::EXPIRED, $order->qrisPayment->fresh()->status);
        $this->assertSame('Available', $this->product->fresh()->status);
        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertDontSee('Tandai Sudah Dikirim');
    }

    public function test_unpaid_order_expires_via_command_and_item_is_released(): void
    {
        $this->checkout();
        $order = Order::sole();

        $this->travel(25)->hours();
        $this->artisan('thriftlo:qris-expire')->assertSuccessful();

        $this->assertSame(Order::CANCELLED, $order->fresh()->status);
        $this->assertSame(QrisPayment::EXPIRED, $order->qrisPayment->fresh()->status);
        $this->assertNull($order->qrisPayment->fresh()->active_total);
        $this->assertSame('Available', $this->product->fresh()->status);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Dibatalkan')
            ->assertSee('data-payment-state="expired"', false)
            ->assertSee('Pembayaran kedaluwarsa')
            ->assertDontSee('Bayar sekarang');
        $this->actingAs($this->buyer)->get(route('order.payment', $order))
            ->assertRedirect(route('bookings.index'))->assertSessionHas('error');
        $this->actingAs($this->buyer)->getJson(route('order.payStatus', $order))->assertJson(['status' => 'failed']);

        // Pesanan batal tidak bisa dibayar atau dikirim lagi; barangnya bisa dipesan orang lain
        $this->assertSame('invalid', $order->fresh()->markPaid());
        $this->ship($order)->assertSessionHas('error');
        $this->checkout(User::factory()->create(['role' => 'pembeli']))->assertSessionHas('success');
        $this->assertSame(2, Order::count());
    }

    public function test_order_with_submitted_proof_does_not_expire_automatically(): void
    {
        $this->checkout();
        $order = Order::sole();
        $this->uploadProof($order);

        $this->travel(48)->hours();
        $this->artisan('thriftlo:qris-expire')->assertSuccessful();

        $this->assertSame(Order::AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertSame(QrisPayment::SUBMITTED, $order->qrisPayment->fresh()->status);
        $this->assertSame('Booked', $this->product->fresh()->status);

        // Admin masih bisa menyetujui
        $this->assertSame('paid', $order->qrisPayment->fresh()->approve($this->admin));
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);
    }

    // ---------------------------------------------------------------- Akses

    public function test_unauthorized_access_is_forbidden(): void
    {
        $this->checkout();
        $order = Order::sole();
        $other = User::factory()->create(['role' => 'pembeli']);

        $this->actingAs($other)->get(route('order.payment', $order))->assertForbidden();
        $this->actingAs($other)->getJson(route('order.payStatus', $order))->assertForbidden();
        $this->uploadProof($order, $other)->assertForbidden();
        $this->uploadProof($order, $this->seller)->assertForbidden();
        $this->assertSame(QrisPayment::PENDING, $order->qrisPayment->fresh()->status);

        $this->uploadProof($order);
        $qris = $order->qrisPayment->fresh();
        $this->actingAs($other)->get(route('qris.proof', $qris))->assertForbidden();
        $this->actingAs($this->seller)->get(route('qris.proof', $qris))->assertForbidden();
        $this->actingAs($this->buyer)->post(route('admin.qris.approve', $qris))->assertForbidden();
        $this->actingAs($this->seller)->post(route('admin.qris.approve', $qris))->assertForbidden();
        $this->assertSame(Order::AWAITING_PAYMENT, $order->fresh()->status);

        // Penjual lain tidak bisa mengirim pesanan yang sudah dibayar
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $qris))->assertSessionHas('success');
        $otherSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified']);
        $this->actingAs($otherSeller)->patch(route('order.ship', $order), ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678'])->assertForbidden();
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);
    }

    // ---------------------------------------------------------------- Jalur lama tanpa pembayaran

    public function test_checkout_without_real_payment_driver_creates_nothing(): void
    {
        config(['payment.driver' => 'simulation']);

        $this->checkout()->assertSessionHas('error', fn ($msg) => str_contains($msg, 'belum tersedia'));

        $this->assertSame(0, Order::count());
        $this->assertSame(0, QrisPayment::count());
        $this->assertSame('Available', $this->product->fresh()->status);
    }

    public function test_checkout_route_cannot_be_used_to_create_paid_order_directly(): void
    {
        // Tidak ada GET yang membuat pesanan, dan isian status/paid_at dari request diabaikan
        $this->actingAs($this->buyer)->get('/product/' . $this->product->id . '/checkout')->assertStatus(405);

        $this->actingAs($this->buyer)->post(route('order.store', $this->product), [
            'idempotency_key' => $this->formKey(), 'shipping_option' => 0, 'tujuan_pengiriman' => 'luar', 'shipping_address' => 'Pekanbaru',
            'status' => Order::AWAITING_SHIPMENT, 'paid_at' => now()->toDateTimeString(),
        ]);

        $order = Order::sole();
        $this->assertSame(Order::AWAITING_PAYMENT, $order->status);
        $this->assertNull($order->paid_at);
        $this->ship($order)->assertSessionHas('error');
        $this->assertSame(Order::AWAITING_PAYMENT, $order->fresh()->status);
    }

    public function test_charge_failure_cancels_order_and_releases_item(): void
    {
        config(['payment.qris_static.payload' => 'bukan-qris']);

        $this->checkout()->assertSessionHas('error', fn ($msg) => str_contains($msg, 'pesanan dibatalkan'));

        $this->assertSame(Order::CANCELLED, Order::sole()->status);
        $this->assertSame(0, QrisPayment::count());
        $this->assertSame('Available', $this->product->fresh()->status);
    }

    // ---------------------------------------------------------------- Pesanan lama tidak diubah

    public function test_legacy_paid_order_is_untouched_and_still_works(): void
    {
        $legacy = $this->legacyOrder();

        $this->artisan('thriftlo:qris-expire')->assertSuccessful();
        $this->assertSame(Order::AWAITING_SHIPMENT, $legacy->fresh()->status);
        $this->assertTrue($legacy->fresh()->isPaid());
        $this->assertEquals($legacy->created_at, $legacy->fresh()->paidAt());

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Menunggu Dikirim')
            ->assertDontSee('Bayar sekarang');

        $this->ship($legacy)->assertSessionHas('success');
        $this->assertSame(Order::SHIPPED, $legacy->fresh()->status);
    }

    public function test_migration_rolls_back_and_reapplies_without_touching_orders(): void
    {
        $legacy = $this->legacyOrder();

        $migration = require database_path('migrations/2026_12_09_000002_add_payment_flow_to_orders.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('orders', 'paid_at'));
        $this->assertFalse(Schema::hasColumn('qris_payments', 'order_id'));

        // Migrasi langganan sebelumnya juga bisa di-rollback dan diterapkan ulang
        $subscriptionMigration = require database_path('migrations/2026_12_09_000001_add_payment_flow_to_subscription_payments.php');
        $subscriptionMigration->down();
        $this->assertFalse(Schema::hasColumn('qris_payments', 'subscription_payment_id'));
        $subscriptionMigration->up();

        $migration->up();
        $this->assertTrue(Schema::hasColumn('orders', 'paid_at'));
        $this->assertTrue(Schema::hasColumn('qris_payments', 'order_id'));

        $this->assertSame(Order::AWAITING_SHIPMENT, $legacy->fresh()->status);
        $this->assertNull($legacy->fresh()->paid_at);
        $this->assertSame(1, Order::count());
    }
}
