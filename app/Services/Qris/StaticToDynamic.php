<?php

namespace App\Services\Qris;

/*
 * Mengubah QRIS statis (tag 01 = "11", nominal diisi pembayar) menjadi QRIS dinamis (tag 01 = "12")
 * dengan nominal terkunci di tag 54. Format EMV MPM: rangkaian TLV dengan tag 2 digit dan panjang
 * 2 digit, diakhiri tag 63 berisi CRC16-CCITT-FALSE atas seluruh string sampai dan termasuk "6304".
 *
 * Pesan exception sengaja tidak pernah memuat isi payload (milik merchant, jangan sampai ke log).
 */
final class StaticToDynamic
{
    private const TAG_INITIATION = '01';
    private const TAG_CURRENCY = '53';
    private const TAG_AMOUNT = '54';
    private const TAG_CRC = '63';
    private const STATIC_QR = '11';
    private const DYNAMIC_QR = '12';
    private const RUPIAH = '360';

    /**
     * QRIS dinamis dengan nominal $amount rupiah.
     *
     * @throws InvalidQrisPayload
     */
    public static function convert(string $staticPayload, int $amount): string
    {
        if ($amount <= 0 || strlen((string) $amount) > 13) {
            throw new InvalidQrisPayload('Nominal QRIS harus bilangan bulat rupiah positif (maks 13 digit).');
        }

        $fields = self::validate($staticPayload);
        $result = [];

        foreach ($fields as [$tag, $value]) {
            if ($tag === self::TAG_AMOUNT || $tag === self::TAG_CRC) {
                continue;
            }

            $result[] = [$tag, $tag === self::TAG_INITIATION ? self::DYNAMIC_QR : $value];

            if ($tag === self::TAG_CURRENCY) {
                $result[] = [self::TAG_AMOUNT, (string) $amount];
            }
        }

        return self::finalize($result);
    }

    /**
     * Pastikan payload QRIS statis yang sah, lalu kembalikan TLV-nya.
     *
     * @return list<array{0: string, 1: string}>
     *
     * @throws InvalidQrisPayload
     */
    public static function validate(string $payload): array
    {
        if (!str_starts_with($payload, '000201')) {
            throw new InvalidQrisPayload('Payload QRIS harus diawali 000201.');
        }

        // Ujung payload: "6304" + 4 karakter hex CRC
        if (strlen($payload) < 12 || substr($payload, -8, 4) !== self::TAG_CRC . '04') {
            throw new InvalidQrisPayload('Payload QRIS tidak diakhiri tag CRC (6304).');
        }

        if (!hash_equals(self::crc16(substr($payload, 0, -4)), strtoupper(substr($payload, -4)))) {
            throw new InvalidQrisPayload('CRC payload QRIS tidak valid.');
        }

        $fields = self::parse($payload);
        $values = [];
        foreach ($fields as [$tag, $value]) {
            $values[$tag] ??= $value;
        }

        $initiation = $values[self::TAG_INITIATION] ?? null;
        if ($initiation === self::DYNAMIC_QR) {
            throw new InvalidQrisPayload('Payload QRIS sudah dinamis (tag 01 = 12); pakai QRIS statis.');
        }
        if ($initiation !== self::STATIC_QR) {
            throw new InvalidQrisPayload('Payload QRIS tidak punya tag 01 = 11 (QRIS statis).');
        }

        if (($values[self::TAG_CURRENCY] ?? null) !== self::RUPIAH) {
            throw new InvalidQrisPayload('Payload QRIS harus bermata uang rupiah (tag 53 = 360).');
        }

        return $fields;
    }

    /**
     * Pecah TLV tingkat atas. Data harus habis terbaca tepat di akhir string.
     *
     * @return list<array{0: string, 1: string}>
     *
     * @throws InvalidQrisPayload
     */
    public static function parse(string $payload): array
    {
        $fields = [];
        $offset = 0;
        $length = strlen($payload);

        while ($offset < $length) {
            $header = substr($payload, $offset, 4);
            if (strlen($header) < 4 || !ctype_digit($header)) {
                throw new InvalidQrisPayload('Struktur TLV payload QRIS rusak.');
            }

            $valueLength = (int) substr($header, 2, 2);
            $value = substr($payload, $offset + 4, $valueLength);
            if (strlen($value) !== $valueLength) {
                throw new InvalidQrisPayload('Struktur TLV payload QRIS rusak.');
            }

            $fields[] = [substr($header, 0, 2), $value];
            $offset += 4 + $valueLength;
        }

        return $fields;
    }

    /**
     * Rangkai TLV; panjang tiap nilai dihitung otomatis.
     *
     * @param list<array{0: string, 1: string}> $fields
     *
     * @throws InvalidQrisPayload
     */
    public static function build(array $fields): string
    {
        $out = '';
        foreach ($fields as [$tag, $value]) {
            if (!preg_match('/^\d{2}$/', $tag) || strlen($value) > 99) {
                throw new InvalidQrisPayload('Tag atau panjang nilai QRIS tidak valid.');
            }
            $out .= $tag . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
        }

        return $out;
    }

    /**
     * Rangkai TLV (tanpa tag 63) lalu tambahkan "6304" + CRC.
     *
     * @param list<array{0: string, 1: string}> $fields
     */
    public static function finalize(array $fields): string
    {
        $body = self::build($fields) . self::TAG_CRC . '04';

        return $body . self::crc16($body);
    }

    // CRC16-CCITT-FALSE: poly 0x1021, init 0xFFFF, tanpa refleksi, tanpa XOR akhir. 4 hex uppercase.
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);

        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
