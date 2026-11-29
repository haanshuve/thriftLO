<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Cek kesiapan pembayaran (simulation/Midtrans) tanpa memanggil API Midtrans dan tanpa mencetak kunci.
 * Exit code 1 kalau ada peringatan, supaya bisa dipakai di skrip deploy.
 */
class PaymentCheck extends Command
{
    protected $signature = 'thriftlo:payment-check';

    protected $description = 'Tampilkan driver pembayaran aktif, status kunci Midtrans (disamarkan), mode, dan URL webhook';

    // Kunci berawalan "SB-" pasti kunci sandbox (SB-Mid-server-...). Kunci sandbox akun yang lebih baru
    // bisa tanpa awalan ini, jadi ketiadaannya tidak dianggap bukti kunci production.
    private const SANDBOX_PREFIX = 'SB-';

    public function handle(): int
    {
        $driver = (string) config('payment.driver');
        $serverKey = (string) config('midtrans.server_key');
        $clientKey = (string) config('midtrans.client_key');
        $signatureKey = (string) config('midtrans.signature_key');
        $isProduction = (bool) config('midtrans.is_production');
        $appEnv = (string) config('app.env');
        // Dari APP_URL (bukan request saat ini) supaya sama dengan yang dipakai di server produksi
        $webhookUrl = rtrim((string) config('app.url'), '/') . route('payments.midtrans.notification', [], false);

        $this->info('Pemeriksaan pembayaran thriftLO');
        $this->table(['Pengaturan', 'Nilai'], [
            ['PAYMENT_DRIVER', $driver !== '' ? $driver : '(kosong)'],
            ['APP_ENV', $appEnv],
            ['MIDTRANS_SERVER_KEY', self::mask($serverKey)],
            ['MIDTRANS_SIGNATURE_KEY', self::maskWithLength($signatureKey) . ($signatureKey === '' ? ' (webhook memakai server key)' : ' (verifikasi webhook)')],
            ['MIDTRANS_CLIENT_KEY', self::mask($clientKey) . ' (opsional, tidak dipakai QRIS Core API)'],
            ['Mode Midtrans', $isProduction ? 'production (MIDTRANS_IS_PRODUCTION=true)' : 'sandbox (MIDTRANS_IS_PRODUCTION=false)'],
            ['URL webhook (Notification URL)', $webhookUrl],
            ['Langganan penjual', config('thriftlo.subscription.simulate_payment') ? 'simulasi (SUBSCRIPTION_SIMULATION=true)' : 'pembayaran online belum tersedia'],
        ]);

        $warnings = $this->warnings($driver, $serverKey, $signatureKey, $isProduction, $appEnv, $webhookUrl);

        if ($warnings === []) {
            $this->info($driver === 'midtrans'
                ? 'Siap: biaya booking COD dibayar lewat Midtrans.'
                : 'Mode simulasi: tidak ada uang sungguhan. Lihat docs/MIDTRANS.md untuk mengaktifkan Midtrans.');

            return self::SUCCESS;
        }

        foreach ($warnings as $warning) {
            $this->warn('PERINGATAN: ' . $warning);
        }

        return self::FAILURE;
    }

    /** @return list<string> */
    private function warnings(string $driver, string $serverKey, string $signatureKey, bool $isProduction, string $appEnv, string $webhookUrl): array
    {
        $warnings = [];
        $sandboxKey = str_starts_with($serverKey, self::SANDBOX_PREFIX);

        if (!in_array($driver, ['simulation', 'midtrans'], true)) {
            $warnings[] = "PAYMENT_DRIVER \"{$driver}\" tidak dikenal; aplikasi memakai simulation. Isi simulation atau midtrans.";
        }

        if ($driver === 'midtrans' && $serverKey === '') {
            $warnings[] = 'PAYMENT_DRIVER=midtrans tapi MIDTRANS_SERVER_KEY kosong: QRIS tidak bisa dibuat dan semua webhook ditolak.';
        }

        // Midtrans menandatangani notifikasi dengan Signature Secret Key, terpisah dari Server Key.
        // Kalau kosong kita jatuh ke server key: hanya benar selama keduanya belum pernah diganti.
        if ($driver === 'midtrans' && $signatureKey === '') {
            $warnings[] = 'MIDTRANS_SIGNATURE_KEY kosong: webhook diverifikasi dengan server key. Isi dengan Signature Secret Key dari Settings > Access Keys, kalau tidak notifikasi ditolak begitu kuncinya berbeda.';
        } elseif ($driver === 'midtrans' && $serverKey !== '' && hash_equals($serverKey, $signatureKey)) {
            $warnings[] = 'MIDTRANS_SIGNATURE_KEY sama dengan MIDTRANS_SERVER_KEY. Pastikan yang diisi adalah Signature Secret Key (Settings > Access Keys), bukan Server Key.';
        }

        if ($serverKey !== '' && $isProduction && $sandboxKey) {
            $warnings[] = 'MIDTRANS_IS_PRODUCTION=true tapi server key berawalan SB- (kunci sandbox).';
        }

        // Kunci tanpa awalan SB- tidak otomatis berarti production: akun Midtrans yang lebih baru juga
        // mendapat kunci sandbox tanpa awalan. Mode yang berlaku ditentukan MIDTRANS_IS_PRODUCTION.

        if ($appEnv === 'production' && $driver === 'midtrans' && (!$isProduction || $sandboxKey)) {
            $warnings[] = 'APP_ENV=production masih memakai kunci/mode sandbox Midtrans: pembayaran bukan uang sungguhan.';
        }

        if ($driver === 'midtrans' && !str_starts_with($webhookUrl, 'https://')) {
            $warnings[] = 'URL webhook bukan https. Periksa APP_URL; Midtrans butuh URL publik https.';
        }

        return $warnings;
    }

    // Awalan 4 karakter + panjang, cukup untuk mencocokkan dengan dashboard tanpa membuka kuncinya
    private static function maskWithLength(string $value): string
    {
        return $value === '' ? '(kosong)' : self::mask($value) . ' (' . mb_strlen($value) . ' karakter)';
    }

    // Hanya 4 karakter awal yang ditampilkan, sisanya disamarkan
    private static function mask(string $value): string
    {
        return $value === '' ? '(kosong)' : 'terisi: ' . mb_substr($value, 0, 4) . '…';
    }
}
