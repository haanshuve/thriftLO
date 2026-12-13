<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\User;
use App\Notifications\ProductRequestMatched;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// One to Buy: penjual yang punya barang Available di kategori yang sama diberi tahu
class ProductRequestNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->buyer = User::factory()->create(['role' => 'pembeli', 'seller_status' => 'verified']);
    }

    private function seller(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'penjual', 'seller_status' => 'verified', 'lokasi_lapak' => 'Batam Center', ...$attributes]);
    }

    private function product(User $owner, string $kategori = 'Sepatu', string $status = 'Available'): Product
    {
        return Product::create([
            'user_id' => $owner->id,
            'title' => 'Barang ' . $kategori,
            'price' => 100000,
            'image_url' => 'products/x.jpg',
            'kategori' => $kategori,
            'status' => $status,
        ]);
    }

    private function postRequest(?User $as = null, string $kategori = 'Sepatu')
    {
        return $this->actingAs($as ?? $this->buyer)->post(route('requests.store'), [
            'nama_barang' => 'Sepatu Dr. Martens',
            'kategori' => $kategori,
            'budget_maksimal' => 700000,
            'lokasi_cod' => 'Nagoya Hill',
            'deskripsi' => 'Ukuran 42, warna hitam',
        ]);
    }

    public function test_matching_seller_is_notified_with_title_and_link(): void
    {
        $seller = $this->seller();
        $this->product($seller);

        $this->postRequest()->assertSessionHasNoErrors()->assertSessionHas('success');

        $request = ProductRequest::sole();
        Notification::assertSentTo($seller, ProductRequestMatched::class, function (ProductRequestMatched $n) use ($request, $seller) {
            $mail = $n->toMail($seller);

            return $n->productRequest->is($request)
                && str_contains($mail->subject, 'Sepatu Dr. Martens')
                && $mail->actionUrl === route('requests.index') . '#request-' . $request->id;
        });
    }

    public function test_seller_with_other_category_is_not_notified(): void
    {
        $other = $this->seller();
        $this->product($other, 'Elektronik');

        $this->postRequest();

        Notification::assertNotSentTo($other, ProductRequestMatched::class);
    }

    public function test_seller_without_available_product_in_category_is_not_notified(): void
    {
        $soldOut = $this->seller();
        $this->product($soldOut, 'Sepatu', 'Sold Out');
        $takenDown = $this->seller();
        $this->product($takenDown)->forceFill(['taken_down_at' => now()])->save();

        $this->postRequest();

        Notification::assertNothingSent();
    }

    public function test_unverified_or_deactivated_sellers_are_not_notified(): void
    {
        $pending = $this->seller(['seller_status' => 'pending']);
        $this->product($pending);
        $rejected = $this->seller(['seller_status' => 'rejected']);
        $this->product($rejected);
        $deactivated = $this->seller(['deactivated_at' => now()]);
        $this->product($deactivated);

        $this->postRequest();

        Notification::assertNothingSent();
    }

    public function test_request_owner_is_not_notified_even_if_they_sell_the_category(): void
    {
        $sellerBuyer = $this->seller();
        $this->product($sellerBuyer);
        $otherSeller = $this->seller();
        $this->product($otherSeller);

        $this->postRequest($sellerBuyer);

        Notification::assertNotSentTo($sellerBuyer, ProductRequestMatched::class);
        Notification::assertSentTo($otherSeller, ProductRequestMatched::class);
    }

    public function test_no_duplicate_notification_for_same_request_and_seller(): void
    {
        $seller = $this->seller();
        $this->product($seller);
        $this->product($seller); // dua barang cocok tetap satu notifikasi

        $this->postRequest();
        $request = ProductRequest::sole();

        // Pemanggilan ulang (mis. retry) tidak mengirim lagi
        $this->assertSame(0, $request->notifyMatchingSellers());

        Notification::assertSentToTimes($seller, ProductRequestMatched::class, 1);
        $this->assertDatabaseCount('product_request_notifications', 1);
    }

    public function test_at_most_twenty_sellers_are_notified_per_request(): void
    {
        for ($i = 0; $i < ProductRequest::MAX_NOTIFIED_SELLERS + 3; $i++) {
            $this->product($this->seller());
        }

        $this->postRequest();

        Notification::assertSentTimes(ProductRequestMatched::class, ProductRequest::MAX_NOTIFIED_SELLERS);
    }
}
