<?php

namespace App\View\Components;

use App\Models\Category;
use App\Models\Message;
use App\Support\PaymentSuccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

// Layout bergaya marketplace: header + search, chip kategori (opsional), bottom nav mobile
class MarketLayout extends Component
{
    public function __construct(
        public ?string $title = null,
        public bool $showCategories = false,
        // Halaman setinggi layar dengan scroll di dalam konten (mis. ruang chat)
        public bool $fullHeight = false,
        // Sembunyikan bottom nav di mobile (mis. saat berada di dalam satu percakapan)
        public bool $mobileBottomNav = true,
        public bool $floatingChat = true,
    ) {
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('layouts.market', [
            'categories'     => Category::options(),
            // Mega menu kategori (tidak dipakai di halaman setinggi layar seperti ruang chat)
            'categoryMenu'   => $this->fullHeight ? [] : \App\Support\CategoryMenu::groups(),
            'activeKategori' => request('kategori', 'all'),
            'unreadCount'    => $user ? Message::where('receiver_id', $user->id)->where('is_read', false)->count() : 0,
            // "Pembayaran berhasil": flash setelah pindah dari halaman bayar, ditambah pembayaran yang
            // disetujui admin saat pemiliknya sudah pergi (tampil sekali, lalu notified_at diisi)
            'paymentBanners' => [
                ...(array) session(PaymentSuccess::FLASH_KEY, []),
                ...($user ? PaymentSuccess::pullFor($user) : []),
            ],
            // Menu utama per peran: penjual -> Toko Saya, admin -> Panel Admin, pembeli -> Tiket Saya
            'transaksiUrl'   => match ($user?->role) {
                null      => route('login'),
                'penjual' => route('dashboard'),
                'admin'   => route('admin.dashboard'),
                default   => route('bookings.index'),
            },
        ]);
    }
}
