<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Jakarta Retro', 'lokasi_lapak' => 'Luar Batam']);
        $this->buyer = User::factory()->create(['name' => 'Budi', 'role' => 'pembeli']);
    }

    private function order(): Order
    {
        $product = Product::create([
            'user_id' => $this->seller->id,
            'title' => 'Jaket Kulit',
            'price' => 150000,
            'image_url' => 'products/barang.jpg',
            'status' => 'Available',
            'shipping_options' => [['courier' => 'JNE Reguler', 'cost' => 18000]],
        ]);
        $this->actingAs($this->buyer)->post(route('order.store', $product), [
            'idempotency_key' => $this->formKey(), 'shipping_option' => 0, 'shipping_address' => 'Jl. Sudirman No. 1, Pekanbaru',
        ]);

        return Order::sole();
    }

    private function ship(Order $order, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->from('/dashboard')->patch(route('order.ship', $order), $data);
    }

    private function correct(Order $order, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->seller)->from('/dashboard')->patch(route('order.tracking', $order), $data);
    }

    // --- Menandai dikirim ---

    public function test_seller_marks_shipped_with_courier_and_resi(): void
    {
        $order = $this->order();

        $this->ship($order, ['kurir' => 'jnt', 'nomor_resi' => ' jp1234567890 '])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::SHIPPED, $order->status);
        $this->assertSame('jnt', $order->kurir);
        $this->assertSame('JP1234567890', $order->nomor_resi); // dirapikan: spasi tepi dibuang, huruf besar
        $this->assertNotNull($order->dikirim_at);
        $this->assertSame('J&T', $order->kurirLabel());
    }

    public function test_resi_and_courier_are_required_to_mark_shipped(): void
    {
        $order = $this->order();

        $this->ship($order, [])
            ->assertRedirect('/dashboard')
            ->assertSessionHasErrorsIn('order' . $order->id, [
                'kurir' => 'Pilih kurir yang dipakai untuk mengirim.',
                'nomor_resi' => 'Nomor resi wajib diisi.',
            ]);

        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => '   '])
            ->assertSessionHasErrorsIn('order' . $order->id, ['nomor_resi' => 'Nomor resi wajib diisi.']);

        $order->refresh();
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->status);
        $this->assertNull($order->dikirim_at);
        $this->assertNull($order->nomor_resi);
    }

    #[DataProvider('invalidResi')]
    public function test_resi_format_is_validated(string $resi): void
    {
        $order = $this->order();

        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => $resi])
            ->assertSessionHasErrorsIn('order' . $order->id, [
                'nomor_resi' => 'Nomor resi harus 6-30 karakter berupa huruf dan angka saja, tanpa spasi atau tanda baca.',
            ]);

        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);
    }

    public static function invalidResi(): array
    {
        return [
            'terlalu pendek'     => ['AB123'],
            'terlalu panjang'    => [str_repeat('A1', 15) . 'X'], // 31 karakter
            'ada spasi'          => ['JP 1234567890'],
            'ada tanda baca'     => ['JP-1234567890'],
            'karakter non-ASCII' => ['JP12345678é'],
        ];
    }

    public function test_resi_length_boundaries_are_accepted(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'pos', 'nomor_resi' => 'AB1234'])->assertSessionHasNoErrors();
        $this->assertSame('AB1234', $order->fresh()->nomor_resi);

        $resi = str_repeat('9', 30);
        $this->correct($order, ['kurir' => 'sicepat', 'nomor_resi' => $resi])->assertSessionHasNoErrors();
        $this->assertSame($resi, $order->fresh()->nomor_resi);
    }

    public function test_courier_must_come_from_the_list(): void
    {
        $order = $this->order();

        $this->ship($order, ['kurir' => 'gojek', 'nomor_resi' => 'JP1234567890'])
            ->assertSessionHasErrorsIn('order' . $order->id, ['kurir' => 'Pilih kurir dari daftar yang tersedia.']);
    }

    public function test_only_order_seller_can_fill_resi(): void
    {
        $order = $this->order();
        $otherSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified']);
        $data = ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678'];

        $this->ship($order, $data, $otherSeller)->assertForbidden();
        $this->ship($order, $data, $this->buyer)->assertForbidden();
        // Orang lain mendapat 403 walau datanya tidak valid (cek pemilik sebelum validasi)
        $this->ship($order, [], $otherSeller)->assertForbidden();
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);

        $this->ship($order, $data)->assertSessionHas('success');

        $this->correct($order, ['kurir' => 'pos', 'nomor_resi' => 'HACK123456'], $otherSeller)->assertForbidden();
        $this->correct($order, ['kurir' => 'pos', 'nomor_resi' => 'HACK123456'], $this->buyer)->assertForbidden();
        $this->assertSame('JNE0012345678', $order->fresh()->nomor_resi);
    }

    public function test_marking_shipped_twice_keeps_first_resi_and_time(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
        $order->refresh()->forceFill(['dikirim_at' => now()->subDay()])->save();
        $shippedAt = $order->fresh()->dikirim_at;

        $this->ship($order, ['kurir' => 'pos', 'nomor_resi' => 'POS0000000001'])->assertSessionHas('error');

        $order->refresh();
        $this->assertSame('JNE0012345678', $order->nomor_resi);
        $this->assertEquals($shippedAt, $order->dikirim_at);
    }

    // --- Koreksi resi ---

    public function test_seller_can_correct_resi_before_buyer_confirms_without_moving_auto_release(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
        $order->refresh()->forceFill(['dikirim_at' => now()->subDays(2)])->save();
        $releaseAt = $order->fresh()->autoReleaseAt();

        $this->correct($order, ['kurir' => 'sicepat', 'nomor_resi' => 'scp9876543210'])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('sicepat', $order->kurir);
        $this->assertSame('SCP9876543210', $order->nomor_resi);
        $this->assertEquals($releaseAt, $order->autoReleaseAt()); // dikirim_at tidak bergeser
    }

    public function test_correction_is_validated_too(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);

        $this->correct($order, ['kurir' => 'jne', 'nomor_resi' => 'X1'])
            ->assertSessionHasErrorsIn('order' . $order->id, ['nomor_resi']);
        $this->assertSame('JNE0012345678', $order->fresh()->nomor_resi);
    }

    public function test_resi_cannot_be_corrected_after_buyer_confirms(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
        $this->actingAs($this->buyer)->patch(route('order.confirm', $order))->assertSessionHas('success');

        $this->correct($order, ['kurir' => 'pos', 'nomor_resi' => 'POS0000000001'])
            ->assertSessionHas('error', 'Resi tidak bisa diubah lagi karena pembeli sudah mengonfirmasi barang diterima.');
        $this->assertSame('JNE0012345678', $order->fresh()->nomor_resi);

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertDontSee('Koreksi resi');
    }

    public function test_resi_cannot_be_set_through_correction_before_shipping(): void
    {
        $order = $this->order();

        $this->correct($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678'])
            ->assertSessionHas('error', 'Pesanan ini belum ditandai dikirim.');
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);
        $this->assertNull($order->fresh()->dikirim_at);
    }

    // --- Tampilan ---

    public function test_seller_dashboard_shows_ship_form_then_resi_with_correction(): void
    {
        $order = $this->order();

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()
            ->assertSee('Isi kurir dan nomor resinya.')
            ->assertSee('name="nomor_resi"', false)
            ->assertSee('<option value="anteraja"', false)
            ->assertSee('Pos Indonesia')
            ->assertSee('Lainnya');

        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()
            ->assertSee('JNE0012345678')
            ->assertSee('Koreksi resi')
            ->assertDontSee('Isi kurir dan nomor resinya.');
    }

    public function test_validation_error_shows_on_the_order_card_and_keeps_input(): void
    {
        $order = $this->order();

        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JP-12']);

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()
            ->assertSee('Nomor resi harus 6-30 karakter berupa huruf dan angka saja')
            ->assertSee('value="JP-12"', false);
    }

    public function test_buyer_sees_courier_resi_copy_button_tracking_link_and_timeline(): void
    {
        $order = $this->order();

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Dibayar')
            ->assertSee('Menunggu penjual mengirim')
            ->assertDontSee('Salin resi');

        $this->ship($order, ['kurir' => 'sicepat', 'nomor_resi' => 'SCP000111222']);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('SiCepat')
            ->assertSee('SCP000111222')
            ->assertSee('data-token="SCP000111222"', false)
            ->assertSee('Salin resi')
            ->assertSee('Lacak paket di situs SiCepat')
            ->assertSee('href="' . config('thriftlo.kurir.sicepat.tracking_url') . '"', false)
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertSee('Dikirim ' . $order->fresh()->dikirim_at->format('d M Y, H:i'))
            ->assertSee('Menunggu konfirmasimu');

        $this->actingAs($this->buyer)->patch(route('order.confirm', $order));

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('Diterima · dana dicairkan')
            ->assertDontSee('Menunggu konfirmasimu');
    }

    public function test_buyer_sees_no_tracking_link_for_other_courier(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'lainnya', 'nomor_resi' => 'LP123456789']);

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()
            ->assertSee('LP123456789')
            ->assertDontSee('Lacak paket di situs')
            ->assertSee('Tanyakan halaman lacak paketnya ke penjual');
    }

    public function test_other_buyer_does_not_see_resi(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
        $stranger = User::factory()->create(['role' => 'pembeli']);
        $this->flushSession(); // buang flash "ditandai dikirim dengan resi ..." milik penjual dari sesi test

        $this->actingAs($stranger)->get(route('bookings.index'))->assertOk()->assertDontSee('JNE0012345678');
    }

    // --- Escrow tetap dihitung dari waktu dikirim ---

    public function test_auto_release_counts_from_dikirim_at(): void
    {
        $order = $this->order();
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678']);
        $days = (int) config('thriftlo.escrow.auto_release_days');

        $order->refresh()->forceFill(['created_at' => now()->subDays($days + 5), 'dikirim_at' => now()->subDays($days)->addMinute()])->save();
        $this->assertSame(0, Order::releaseOverdue()); // dipesan lama, tapi baru dikirim: belum cair

        $order->forceFill(['dikirim_at' => now()->subDays($days)->subMinute()])->save();
        $this->assertSame(1, Order::releaseOverdue());
        $this->assertSame(Order::RELEASED_AUTOMATICALLY, $order->fresh()->release_method);
    }
}
