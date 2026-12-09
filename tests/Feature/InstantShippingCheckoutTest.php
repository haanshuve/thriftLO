<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesQrisStatic;
use Tests\TestCase;

class InstantShippingCheckoutTest extends TestCase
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

    private function product(?int $instantCost = 15000, ?array $shipping = [['courier' => 'lionair', 'cost' => 40000]]): Product
    {
        return Product::create([
            'user_id' => $this->seller->id, 'title' => 'Jaket Denim', 'price' => 150000, 'image_url' => 'products/barang.jpg',
            'status' => 'Available', 'shipping_options' => $shipping, 'ongkir_instan' => $instantCost,
        ]);
    }

    private function checkout(Product $product, array $data)
    {
        return $this->actingAs($this->buyer)->from(route('product.show', $product))->post(route('order.store', $product), [
            'idempotency_key' => $this->formKey(), 'shipping_address' => 'Perumahan Taman Raya Tahap 3 Blok HR 04', ...$data,
        ]);
    }

    // --- Checkout ---

    public function test_buyer_can_checkout_with_instant_courier_for_batam_destination(): void
    {
        $product = $this->product();

        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame(Order::AWAITING_PAYMENT, $order->status);
        $this->assertSame('Kurir instan (dalam kota)', $order->courier);
        $this->assertSame(15000, (int) $order->shipping_cost);
        $this->assertSame(165000, (int) $order->total_price);
        $this->assertTrue($order->buyerChoseInstant());
        $this->assertSame('Booked', $product->fresh()->status);
    }

    public function test_instant_courier_is_rejected_for_outside_destination(): void
    {
        $product = $this->product();

        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'luar'])
            ->assertSessionHasErrors(['shipping_option' => 'Kurir instan hanya untuk tujuan Dalam Batam. Ganti tujuan atau pilih opsi pengiriman lain.']);

        $this->assertSame(0, Order::count());
        $this->assertSame('Available', $product->fresh()->status);
    }

    public function test_instant_courier_is_rejected_when_product_has_no_instant_tariff(): void
    {
        $product = $this->product(null);

        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSessionHasErrors(['shipping_option' => 'Kurir instan tidak tersedia untuk barang ini. Pilih opsi pengiriman lain.']);

        $this->assertSame(0, Order::count());
    }

    public function test_instant_courier_is_rejected_when_seller_moved_outside_batam(): void
    {
        $product = $this->product();
        $this->seller->update(['lokasi_lapak' => 'Luar Batam']);

        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSessionHasErrors('shipping_option');

        $this->assertSame(0, Order::count());
    }

    public function test_regular_option_still_works_alongside_instant(): void
    {
        $product = $this->product();

        $this->checkout($product, ['shipping_option' => 0, 'tujuan_pengiriman' => 'luar'])->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame('lionair', $order->courier);
        $this->assertSame(40000, (int) $order->shipping_cost);
        $this->assertFalse($order->buyerChoseInstant());
    }

    public function test_invalid_shipping_option_value_is_rejected(): void
    {
        $product = $this->product();

        $this->checkout($product, ['shipping_option' => 'gratis', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSessionHasErrors(['shipping_option' => 'Pilih opsi pengiriman yang tersedia.']);
    }

    // --- Halaman produk ---

    public function test_product_page_lists_instant_option_hidden_until_batam_destination(): void
    {
        $product = $this->product();

        $html = $this->actingAs($this->buyer)->get(route('product.show', $product))->assertOk()
            ->assertSee('lionair')
            ->assertSee('Kurir instan (dalam kota)')
            ->assertSee('data-instant-option', false)
            ->assertSee('value="instan" data-cost="15000"', false)
            ->getContent();
        $html = preg_replace('/\s+/', ' ', $html);

        // Belum memilih tujuan: baris kurir instan tersembunyi dan radionya nonaktif
        $this->assertStringContainsString('data-instant-option class="hidden', $html);
        $this->assertMatchesRegularExpression('/value="instan" data-cost="15000" required\s+disabled/', $html);
        // Tujuan dipilih sebelum daftar kurir supaya daftar bisa langsung menyesuaikan
        $this->assertLessThan(strpos($html, 'id="opsiPengiriman"'), strpos($html, 'Tujuan pengiriman</legend>'));
    }

    public function test_product_page_shows_instant_option_after_failed_checkout_with_batam_destination(): void
    {
        $product = $this->product();

        $html = $this->actingAs($this->buyer)->from(route('product.show', $product))->followingRedirects()
            ->post(route('order.store', $product), ['idempotency_key' => $this->formKey(), 'shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung'])
            ->assertSee('Alamat pengiriman wajib diisi.')
            ->getContent();
        $html = preg_replace('/\s+/', ' ', $html);

        $this->assertStringContainsString('data-instant-option class="flex', $html);
        $this->assertMatchesRegularExpression('/value="instan" data-cost="15000" required checked/', $html);
    }

    public function test_product_with_only_instant_tariff_still_offers_shipping(): void
    {
        $product = $this->product(12000, null);

        $this->assertTrue($product->offersShipping());
        $this->actingAs($this->buyer)->get(route('product.show', $product))->assertOk()
            ->assertSee('Pilih Pengiriman')
            ->assertSee('Kurir instan (dalam kota)')
            ->assertSee('Barang ini hanya bisa dikirim dengan kurir instan untuk tujuan Dalam Batam.')
            ->assertSee('Ongkir mulai Rp12.000');

        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'nongsa'])->assertSessionHasNoErrors();
        $this->assertSame(12000, (int) Order::sole()->shipping_cost);
    }

    public function test_product_page_has_no_instant_option_without_tariff_or_outside_seller(): void
    {
        $withoutTariff = $this->product(null);
        $this->actingAs($this->buyer)->get(route('product.show', $withoutTariff))->assertOk()
            ->assertDontSee('Kurir instan (dalam kota)');

        $outsideSeller = User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'lokasi_lapak' => 'Luar Batam']);
        $product = Product::create([
            'user_id' => $outsideSeller->id, 'title' => 'Sepatu', 'price' => 100000, 'image_url' => 'products/barang.jpg',
            'status' => 'Available', 'shipping_options' => [['courier' => 'JNE', 'cost' => 20000]], 'ongkir_instan' => 15000, // data lama/rusak
        ]);
        $this->actingAs($this->buyer)->get(route('product.show', $product))->assertOk()
            ->assertDontSee('Kurir instan (dalam kota)');
    }

    // --- Penjual mengatur tarif ---

    private function productPayload(array $overrides = []): array
    {
        return [
            'idempotency_key' => $this->formKey(), 'nama_barang' => 'Kemeja Flanel', 'mode_jual' => 'ecer', 'kategori' => 'Fashion',
            'harga' => 90000, 'grade' => config('thriftlo.grades')[0],
            'images' => [UploadedFile::fake()->image('kemeja.jpg')],
            'video_proof' => UploadedFile::fake()->create('kemeja.mp4', 2048, 'video/mp4'),
            ...$overrides,
        ];
    }

    public function test_batam_seller_can_set_instant_tariff_without_other_shipping_options(): void
    {
        Storage::fake('public');

        $this->actingAs($this->seller)->post(route('product.store'), $this->productPayload(['ongkir_instan' => 15000]))
            ->assertSessionHasNoErrors();

        $product = Product::sole();
        $this->assertSame(15000, $product->ongkir_instan);
        $this->assertNull($product->shipping_options);
        $this->assertSame(15000, $product->instantShippingCost());
    }

    public function test_instant_tariff_is_validated(): void
    {
        Storage::fake('public');

        $this->actingAs($this->seller)->post(route('product.store'), $this->productPayload(['ongkir_instan' => -5]))
            ->assertSessionHasErrorsIn('product', ['ongkir_instan' => 'Tarif kurir instan tidak boleh negatif.']);
        $this->actingAs($this->seller)->post(route('product.store'), $this->productPayload(['ongkir_instan' => 'lima ribu']))
            ->assertSessionHasErrorsIn('product', ['ongkir_instan' => 'Tarif kurir instan harus berupa angka rupiah tanpa titik atau koma.']);

        $this->assertSame(0, Product::count());
    }

    public function test_outside_seller_cannot_offer_instant_courier(): void
    {
        Storage::fake('public');
        $this->seller->update(['lokasi_lapak' => 'Luar Batam']);

        $this->actingAs($this->seller)->get('/dashboard')->assertOk()->assertDontSee('Tarif kurir instan dalam Batam');

        $this->actingAs($this->seller)->post(route('product.store'), $this->productPayload([
            'ongkir_instan' => 15000, 'shipping_options' => [['courier' => 'JNE', 'cost' => 20000]],
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Product::sole()->ongkir_instan);
    }

    public function test_seller_can_change_or_remove_instant_tariff_when_editing(): void
    {
        Storage::fake('public');
        $product = $this->product(15000);

        $this->actingAs($this->seller)->get(route('product.edit', $product->id))->assertOk()
            ->assertSee('Tarif kurir instan dalam Batam')
            ->assertSee('name="ongkir_instan" value="15000"', false);

        $payload = $this->productPayload(['images' => null, 'video_proof' => null, 'shipping_options' => [['courier' => 'lionair', 'cost' => 40000]]]);
        $this->actingAs($this->seller)->put(route('product.update', $product->id), [...$payload, 'ongkir_instan' => 20000])->assertSessionHasNoErrors();
        $this->assertSame(20000, $product->fresh()->ongkir_instan);

        $this->actingAs($this->seller)->put(route('product.update', $product->id), [...$payload, 'idempotency_key' => $this->formKey(), 'ongkir_instan' => ''])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->ongkir_instan);
    }

    // --- Lanjutan ke penjual ---

    public function test_ship_form_preselects_instant_courier_when_buyer_chose_it(): void
    {
        $product = $this->product();
        $this->checkout($product, ['shipping_option' => 'instan', 'tujuan_pengiriman' => 'batam', 'kecamatan' => 'sagulung']);
        $this->payOrder(Order::sole());
        $this->flushSession();

        $html = preg_replace('/\s+/', ' ', $this->actingAs($this->seller)->get('/dashboard')->assertOk()->getContent());
        $this->assertStringContainsString('<option value="instan" selected>', $html);
    }
}
