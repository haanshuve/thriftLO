<?php

use App\Models\Booking;
use App\Models\Order;
use App\Models\Product;
use App\Models\QrisPayment;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Database\Seeders\DemoProductSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Akun admin tidak bisa dibuat lewat halaman daftar: daftarkan akun biasa dulu, lalu jadikan admin
Artisan::command('thriftlo:make-admin {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (!$user) {
        $this->error("Akun dengan email {$email} tidak ditemukan. Daftarkan akunnya dulu lewat halaman Daftar.");

        return 1;
    }

    $user->forceFill(['role' => 'admin'])->save();
    $this->info("{$user->name} ({$email}) sekarang admin. Panel admin: " . route('admin.dashboard'));

    return 0;
})->purpose('Jadikan akun yang sudah terdaftar sebagai admin thriftLO');

// Hapus produk CONTOH dari DemoProductSeeder (judul "[Contoh] ..." + deskripsi "[DATA CONTOH]") beserta
// foto placeholder-nya. Booking/pesanan pada produk contoh ikut terhapus (foreign key cascade).
Artisan::command('demo:clear {--force : Hapus tanpa konfirmasi}', function () {
    $demo = Product::where('title', 'like', DemoProductSeeder::TITLE_PREFIX . '%')
        ->where('description', 'like', '%' . DemoProductSeeder::MARKER . '%');

    $count = (clone $demo)->count();
    if ($count === 0) {
        $this->info('Tidak ada produk contoh.');

        return 0;
    }

    if (!$this->option('force') && !$this->confirm("Hapus {$count} produk contoh?", true)) {
        $this->line('Dibatalkan.');

        return 1;
    }

    $demo->delete();
    Storage::disk('public')->deleteDirectory(DemoProductSeeder::IMAGE_DIR);
    $this->info("{$count} produk contoh dihapus.");

    return 0;
})->purpose('Hapus produk contoh hasil DemoProductSeeder');

// Escrow pesanan Kirim: cairkan dana ke penjual (dipotong komisi) kalau pembeli tidak
// konfirmasi dalam batas waktu. Halaman pesanan juga memanggil ini sebagai cadangan.
Artisan::command('thriftlo:release-escrow', function () {
    $released = Order::releaseOverdue();
    $this->info("{$released} pesanan dicairkan otomatis ke penjual.");

    return 0;
})->purpose('Cairkan dana escrow pesanan Kirim yang melewati batas konfirmasi pembeli');

// Tiap pesanan tetap dicairkan sekali (Order::release mengunci baris); withoutOverlapping hanya
// mencegah dua run scheduler menumpuk kalau run sebelumnya belum selesai.
Schedule::command('thriftlo:release-escrow')->hourly()->withoutOverlapping();

// Booking COD yang tagihan QRIS-nya lewat batas bayar (webhook expire tidak sampai): lepas barangnya.
// Halaman barang, Tiket Saya, dan halaman bayar juga memanggil ini sebagai cadangan.
Artisan::command('thriftlo:release-expired-payments', function () {
    $released = Booking::releaseExpiredPayments();
    $this->info("{$released} booking yang tagihan QRIS-nya kedaluwarsa dilepas.");

    // Tagihan langganan penjual yang lewat batas: masa aktif tidak berubah
    $expired = SubscriptionPayment::expireOverdue();
    $this->info("{$expired} tagihan langganan kedaluwarsa.");

    return 0;
})->purpose('Lepas booking COD yang tagihan QRIS biaya bookingnya sudah kedaluwarsa');

Schedule::command('thriftlo:release-expired-payments')->everyMinute()->withoutOverlapping();

// QRIS statis (PAYMENT_DRIVER=qris_static): pembayaran pending/ditolak yang lewat expires_at -> expired.
// Booking COD dilepas, tagihan langganan kedaluwarsa, pesanan Kirim dibatalkan dan barangnya tayang lagi.
// Yang sudah paid atau buktinya menunggu verifikasi admin tidak disentuh.
Artisan::command('thriftlo:qris-expire', function () {
    $expired = QrisPayment::expireOverdue();
    $this->info("{$expired} pembayaran QRIS statis kedaluwarsa.");

    return 0;
})->purpose('Tandai kedaluwarsa pembayaran QRIS statis yang lewat batas bayar; lepas booking/pesanan Kirim-nya');

Schedule::command('thriftlo:qris-expire')->everyTenMinutes()->withoutOverlapping();
