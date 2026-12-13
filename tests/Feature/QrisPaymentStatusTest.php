<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\QrisPayment;
use App\Models\User;
use App\Notifications\QrisPaymentApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\UsesQrisStatic;
use Tests\TestCase;

/**
 * Halaman bayar QRIS tanpa refresh: GET /pembayaran-qris/{id}/status (pemilik saja, tanpa tulis DB),
 * pindah ke halaman yang tepat lewat /berhasil, dan banner "Pembayaran berhasil" sekali untuk
 * pembayaran yang disetujui saat pemiliknya sudah meninggalkan halaman bayar.
 */
class QrisPaymentStatusTest extends TestCase
{
    use RefreshDatabase;
    use UsesQrisStatic;

    private User $batamSeller;
    private User $outsideSeller;
    private User $buyer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        $this->useQrisStatic();

        $this->batamSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Lapak Nagoya', 'lokasi_lapak' => 'Nagoya']);
        $this->outsideSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Jakarta Retro', 'lokasi_lapak' => 'Luar Batam']);
        $this->buyer = User::factory()->create(['name' => 'Budi', 'role' => 'pembeli']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    // --- Tiga jenis tagihan, dibuat lewat alur sungguhan ---

    private function bookingPayment(): QrisPayment
    {
        $product = Product::create([
            'user_id' => $this->batamSeller->id, 'title' => 'Jaket Denim COD', 'price' => 100000, 'image_url' => 'products/x.jpg', 'status' => 'Available',
        ]);
        $this->actingAs($this->buyer)->post(route('product.book', $product->id), [
            'idempotency_key' => (string) Str::uuid(), 'lokasi_cod' => 'Nagoya Hill', 'meeting_latitude' => 1.1442,
            'meeting_longitude' => 104.0109, 'waktu_cod' => now()->addDay()->toDateTimeString(),
        ]);

        return QrisPayment::whereNotNull('booking_id')->latest('id')->firstOrFail();
    }

    private function orderPayment(): QrisPayment
    {
        $product = Product::create([
            'user_id' => $this->outsideSeller->id, 'title' => 'Sepatu Kirim', 'price' => 150000, 'image_url' => 'products/y.jpg',
            'status' => 'Available', 'shipping_options' => [['courier' => 'JNE Reguler', 'cost' => 15000]],
        ]);
        $this->actingAs($this->buyer)->post(route('order.store', $product), [
            'idempotency_key' => $this->formKey(), 'shipping_option' => 0, 'tujuan_pengiriman' => 'luar', 'shipping_address' => 'Jl. Sudirman No. 1, Pekanbaru',
        ]);

        return QrisPayment::whereNotNull('order_id')->latest('id')->firstOrFail();
    }

    private function subscriptionPayment(): QrisPayment
    {
        $this->actingAs($this->batamSeller)->post(route('subscription.pay'), ['idempotency_key' => (string) Str::uuid()]);

        return QrisPayment::whereNotNull('subscription_payment_id')->latest('id')->firstOrFail();
    }

    private function upload(QrisPayment $payment): void
    {
        $route = match (true) {
            $payment->isOrder()        => route('order.qrisProof', $payment->order_id),
            $payment->isSubscription() => route('subscription.qrisProof', $payment->subscription_payment_id),
            default                    => route('booking.qrisProof', $payment->booking_id),
        };
        $this->actingAs($payment->user)->post($route, ['bukti' => UploadedFile::fake()->image('bukti.png', 600, 900)->size(200)])
            ->assertSessionHasNoErrors();
    }

    private function pollStatus(QrisPayment $payment, ?User $as = null)
    {
        return $this->actingAs($as ?? $payment->user)->getJson(route('qris.status', $payment));
    }

    // --- Akses ---

    public function test_status_is_only_for_the_owner(): void
    {
        $payment = $this->bookingPayment();

        $this->pollStatus($payment)->assertOk();
        $this->pollStatus($payment, User::factory()->create(['role' => 'pembeli']))->assertForbidden();
        $this->pollStatus($payment, $this->batamSeller)->assertForbidden(); // penjual barangnya pun bukan pemilik tagihan
        $this->pollStatus($payment, $this->admin)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'pembeli']))->get(route('qris.success', $payment))->assertForbidden();

        auth()->logout();
        $this->getJson(route('qris.status', $payment))->assertUnauthorized();
    }

    // --- Alur sampai paid, untuk tiga jenis tagihan ---

    public function test_booking_status_flow_and_redirect_to_product_with_ticket_button(): void
    {
        $payment = $this->bookingPayment();
        $productId = $payment->booking->product_id;

        $this->pollStatus($payment)->assertExactJson(['status' => 'pending', 'alasan_tolak' => null, 'redirect_url' => null, 'tagihan_baru_url' => null]);

        $this->upload($payment);
        $this->pollStatus($payment)->assertJsonPath('status', 'menunggu_verifikasi')->assertJsonPath('redirect_url', null);

        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment))->assertSessionHas('success');

        $this->pollStatus($payment)->assertJsonPath('status', 'paid')
            ->assertJsonPath('redirect_url', route('qris.success', $payment));

        $this->actingAs($this->buyer)->get(route('qris.success', $payment))
            ->assertRedirect(route('product.show', $productId));

        $this->actingAs($this->buyer)->get(route('product.show', $productId))->assertOk()
            ->assertSee('Pembayaran berhasil')
            ->assertSee('Lihat tiket QR')
            ->assertSee(route('bookings.index'), false);
    }

    public function test_order_status_flow_and_redirect_to_product_with_order_button(): void
    {
        $payment = $this->orderPayment();
        $productId = $payment->order->product_id;

        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));

        $this->pollStatus($payment)->assertJsonPath('status', 'paid')
            ->assertJsonPath('redirect_url', route('qris.success', $payment));
        $this->assertSame(Order::AWAITING_SHIPMENT, $payment->order->fresh()->status);

        $this->actingAs($this->buyer)->get(route('qris.success', $payment))
            ->assertRedirect(route('product.show', $productId));

        $this->actingAs($this->buyer)->get(route('product.show', $productId))->assertOk()
            ->assertSee('Pembayaran berhasil')
            ->assertSee('Lihat pesanan');
    }

    public function test_subscription_status_flow_and_redirect_to_subscription_page_with_active_until(): void
    {
        $payment = $this->subscriptionPayment();

        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));

        $this->pollStatus($payment)->assertJsonPath('status', 'paid')
            ->assertJsonPath('redirect_url', route('qris.success', $payment));

        $this->actingAs($this->batamSeller)->get(route('qris.success', $payment))
            ->assertRedirect(route('subscription.show'));

        $until = $this->batamSeller->fresh()->subscription_expires_at->locale('id')->translatedFormat('j F Y, H:i');
        // fresh(): actingAs memakai objek user di memori, yang belum tahu masa aktif barunya
        $this->actingAs($this->batamSeller->fresh())->get(route('subscription.show'))->assertOk()
            ->assertSee('Pembayaran berhasil')
            ->assertSee('Langganan Unlimited aktif sampai ' . $until)
            ->assertSee('Aktif sampai ' . $until);
    }

    public function test_success_route_before_approval_goes_back_to_pay_page(): void
    {
        $payment = $this->bookingPayment();

        $this->actingAs($this->buyer)->get(route('qris.success', $payment))->assertRedirect($payment->payUrl());
        $this->assertNull($payment->fresh()->notified_at);
    }

    // --- Ditolak dan kedaluwarsa ---

    public function test_rejected_returns_reason_and_pay_again_url(): void
    {
        $payment = $this->orderPayment();
        $this->upload($payment);

        $this->actingAs($this->admin)->post(route('admin.qris.reject', $payment), ['alasan' => 'Nominal di bukti tidak sesuai']);

        $this->pollStatus($payment)->assertExactJson([
            'status'           => 'rejected',
            'alasan_tolak'     => 'Nominal di bukti tidak sesuai',
            'redirect_url'     => null,
            'tagihan_baru_url' => route('order.payment', $payment->order_id), // tagihan yang sama masih bisa dibayar
        ]);
    }

    public function test_expired_is_reported_from_deadline_without_writing_to_database(): void
    {
        $payment = $this->bookingPayment();
        $productId = $payment->booking->product_id;
        $this->travel(25)->hours(); // lewat batas 24 jam, scheduler belum jalan

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(update|insert|delete)\b/i', $query->sql)) {
                $writes++;
            }
        });

        $this->pollStatus($payment)->assertExactJson([
            'status'           => 'expired',
            'alasan_tolak'     => null,
            'redirect_url'     => null,
            'tagihan_baru_url' => route('product.show', $productId),
        ]);

        $this->assertSame(0, $writes);
        $this->assertSame(QrisPayment::PENDING, $payment->fresh()->status);
    }

    public function test_expired_subscription_bill_points_to_subscription_page(): void
    {
        $payment = $this->subscriptionPayment();
        $this->travel(25)->hours();
        QrisPayment::expireOverdue();

        $this->assertSame(QrisPayment::EXPIRED, $payment->fresh()->status);
        $this->pollStatus($payment)->assertJsonPath('status', 'expired')
            ->assertJsonPath('tagihan_baru_url', route('subscription.show'));
    }

    public function test_status_poll_is_throttled(): void
    {
        $payment = $this->bookingPayment();

        foreach (range(1, 60) as $i) {
            $this->pollStatus($payment)->assertOk();
        }
        $this->pollStatus($payment)->assertStatus(429);
    }

    // --- Pemilik yang sudah meninggalkan halaman bayar ---

    public function test_banner_after_approval_shows_once_on_next_page(): void
    {
        $payment = $this->bookingPayment();
        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));
        $this->assertNull($payment->fresh()->notified_at);

        $this->actingAs($this->buyer)->get(route('home'))->assertOk()
            ->assertSee('Pembayaran berhasil')
            ->assertSee('Jaket Denim COD');
        $this->assertNotNull($payment->fresh()->notified_at);

        $this->actingAs($this->buyer)->get(route('home'))->assertOk()->assertDontSee('Pembayaran berhasil');
    }

    public function test_banner_is_not_shown_again_after_seeing_overlay_redirect(): void
    {
        $payment = $this->orderPayment();
        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));

        // Overlay -> pindah halaman: banner tampil sekali di halaman tujuan
        $this->actingAs($this->buyer)->followingRedirects()->get(route('qris.success', $payment))
            ->assertOk()->assertSee('Pembayaran berhasil');
        $this->assertNotNull($payment->fresh()->notified_at);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()->assertDontSee('Pembayaran berhasil');
    }

    public function test_banner_is_only_for_the_owner_and_not_for_unpaid_payments(): void
    {
        $paid = $this->bookingPayment();
        $this->upload($paid);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $paid));
        $this->orderPayment(); // masih pending

        $this->actingAs($this->batamSeller)->get(route('home'))->assertDontSee('Pembayaran berhasil');
        $this->assertNull($paid->fresh()->notified_at);

        $this->actingAs($this->buyer)->get(route('home'))->assertSee('Pembayaran berhasil');
        $this->assertSame(1, QrisPayment::whereNotNull('notified_at')->count());
    }

    public function test_approval_also_sends_in_app_database_notification(): void
    {
        $payment = $this->bookingPayment();
        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));

        Notification::assertSentTo($this->buyer, QrisPaymentApproved::class,
            fn (QrisPaymentApproved $n, array $channels) => $channels === ['mail', 'database']
                && $n->toArray($this->buyer)['title'] === 'Pembayaran berhasil');
    }

    // --- Halaman bayar ---

    public function test_pay_page_boots_status_polling_panel(): void
    {
        $payment = $this->bookingPayment();

        $this->actingAs($this->buyer)->get($payment->payUrl())->assertOk()
            ->assertSee('qrisPayPanel(', false)
            ->assertSee('Kirim bukti bayar')
            ->assertSee('Pembayaran berhasil'); // overlay sudah ada, ditampilkan Alpine saat paid

        $this->upload($payment);
        $this->actingAs($this->buyer)->get($payment->payUrl())->assertOk()
            ->assertSee('Bukti terkirim, menunggu admin memeriksa')
            ->assertDontSee('Kirim bukti bayar');
    }

    public function test_notified_at_migration_rolls_back_and_backfills_existing_paid_payments(): void
    {
        $payment = $this->bookingPayment();
        $this->upload($payment);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment));

        $migration = require database_path('migrations/2026_12_13_000002_add_notified_at_to_qris_payments_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('qris_payments', 'notified_at'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('qris_payments', 'notified_at'));
        // Pembayaran lunas lama tidak memunculkan banner massal setelah deploy
        $this->assertNotNull($payment->fresh()->notified_at);
    }
}
