<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Barang penjual yang verifikasinya dicabut atau akunnya dinonaktifkan tidak boleh tayang
class SellerVerificationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private User $buyer;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->buyer = User::factory()->create(['role' => 'pembeli', 'seller_status' => 'verified']);
        $this->seller = User::factory()->create([
            'role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Toko Jaket', 'lokasi_lapak' => 'Batam Center',
        ]);
        $this->product = Product::create([
            'user_id' => $this->seller->id,
            'title' => 'Jaket Denim Levis Vintage',
            'price' => 250000,
            'image_url' => 'products/jaket.jpg',
            'status' => 'Available',
        ]);
    }

    private function assertListed(): void
    {
        $this->assertTrue(Product::visibleInCatalog()->whereKey($this->product->id)->exists());
        $this->get(route('home'))->assertOk()->assertSee('Jaket Denim Levis Vintage');
        $this->actingAs($this->buyer)->get(route('product.show', $this->product))->assertOk();
    }

    private function assertUnlisted(): void
    {
        $this->assertFalse(Product::visibleInCatalog()->whereKey($this->product->id)->exists());
        $this->get(route('home'))->assertOk()->assertDontSee('Jaket Denim Levis Vintage');
        $this->actingAs($this->buyer)->get(route('product.show', $this->product))->assertNotFound();
    }

    public function test_revoked_seller_disappears_and_reappears_when_restored(): void
    {
        $this->assertListed();

        $this->actingAs($this->admin)->post(route('admin.rejectSeller', $this->seller->id));
        $this->assertSame('rejected', $this->seller->fresh()->seller_status);
        $this->assertUnlisted();

        $this->actingAs($this->admin)->post(route('admin.verifySeller', $this->seller->id));
        $this->assertListed();
    }

    public function test_guest_also_gets_404_for_revoked_seller_product(): void
    {
        $this->seller->update(['seller_status' => 'rejected']);

        $this->get(route('product.show', $this->product))->assertNotFound();
    }

    public function test_sold_product_of_revoked_seller_is_also_hidden(): void
    {
        $this->product->update(['status' => 'Sold Out']);
        $this->seller->update(['seller_status' => 'rejected']);

        $this->actingAs($this->buyer)->get(route('product.show', $this->product))->assertNotFound();
    }

    public function test_deactivated_seller_products_are_hidden_then_restored(): void
    {
        $this->seller->forceFill(['deactivated_at' => now()])->save();
        $this->assertUnlisted();

        $this->seller->forceFill(['deactivated_at' => null])->save();
        $this->assertListed();
    }

    public function test_owner_and_admin_can_still_open_revoked_seller_product(): void
    {
        $this->seller->update(['seller_status' => 'rejected']);

        $this->actingAs($this->seller)->get(route('product.show', $this->product))->assertOk();
        $this->actingAs($this->admin)->get(route('product.show', $this->product))->assertOk();
    }

    public function test_revoked_seller_product_cannot_be_booked(): void
    {
        $this->seller->update(['seller_status' => 'rejected']);

        $this->actingAs($this->buyer)->post(route('product.book', $this->product->id), [
            'idempotency_key' => $this->formKey(),
            'lokasi_cod' => 'Depan Mega Mall',
            'waktu_cod' => now()->addDay()->format('Y-m-d H:i'),
            'meeting_latitude' => 1.1290,
            'meeting_longitude' => 104.0530,
            'qris_paid' => 1,
        ])->assertSessionHas('error');

        $this->assertSame('Available', $this->product->fresh()->status);
    }

    public function test_revoked_seller_cannot_update_product(): void
    {
        $this->seller->update(['seller_status' => 'rejected']);

        $this->actingAs($this->seller)->put(route('product.update', $this->product->id), [
            'nama_barang' => 'Judul Diganti',
            'harga' => 1,
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', fn (string $msg) => str_contains($msg, 'verifikasi penjualmu sedang tidak aktif'));

        $this->assertSame('Jaket Denim Levis Vintage', $this->product->fresh()->title);
    }

    public function test_verified_seller_can_still_reach_product_update(): void
    {
        $this->actingAs($this->seller)->put(route('product.update', $this->product->id), [])
            ->assertSessionHasErrorsIn('product', 'nama_barang');
    }
}
