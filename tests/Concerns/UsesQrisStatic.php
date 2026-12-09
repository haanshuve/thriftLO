<?php

namespace Tests\Concerns;

use App\Models\Order;
use App\Models\User;
use App\Services\Qris\StaticToDynamic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// PAYMENT_DRIVER=qris_static dengan payload QRIS SINTETIS (bukan QRIS merchant sungguhan)
trait UsesQrisStatic
{
    protected static function syntheticStaticPayload(): string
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

    protected function useQrisStatic(array $overrides = []): void
    {
        config(array_merge([
            'payment.driver'                    => 'qris_static',
            'payment.qris_static.payload'       => self::syntheticStaticPayload(),
            'payment.qris_static.merchant_name' => 'TOKO CONTOH',
            'payment.qris_static.mode'          => 'dynamic',
            'payment.qris_static.unique_code'   => true,
            'payment.qris_static.expire_hours'  => 24,
        ], $overrides));
    }

    /**
     * Bayar pesanan Kirim lewat jalur sungguhan: pembeli mengunggah bukti, admin menyetujui
     * (QrisPayment::approve -> Order::markPaid). Mengembalikan pesanan yang sudah dibayar.
     */
    protected function payOrder(Order $order): Order
    {
        Storage::fake((string) config('payment.qris_static.proof_disk'));

        $qris = $order->fresh()->qrisPayment;
        $this->assertNotNull($qris, 'Pesanan belum punya tagihan QRIS.');
        $this->assertTrue($qris->submitProof(UploadedFile::fake()->image('bukti.jpg')), 'Bukti bayar gagal disimpan.');

        $admin = User::where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
        $this->assertSame('paid', $qris->approve($admin));

        return $order->fresh();
    }
}
