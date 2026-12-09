<?php

namespace Tests\Unit;

use App\Services\Qris\InvalidQrisPayload;
use App\Services\Qris\StaticToDynamic;
use PHPUnit\Framework\TestCase;

/**
 * Konversi QRIS statis -> dinamis. Payload uji sintetis, dirangkai lewat StaticToDynamic::build
 * (panjang dihitung otomatis), bukan QRIS merchant sungguhan.
 */
class StaticToDynamicTest extends TestCase
{
    /** @return list<array{0: string, 1: string}> */
    private static function staticFields(string $initiation = '11', ?string $amount = null): array
    {
        $merchantAccount = StaticToDynamic::build([
            ['00', 'ID.CO.CONTOH.WWW'],
            ['01', '936000000000000001'],
            ['02', 'G000000001'],
            ['03', 'UMI'],
        ]);

        return array_values(array_filter([
            ['00', '01'],
            ['01', $initiation],
            ['26', $merchantAccount],
            ['51', StaticToDynamic::build([['00', 'ID.CO.QRIS.WWW'], ['02', 'ID0000000000001'], ['03', 'UMI']])],
            ['52', '5999'],
            ['53', '360'],
            $amount !== null ? ['54', $amount] : null,
            ['58', 'ID'],
            ['59', 'TOKO CONTOH'],
            ['60', 'BATAM'],
            ['61', '29444'],
            ['62', StaticToDynamic::build([['07', 'A01']])],
        ]));
    }

    private static function staticPayload(string $initiation = '11', ?string $amount = null): string
    {
        return StaticToDynamic::finalize(self::staticFields($initiation, $amount));
    }

    /** @return list<string> */
    private static function tags(string $payload): array
    {
        return array_column(StaticToDynamic::parse($payload), 0);
    }

    private static function value(string $payload, string $tag): ?string
    {
        foreach (StaticToDynamic::parse($payload) as [$t, $v]) {
            if ($t === $tag) {
                return $v;
            }
        }

        return null;
    }

    public function test_crc16_ccitt_false_check_value(): void
    {
        $this->assertSame('29B1', StaticToDynamic::crc16('123456789'));
    }

    public function test_build_computes_lengths(): void
    {
        $this->assertSame('00020101021153033605802ID', StaticToDynamic::build([['00', '01'], ['01', '11'], ['53', '360'], ['58', 'ID']]));
    }

    public function test_converts_static_to_dynamic_with_amount_after_currency(): void
    {
        $dynamic = StaticToDynamic::convert(self::staticPayload(), 2047);

        $this->assertStringStartsWith('000201', $dynamic);
        $this->assertSame('12', self::value($dynamic, '01'));
        $this->assertSame('2047', self::value($dynamic, '54'));

        $tags = self::tags($dynamic);
        $this->assertSame(array_search('53', $tags, true) + 1, array_search('54', $tags, true), 'tag 54 harus tepat setelah tag 53');
        $this->assertSame('63', end($tags), 'tag 63 harus terakhir');
        $this->assertSame(1, array_count_values($tags)['63']);

        // CRC baru valid atas seluruh string sampai "6304"
        $this->assertSame('6304', substr($dynamic, -8, 4));
        $this->assertSame(StaticToDynamic::crc16(substr($dynamic, 0, -4)), substr($dynamic, -4));
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}$/', substr($dynamic, -4));

        // Isi merchant tetap utuh
        $this->assertSame(self::value(self::staticPayload(), '26'), self::value($dynamic, '26'));
        $this->assertSame('TOKO CONTOH', self::value($dynamic, '59'));
    }

    public function test_replaces_existing_amount_tag(): void
    {
        $dynamic = StaticToDynamic::convert(self::staticPayload('11', '5000'), 2001);

        $this->assertSame(1, array_count_values(self::tags($dynamic))['54']);
        $this->assertSame('2001', self::value($dynamic, '54'));
    }

    public function test_accepts_lowercase_crc(): void
    {
        $payload = self::staticPayload();
        $lower = substr($payload, 0, -4) . strtolower(substr($payload, -4));

        $this->assertSame('12', self::value(StaticToDynamic::convert($lower, 2000), '01'));
    }

    public function test_rejects_wrong_crc(): void
    {
        $payload = self::staticPayload();
        $wrong = substr($payload, 0, -4) . (substr($payload, -4) === '0000' ? '0001' : '0000');

        $this->expectException(InvalidQrisPayload::class);
        $this->expectExceptionMessage('CRC');
        StaticToDynamic::convert($wrong, 2000);
    }

    public function test_rejects_tampered_body(): void
    {
        $payload = str_replace('TOKO CONTOH', 'TOKO PALSU!', self::staticPayload());

        $this->expectException(InvalidQrisPayload::class);
        StaticToDynamic::convert($payload, 2000);
    }

    public function test_rejects_dynamic_payload(): void
    {
        $this->expectException(InvalidQrisPayload::class);
        $this->expectExceptionMessage('sudah dinamis');
        StaticToDynamic::convert(self::staticPayload('12', '2000'), 2000);
    }

    public function test_rejects_payload_not_starting_with_000201(): void
    {
        $fields = self::staticFields();
        $fields[0] = ['00', '02'];

        $this->expectException(InvalidQrisPayload::class);
        StaticToDynamic::convert(StaticToDynamic::finalize($fields), 2000);
    }

    public function test_rejects_non_rupiah_currency(): void
    {
        $fields = array_map(fn ($f) => $f[0] === '53' ? ['53', '840'] : $f, self::staticFields());

        $this->expectException(InvalidQrisPayload::class);
        StaticToDynamic::convert(StaticToDynamic::finalize($fields), 2000);
    }

    public function test_rejects_invalid_amount(): void
    {
        $this->expectException(InvalidQrisPayload::class);
        StaticToDynamic::convert(self::staticPayload(), 0);
    }

    public function test_error_messages_never_contain_payload(): void
    {
        $wrong = substr(self::staticPayload(), 0, -4) . '0000';

        try {
            StaticToDynamic::convert($wrong, 2000);
            $this->fail('Payload dengan CRC salah harus ditolak');
        } catch (InvalidQrisPayload $e) {
            $this->assertStringNotContainsString('TOKO CONTOH', $e->getMessage());
            $this->assertStringNotContainsString('000201', $e->getMessage());
        }
    }
}
