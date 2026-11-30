<?php

namespace App\Payments;

// signature_key notifikasi Midtrans = SHA512(order_id + status_code + gross_amount + Signature Secret Key)
final class MidtransSignature
{
    /**
     * Kunci untuk memverifikasi notifikasi: MIDTRANS_SIGNATURE_KEY, atau MIDTRANS_SERVER_KEY kalau kosong
     * (dulu Midtrans menandatangani dengan Server Key, dan keduanya sama sampai salah satunya diganti).
     */
    public static function secret(): ?string
    {
        $signatureKey = (string) config('midtrans.signature_key');

        return $signatureKey !== '' ? $signatureKey : config('midtrans.server_key');
    }

    /**
     * Field bertanda tangan sebagai teks persis seperti yang dikirim Midtrans. Midtrans mengirim
     * gross_amount sebagai string ("2000.00"), tapi kalau suatu saat dikirim sebagai angka JSON
     * (2000.00), json_decode menjadikannya float 2000.0 dan ".00" hilang, sehingga hash tidak cocok.
     * Untuk nilai angka, teks literalnya diambil dari body mentah.
     */
    public static function normalize(array $payload, string $rawBody): array
    {
        foreach (['order_id', 'status_code', 'gross_amount'] as $field) {
            $value = $payload[$field] ?? null;
            if (!is_int($value) && !is_float($value)) {
                continue;
            }
            $pattern = '/"' . $field . '"\s*:\s*(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)\s*[,}]/';
            $payload[$field] = preg_match($pattern, $rawBody, $m) ? $m[1] : (string) $value;
        }

        return $payload;
    }

    public static function make(string $orderId, string $statusCode, string $grossAmount, string $secret): string
    {
        return hash('sha512', $orderId . $statusCode . $grossAmount . $secret);
    }

    public static function isValid(array $payload, ?string $secret): bool
    {
        if ($secret === null || $secret === '') {
            return false;
        }

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (!isset($payload[$field]) || !is_string($payload[$field]) || $payload[$field] === '') {
                return false;
            }
        }

        $expected = self::make($payload['order_id'], $payload['status_code'], $payload['gross_amount'], $secret);

        return hash_equals($expected, $payload['signature_key']);
    }
}
