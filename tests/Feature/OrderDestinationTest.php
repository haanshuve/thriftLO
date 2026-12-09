<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesQrisStatic;
use Tests\TestCase;

class OrderDestinationTest extends TestCase
{
    use RefreshDatabase;
    use UsesQrisStatic;

    private User $seller;
    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useQrisStatic();
        $this->seller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Botania Vintage', 'lokasi_lapak' => 'Botania']);
        $this->buyer = User::factory()->create(['name' => 'Budi', 'role' => 'pembeli']);
    }

    private function product(): Product
    {
        return Product::create([
            'user_id' => $this->seller->id, 'title' => 'Jaket Denim', 'price' => 150000, 'image_url' => 'products/barang.jpg',
            'status' => 'Available', 'shipping_options' => [['courier' => 'Kurir dalam kota', 'cost' => 15000], ['courier' => 'JNE Reguler', 'cost' => 25000]],
        ]);
    }

    private function checkout(array $data, ?Product $product = null)
    {
        $product ??= $this->product();

        return $this->actingAs($this->buyer)->from(route('product.show', $product))->post(route('order.store', $product), [
            'idempotency_key' => $this->formKey(), 'shipping_option' => 0, ...$data,
        ]);
    }

    private function ship(Order $order, array $data)
    {
        return $this->actingAs($this->seller)->from('/dashboard')->patch(route('order.ship', $order), $data);
    }

    // --- Checkout: tujuan wajib dipilih ---

    public function test_checkout_stores_batam_destination_and_district(): void
    {
        $this->checkout(['shipping_address' => 'Perumahan Taman Raya Tahap 3 Blok HR 04', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertTrue($order->tujuan_batam);
        $this->assertSame('sagulung', $order->kecamatan);
        $this->assertSame('Dalam Batam · Kec. Sagulung', $order->destinationLabel());
    }

    public function test_checkout_outside_batam_ignores_district(): void
    {
        $this->checkout(['shipping_address' => 'Jl. Sudirman No. 1, Pekanbaru', 'tujuan_pengiriman' => 'luar', 'kecamatan' => 'sagulung'])
            ->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertFalse($order->tujuan_batam);
        $this->assertNull($order->kecamatan);
        $this->assertSame('Luar Batam', $order->destinationLabel());
    }

    public function test_destination_is_required(): void
    {
        $this->checkout(['shipping_address' => 'Jl. Sudirman No. 1'])
            ->assertSessionHasErrors(['tujuan_pengiriman' => 'Pilih tujuan pengiriman: Dalam Batam atau Luar Batam.']);

        $this->checkout(['shipping_address' => 'Jl. Sudirman No. 1', 'tujuan_pengiriman' => 'jakarta'])
            ->assertSessionHasErrors(['tujuan_pengiriman' => 'Pilih tujuan pengiriman: Dalam Batam atau Luar Batam.']);

        $this->assertSame(0, Order::count());
    }

    public function test_district_is_required_and_validated_for_batam_destination(): void
    {
        $this->checkout(['shipping_address' => 'Perumahan Taman Raya', 'tujuan_pengiriman' => 'batam'])
            ->assertSessionHasErrors(['kecamatan' => 'Pilih kecamatan tujuan di Batam.']);

        $this->checkout(['shipping_address' => 'Perumahan Taman Raya', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'pekanbaru'])
            ->assertSessionHasErrors(['kecamatan' => 'Pilih kecamatan tujuan dari daftar kecamatan Batam.']);

        $this->assertSame(0, Order::count());
    }

    public function test_checkout_form_shows_destination_choice_and_districts(): void
    {
        $product = $this->product();

        $this->actingAs($this->buyer)->get(route('product.show', $product))->assertOk()
            ->assertSee('Tujuan pengiriman')
            ->assertSee('name="tujuan_pengiriman" value="batam"', false)
            ->assertSee('name="tujuan_pengiriman" value="luar"', false)
            ->assertSee('Kecamatan tujuan')
            ->assertSee('Belakang Padang')
            ->assertSee('Galang')
            ->assertSee('Bulang');
    }

    public function test_failed_checkout_keeps_destination_and_shows_message(): void
    {
        $product = $this->product();

        $html = $this->actingAs($this->buyer)->from(route('product.show', $product))->followingRedirects()
            ->post(route('order.store', $product), ['idempotency_key' => $this->formKey(), 'shipping_option' => 0, 'tujuan_pengiriman' => 'batam'])
            ->assertSee('Pilih kecamatan tujuan di Batam.')
            ->getContent();

        // Pilihan "Dalam Batam" tetap tercentang setelah gagal validasi
        $this->assertStringContainsString('value="batam" x-model="tujuan" required checked', preg_replace('/\s+/', ' ', $html));
    }

    // --- Kurir instan mengikuti tujuan, bukan teks alamat ---

    public function test_instant_courier_available_for_batam_destination_without_batam_in_address(): void
    {
        $this->checkout(['shipping_address' => 'Perumahan Taman Raya Tahap 3 Blok HR 04', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'batam_kota']);
        $order = $this->payOrder(Order::sole());

        $this->assertArrayHasKey('instan', $order->kurirOptions());
        $this->ship($order, ['kurir' => 'instan', 'layanan_instan' => 'gosend'])->assertSessionHasNoErrors();
        $this->assertSame('instan', $order->fresh()->kurir);
    }

    public function test_instant_courier_unavailable_for_outside_destination_even_if_address_mentions_batam(): void
    {
        $this->checkout(['shipping_address' => 'Jl. Batam Raya No. 5, Batam Center, Batam', 'tujuan_pengiriman' => 'luar']);
        $order = $this->payOrder(Order::sole());

        $this->assertArrayNotHasKey('instan', $order->kurirOptions());
        $this->ship($order, ['kurir' => 'instan', 'layanan_instan' => 'gosend'])
            ->assertSessionHasErrorsIn('order' . $order->id, ['kurir']);
        $this->assertSame(Order::AWAITING_SHIPMENT, $order->fresh()->status);

        $this->flushSession();
        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertDontSee('<option value="instan"', false);
    }

    public function test_instant_courier_unavailable_when_seller_is_outside_batam(): void
    {
        $this->seller->update(['lokasi_lapak' => 'Luar Batam']);
        $this->checkout(['shipping_address' => 'Perumahan Taman Raya', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'nongsa']);

        $this->assertArrayNotHasKey('instan', Order::sole()->kurirOptions());
    }

    // --- Pesanan lama tanpa tujuan (tujuan_batam null) ---

    private function legacyOrder(): Order
    {
        $this->checkout(['shipping_address' => 'Perumahan Botania Garden, Batam', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'batam_kota']);
        $order = $this->payOrder(Order::sole());
        // Seperti baris yang dibuat sebelum migration tujuan_batam/kecamatan
        $order->forceFill(['tujuan_batam' => null, 'kecamatan' => null])->save();

        return $order->fresh();
    }

    public function test_legacy_order_without_destination_still_works_with_regular_courier(): void
    {
        $order = $this->legacyOrder();

        $this->assertNull($order->tujuan_batam);
        $this->assertNull($order->destinationLabel());
        // Teks alamat menyebut Batam, tapi tidak lagi ditebak: kurir instan tidak ditawarkan
        $this->assertArrayNotHasKey('instan', $order->kurirOptions());

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertSee('Tandai Sudah Dikirim')->assertDontSee('📍 Tujuan');
        $this->ship($order, ['kurir' => 'jne', 'nomor_resi' => 'JNE0012345678'])->assertSessionHasNoErrors();
        $this->flushSession();

        $this->actingAs($this->buyer)->get(route('bookings.index'))->assertOk()->assertSee('JNE0012345678');
        $this->actingAs($this->buyer)->patch(route('order.confirm', $order))->assertSessionHas('success');
        $this->assertTrue($order->fresh()->isReleased());
    }

    public function test_legacy_order_already_on_instant_courier_can_still_be_shown_and_corrected(): void
    {
        $order = $this->legacyOrder();
        $order->forceFill(['status' => Order::SHIPPED, 'dikirim_at' => now(), 'kurir' => 'instan', 'layanan_instan' => 'gosend'])->save();

        $this->assertArrayHasKey('instan', $order->fresh()->kurirOptions());
        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertSee('Kurir instan (dalam kota) · GoSend');

        $this->actingAs($this->seller)->from('/dashboard')->patch(route('order.tracking', $order), ['kurir' => 'instan', 'layanan_instan' => 'grab', 'tautan_lacak' => 'https://grab.onelink.me/x'])
            ->assertSessionHasNoErrors();
        $this->assertSame('grab', $order->fresh()->layanan_instan);
    }
}
