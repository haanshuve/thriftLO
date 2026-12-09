<?php

namespace Tests\Concerns;

use App\Services\Qris\StaticToDynamic;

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
}
