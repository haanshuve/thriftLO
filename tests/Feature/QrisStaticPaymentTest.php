<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Product;
use App\Models\QrisPayment;
use App\Models\User;
use App\Notifications\QrisPaymentApproved;
use App\Notifications\QrisPaymentRejected;
use App\Notifications\QrisProofSubmitted;
use App\Payments\PaymentException;
use App\Services\Qris\StaticToDynamic;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * PAYMENT_DRIVER=qris_static: booking menunggu pembayaran -> pembeli unggah bukti -> admin setujui
 * (jalur Booking::markFeePaid yang sama dengan webhook Midtrans) / tolak; pending yang lewat batas
 * kedaluwarsa. Payload QRIS sintetis, dirangkai lewat StaticToDynamic::build.
 */
class QrisStaticPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;
    private User $buyer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();

        config([
            'payment.driver'                    => 'qris_static',
            'payment.qris_static.payload'       => self::syntheticStaticPayload(),
            'payment.qris_static.merchant_name' => 'TOKO CONTOH',
            'payment.qris_static.mode'          => 'dynamic',
            'payment.qris_static.unique_code'   => true,
            'payment.qris_static.expire_hours'  => 24,
        ]);

        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Lapak Nagoya', 'lokasi_lapak' => 'Nagoya']);
        $this->buyer = User::factory()->create(['role' => 'pembeli']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private static function syntheticStaticPayload(): string
    {
        return StaticToDynamic::finalize([
            ['00', '01'],
            ['01', '11'],
            ['26', StaticToDynamic::build([['00', 'ID.CO.CONTOH.WWW'], ['01', '936000000000000001'], ['03', 'UMI']])],
            ['52', '5999'],
            ['53', '360'],
            ['58', 'ID'],
            ['59', 'TOKO CONTOH'],
            ['60', 'BATAM'],
        ]);
    }

    private function product(string $title = 'Jaket Denim'): Product
    {
        return Product::create([
            'user_id' => $this->seller->id, 'title' => $title, 'price' => 100000, 'image_url' => 'products/x.jpg', 'status' => 'Available',
        ]);
    }

    private function book(Product $product, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->buyer)->post(route('product.book', $product->id), [
            'idempotency_key' => (string) Str::uuid(), 'lokasi_cod' => 'Nagoya Hill', 'meeting_latitude' => 1.1442,
            'meeting_longitude' => 104.0109, 'waktu_cod' => now()->addDay()->toDateTimeString(),
        ]);
    }

    private function bookAndGetPayment(?Product $product = null): QrisPayment
    {
        $this->book($product ?? $this->product());

        return QrisPayment::latest('id')->firstOrFail();
    }

    private function uploadProof(QrisPayment $payment, ?User $as = null, ?UploadedFile $file = null)
    {
        return $this->actingAs($as ?? $this->buyer)->post(route('booking.qrisProof', $payment->booking_id), [
            'bukti' => $file ?? UploadedFile::fake()->image('bukti.png', 600, 900)->size(300),
        ]);
    }

    private function awaitingBooking(string $title): Booking
    {
        $product = $this->product($title);
        $product->update(['status' => 'Booked']);

        return Booking::create([
            'product_id' => $product->id, 'user_id' => $this->buyer->id, 'qr_token' => 'TL-' . strtoupper(Str::random(8)),
            'cod_location' => 'Nagoya', 'cod_schedule' => now()->addDay(), 'status_cod' => Booking::AWAITING_PAYMENT,
            'booking_fee' => 2000, 'fee_status' => Booking::FEE_PENDING, 'payment_order_id' => 'TL-BKG-' . Str::ulid(),
            'payment_qr_string' => QrisPayment::BOOKING_QR_MARKER, 'payment_expires_at' => now()->addDay(),
        ]);
    }

    public function test_booking_creates_pending_payment_with_unique_code_and_dynamic_qr(): void
    {
        $product = $this->product();
        $response = $this->book($product);

        $booking = Booking::sole();
        $payment = QrisPayment::sole();
        $response->assertRedirect(route('booking.pay', $booking));

        $this->assertSame(Booking::AWAITING_PAYMENT, $booking->status_cod);
        $this->assertSame('Booked', $product->fresh()->status);
        $this->assertSame(QrisPayment::PENDING, $payment->status);
        $this->assertSame(2000, $payment->base_amount);
        $this->assertGreaterThanOrEqual(1, $payment->unique_code);
        $this->assertLessThanOrEqual(99, $payment->unique_code);
        $this->assertSame(2000 + $payment->unique_code, $payment->total_amount);
        $this->assertSame($payment->total_amount, $payment->active_total);
        $this->assertTrue($payment->expires_at->between(now()->addHours(24)->subMinute(), now()->addHours(24)->addMinute()));
        $this->assertSame($payment->expires_at->timestamp, $booking->payment_expires_at->timestamp);
        // Payload merchant tidak disalin ke database
        $this->assertSame(QrisPayment::BOOKING_QR_MARKER, $booking->payment_qr_string);

        // QR dinamis berisi nominal yang benar
        $this->assertContains(['54', (string) $payment->total_amount], StaticToDynamic::parse($payment->qrPayload()));

        $total = 'Rp' . number_format($payment->total_amount, 0, ',', '.');
        $this->actingAs($this->buyer)->get(route('booking.pay', $booking))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee($total)
            ->assertSee('payCountdown', false)
            ->assertSee('Kirim bukti bayar')
            ->assertSee('TOKO CONTOH')
            ->assertDontSee($booking->qr_token)
            ->assertDontSee(self::syntheticStaticPayload(), false);
    }

    public function test_unique_code_can_be_disabled_in_dynamic_mode(): void
    {
        config(['payment.qris_static.unique_code' => false]);

        $payment = $this->bookAndGetPayment();

        $this->assertSame(0, $payment->unique_code);
        $this->assertSame(2000, $payment->total_amount);
        $this->assertNull($payment->active_total);
    }

    public function test_invalid_payload_releases_booking_without_charge(): void
    {
        config(['payment.qris_static.payload' => substr(self::syntheticStaticPayload(), 0, -4) . '0000']);
        $product = $this->product();

        $this->book($product)->assertRedirect(route('product.show', $product));

        $this->assertSame('Cancelled', Booking::sole()->status_cod);
        $this->assertSame('Available', $product->fresh()->status);
        $this->assertSame(0, QrisPayment::count());
    }

    public function test_full_flow_upload_then_admin_approves_and_booking_is_paid(): void
    {
        $payment = $this->bookAndGetPayment();
        $booking = $payment->booking;

        $this->uploadProof($payment)->assertRedirect(route('booking.pay', $booking))->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame(QrisPayment::SUBMITTED, $payment->status);
        $this->assertNotNull($payment->proof_uploaded_at);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'bukti bayar tidak boleh di disk public');
        Notification::assertSentTo($this->admin, QrisProofSubmitted::class);
        Notification::assertNotSentTo($this->buyer, QrisProofSubmitted::class);

        $this->actingAs($this->buyer)->get(route('booking.pay', $booking))->assertOk()
            ->assertSee('Menunggu verifikasi admin')->assertDontSee('Kirim bukti bayar');
        $this->actingAs($this->buyer)->get(route('qris.proof', $payment))->assertOk();

        // Bukti yang menunggu verifikasi tidak kedaluwarsa walau lewat batas bayar
        $this->travel(25)->hours();
        $this->artisan('thriftlo:qris-expire')->assertSuccessful();
        Booking::releaseExpiredPayments();
        $this->assertSame(QrisPayment::SUBMITTED, $payment->fresh()->status);
        $this->assertTrue($booking->fresh()->isAwaitingPayment());

        $this->actingAs($this->admin)->get(route('admin.qris'))->assertOk()
            ->assertSee('Rp' . number_format($payment->total_amount, 0, ',', '.'))
            ->assertSee(route('qris.proof', $payment), false);
        $this->actingAs($this->admin)->get(route('qris.proof', $payment))->assertOk();

        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment))
            ->assertRedirect(route('admin.qris'))->assertSessionHas('success');

        $booking->refresh();
        $payment->refresh();
        $this->assertSame('Pending', $booking->status_cod);
        $this->assertTrue($booking->isActive());
        $this->assertSame(Booking::FEE_PAID, $booking->fee_status);
        $this->assertSame('settlement', $booking->payment_status);
        $this->assertNotNull($booking->paid_at);
        $this->assertSame(QrisPayment::PAID, $payment->status);
        $this->assertSame($this->admin->id, (int) $payment->reviewed_by);
        $this->assertNull($payment->active_total);
        Notification::assertSentToTimes($this->buyer, QrisPaymentApproved::class, 1);

        $this->actingAs($this->buyer)->getJson(route('booking.payStatus', $booking))->assertExactJson(['status' => 'paid']);

        // Persetujuan kedua (klik ganda) tidak memproses ulang
        $paidAt = $booking->paid_at;
        $this->travel(5)->minutes();
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'tidak diproses ulang'));
        $this->assertEquals($paidAt, $booking->fresh()->paid_at);
        Notification::assertSentToTimes($this->buyer, QrisPaymentApproved::class, 1);

        // Sudah lunas: tidak bisa unggah bukti lagi
        $this->uploadProof($payment)->assertRedirect(route('booking.pay', $booking));
        $this->assertSame(QrisPayment::PAID, $payment->fresh()->status);
    }

    public function test_admin_rejects_with_reason_and_buyer_can_reupload(): void
    {
        $payment = $this->bookAndGetPayment();
        $this->uploadProof($payment);
        $firstProof = $payment->fresh()->proof_path;

        // Alasan wajib
        $this->actingAs($this->admin)->post(route('admin.qris.reject', $payment), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->assertSame(QrisPayment::SUBMITTED, $payment->fresh()->status);

        $this->actingAs($this->admin)->post(route('admin.qris.reject', $payment), ['alasan' => 'Nominal di bukti tidak sesuai total'])
            ->assertRedirect(route('admin.qris'))->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame(QrisPayment::REJECTED, $payment->status);
        $this->assertSame('Nominal di bukti tidak sesuai total', $payment->reject_reason);
        $this->assertSame($payment->total_amount, $payment->active_total, 'nominal tetap dipegang selama bisa unggah ulang');
        $this->assertTrue($payment->booking->isAwaitingPayment());
        Notification::assertSentTo($this->buyer, QrisPaymentRejected::class);

        $this->actingAs($this->buyer)->get(route('booking.pay', $payment->booking))->assertOk()
            ->assertSee('Bukti sebelumnya ditolak admin')->assertSee('Nominal di bukti tidak sesuai total')->assertSee('Kirim bukti bayar');

        // Yang sudah ditolak tidak bisa disetujui
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $payment))->assertSessionHas('error');
        $this->assertSame(Booking::FEE_PENDING, $payment->booking->fresh()->fee_status);

        // Unggah ulang mengganti bukti lama
        $this->uploadProof($payment)->assertSessionHas('success');
        $payment->refresh();
        $this->assertSame(QrisPayment::SUBMITTED, $payment->status);
        $this->assertNull($payment->reject_reason);
        Storage::disk('local')->assertMissing($firstProof);
        Storage::disk('local')->assertExists($payment->proof_path);
    }

    public function test_reject_after_deadline_releases_booking(): void
    {
        $payment = $this->bookAndGetPayment();
        $this->uploadProof($payment);
        $this->travel(25)->hours();

        $this->actingAs($this->admin)->post(route('admin.qris.reject', $payment), ['alasan' => 'Bukti tidak sesuai']);

        $this->assertSame(QrisPayment::EXPIRED, $payment->fresh()->status);
        $this->assertSame('Cancelled', $payment->booking->fresh()->status_cod);
        $this->assertSame('Available', $payment->booking->product->fresh()->status);
    }

    public function test_pending_payment_expires_and_paid_one_is_untouched(): void
    {
        $pending = $this->bookAndGetPayment($this->product('Kemeja Flanel'));
        $paid = $this->bookAndGetPayment($this->product('Sepatu Kets'));
        $this->uploadProof($paid);
        $this->actingAs($this->admin)->post(route('admin.qris.approve', $paid));

        // Belum lewat batas: tidak ada yang kedaluwarsa
        $this->travel(23)->hours();
        $this->artisan('thriftlo:qris-expire')->expectsOutputToContain('0 pembayaran')->assertSuccessful();
        $this->assertSame(QrisPayment::PENDING, $pending->fresh()->status);

        $this->travel(2)->hours();
        $this->artisan('thriftlo:qris-expire')->expectsOutputToContain('1 pembayaran')->assertSuccessful();

        $pending->refresh();
        $this->assertSame(QrisPayment::EXPIRED, $pending->status);
        $this->assertNull($pending->active_total);
        $this->assertSame('Cancelled', $pending->booking->status_cod);
        $this->assertNull($pending->booking->fee_status);
        $this->assertSame('Available', $pending->booking->product->status);

        $this->assertSame(QrisPayment::PAID, $paid->fresh()->status);
        $this->assertSame('Pending', $paid->booking->fresh()->status_cod);
        $this->assertSame(Booking::FEE_PAID, $paid->booking->fresh()->fee_status);

        // Kedaluwarsa: tidak bisa unggah bukti lagi
        $this->uploadProof($pending)->assertSessionHas('error');
        $this->assertSame(QrisPayment::EXPIRED, $pending->fresh()->status);
    }

    public function test_expire_command_is_scheduled_every_ten_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'thriftlo:qris-expire'));

        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
    }

    public function test_unauthorized_access_is_forbidden(): void
    {
        $payment = $this->bookAndGetPayment();
        $stranger = User::factory()->create(['role' => 'pembeli']);

        // Pembeli lain tidak boleh melihat halaman bayar atau mengunggah bukti
        $this->actingAs($stranger)->get(route('booking.pay', $payment->booking))->assertForbidden();
        $this->uploadProof($payment, $stranger)->assertForbidden();
        $this->assertSame(QrisPayment::PENDING, $payment->fresh()->status);

        // Bukti hanya untuk pemilik dan admin
        $this->uploadProof($payment);
        $this->actingAs($stranger)->get(route('qris.proof', $payment))->assertForbidden();
        $this->actingAs($this->seller)->get(route('qris.proof', $payment))->assertForbidden();

        // Hanya admin yang boleh memverifikasi
        $this->actingAs($this->buyer)->get(route('admin.qris'))->assertForbidden();
        $this->actingAs($this->buyer)->post(route('admin.qris.approve', $payment))->assertForbidden();
        $this->actingAs($this->seller)->post(route('admin.qris.reject', $payment), ['alasan' => 'x'])->assertForbidden();
        $this->assertSame(QrisPayment::SUBMITTED, $payment->fresh()->status);
        $this->assertTrue($payment->booking->fresh()->isAwaitingPayment());
    }

    public function test_guest_cannot_view_proof(): void
    {
        $payment = $this->bookAndGetPayment();
        $this->uploadProof($payment);
        auth()->logout();

        $this->get(route('qris.proof', $payment))->assertRedirect(route('login'));
    }

    public function test_proof_upload_validates_type_and_size(): void
    {
        $payment = $this->bookAndGetPayment();

        $this->uploadProof($payment, null, UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'))->assertSessionHasErrors('bukti');
        $this->uploadProof($payment, null, UploadedFile::fake()->image('bukti.jpg')->size(2049))->assertSessionHasErrors('bukti');
        $this->uploadProof($payment, null, UploadedFile::fake()->image('bukti.gif'))->assertSessionHasErrors('bukti');

        $this->assertSame(QrisPayment::PENDING, $payment->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->uploadProof($payment, null, UploadedFile::fake()->image('bukti.jpg')->size(2048))->assertSessionHasNoErrors();
        $this->assertSame(QrisPayment::SUBMITTED, $payment->fresh()->status);
    }

    public function test_proof_upload_is_rate_limited(): void
    {
        $payment = $this->bookAndGetPayment();
        $invalid = fn () => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf');

        for ($i = 0; $i < 5; $i++) {
            $this->uploadProof($payment, null, $invalid())->assertStatus(302);
        }

        $this->uploadProof($payment, null, $invalid())->assertStatus(429);
    }

    public function test_unique_codes_never_collide_between_active_payments(): void
    {
        $totals = [];
        for ($i = 0; $i < QrisPayment::MAX_UNIQUE_CODE; $i++) {
            $totals[] = QrisPayment::open($this->awaitingBooking("Barang {$i}"), QrisPayment::MODE_DYNAMIC, true, now()->addDay())->total_amount;
        }

        sort($totals);
        $this->assertSame(range(2001, 2099), $totals);

        // Semua kode untuk nominal ini sedang dipakai: tagihan ke-100 ditolak, bukan bentrok
        try {
            QrisPayment::open($this->awaitingBooking('Barang 100'), QrisPayment::MODE_DYNAMIC, true, now()->addDay());
            $this->fail('Pembayaran ke-100 seharusnya ditolak');
        } catch (PaymentException) {
            $this->assertSame(QrisPayment::MAX_UNIQUE_CODE, QrisPayment::count());
        }

        // Setelah satu kedaluwarsa, nominalnya bisa dipakai lagi
        $freed = QrisPayment::first();
        $this->assertTrue($freed->booking->failPayment('expire'));
        $this->assertNull($freed->fresh()->active_total);
        $reused = QrisPayment::open($this->awaitingBooking('Barang 101'), QrisPayment::MODE_DYNAMIC, true, now()->addDay());
        $this->assertSame($freed->total_amount, $reused->total_amount);
    }

    public function test_database_rejects_duplicate_active_total(): void
    {
        $first = QrisPayment::open($this->awaitingBooking('A'), QrisPayment::MODE_DYNAMIC, true, now()->addDay());

        $this->expectException(UniqueConstraintViolationException::class);
        QrisPayment::create([
            'booking_id' => $this->awaitingBooking('B')->id, 'user_id' => $this->buyer->id, 'mode' => QrisPayment::MODE_DYNAMIC,
            'base_amount' => 2000, 'unique_code' => $first->unique_code, 'total_amount' => $first->total_amount,
            'status' => QrisPayment::PENDING, 'expires_at' => now()->addDay(),
        ]);
    }

    public function test_static_unique_mode_shows_original_qr_and_exact_amount_instruction(): void
    {
        $image = storage_path('framework/testing/qris-static-test.png');
        if (!is_dir(dirname($image))) {
            mkdir(dirname($image), 0777, true);
        }
        // PNG 1x1 sintetis
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        try {
            config([
                'payment.qris_static.mode'        => 'static_unique',
                'payment.qris_static.unique_code' => false, // diabaikan: static_unique selalu berkode unik
                'payment.qris_static.image'       => $image,
            ]);

            $payment = $this->bookAndGetPayment();
            $this->assertSame(QrisPayment::MODE_STATIC_UNIQUE, $payment->mode);
            $this->assertGreaterThan(0, $payment->unique_code);

            $total = 'Rp' . number_format($payment->total_amount, 0, ',', '.');
            $this->actingAs($this->buyer)->get(route('booking.pay', $payment->booking))->assertOk()
                ->assertSee('Transfer tepat')
                ->assertSee($total)
                ->assertSee('<img src="' . route('qris.staticImage', $payment) . '"', false)
                ->assertDontSee('Nominalnya sudah terisi otomatis');

            $this->actingAs($this->buyer)->get(route('qris.staticImage', $payment))->assertOk();
            $this->actingAs(User::factory()->create())->get(route('qris.staticImage', $payment))->assertForbidden();
        } finally {
            @unlink($image);
        }
    }

    public function test_static_unique_without_image_does_not_hold_product(): void
    {
        config(['payment.qris_static.mode' => 'static_unique', 'payment.qris_static.image' => 'tidak/ada.png']);
        $product = $this->product();

        $this->book($product)->assertRedirect(route('product.show', $product));

        $this->assertSame('Available', $product->fresh()->status);
        $this->assertSame(0, QrisPayment::count());
    }

    public function test_payment_check_reports_qris_without_printing_payload(): void
    {
        $this->artisan('thriftlo:payment-check')
            ->expectsOutputToContain('Siap: biaya booking COD dibayar lewat QRIS statis')
            ->doesntExpectOutputToContain(self::syntheticStaticPayload())
            ->assertSuccessful();

        config(['payment.qris_static.payload' => substr(self::syntheticStaticPayload(), 0, -4) . '0000']);
        $this->artisan('thriftlo:payment-check')
            ->expectsOutputToContain('CRC payload QRIS tidak valid')
            ->assertFailed();
    }
}
