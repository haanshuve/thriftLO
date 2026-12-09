{{--
    Bayar pesanan Kirim (PAYMENT_DRIVER=qris_static): panel yang sama dengan biaya booking dan langganan
    (<x-qris-pay-panel>: QR, total + kode unik, hitung mundur, unggah bukti, status verifikasi).
    Barang ditahan selama tagihan ini berjalan; penjual baru boleh mengirim setelah admin menyetujui.
--}}
@php
    $rupiah = fn ($n) => 'Rp' . number_format((int) $n, 0, ',', '.');
    $product = $order->product;
@endphp

<x-market-layout title="Bayar Pesanan">
    <main class="max-w-md mx-auto px-4 sm:px-6 py-6 space-y-4">
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ session('error') }}</div>
        @endif

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6 shadow-sm space-y-4 text-center">
            <div>
                <h1 class="text-base font-bold text-slate-900 dark:text-slate-100">Bayar pesanan Kirim</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5 break-words">{{ $product->title }}</p>
            </div>

            <dl class="text-xs text-left rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 space-y-0.5 text-slate-600 dark:text-slate-400">
                <div class="flex justify-between gap-3"><dt>Harga barang</dt><dd class="tabular-nums">{{ $rupiah($order->item_price) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Ongkir ({{ $order->courier }})</dt><dd class="tabular-nums">{{ $rupiah($order->shipping_cost) }}</dd></div>
                @if($qris->unique_code > 0)
                    <div class="flex justify-between gap-3"><dt>Kode unik</dt><dd class="tabular-nums">{{ $rupiah($qris->unique_code) }}</dd></div>
                @endif
            </dl>

            <x-qris-pay-panel :payment="$qris" :upload-action="route('order.qrisProof', $order)" :status-url="route('order.payStatus', $order)" />

            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-xs text-amber-900 dark:text-amber-200 text-left" role="note">
                Barang ditahan untukmu sampai batas bayar. Setelah admin memverifikasi pembayaran, dana ditahan thriftLO (escrow)
                dan baru diteruskan ke penjual setelah kamu konfirmasi barang diterima. Kalau tidak dibayar sampai batas waktu,
                pesanan dibatalkan otomatis.
            </div>

            <a href="{{ route('bookings.index') }}" class="block w-full h-10 leading-10 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 text-sm font-semibold">Kembali ke Tiket Saya</a>
        </div>
    </main>
</x-market-layout>
