{{--
    Bayar biaya booking COD lewat QRIS statis merchant (PAYMENT_DRIVER=qris_static).
    Isi panel (QR, total, hitung mundur, unggah bukti, status) ada di <x-qris-pay-panel>, yang juga
    dipakai halaman bayar langganan penjual. Tanpa reload: panel menampilkan "Pembayaran berhasil" lalu pindah halaman begitu admin menyetujui, atau
    pembayaran kedaluwarsa.
--}}
<x-market-layout title="Bayar Biaya Booking">
    <main class="max-w-md mx-auto px-4 sm:px-6 py-6 space-y-4">
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ session('error') }}</div>
        @endif

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6 shadow-sm space-y-4 text-center">
            <div>
                <h1 class="text-base font-bold text-slate-900 dark:text-slate-100">Bayar biaya booking</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">{{ $booking->product->title }}</p>
            </div>

            <x-qris-pay-panel :payment="$payment" :upload-action="route('booking.qrisProof', $booking)" />

            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-xs text-amber-900 dark:text-amber-200 text-left" role="note">
                Biaya booking tidak dapat dikembalikan dan menjadi milik platform. Barang tetap ditahan untukmu selama pembayaran berjalan. Token QR COD muncul di Tiket Saya setelah admin menyetujui pembayaran.
            </div>

            <a href="{{ route('bookings.index') }}" class="block w-full h-10 leading-10 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 text-sm font-semibold">Ke Tiket Saya</a>
        </div>
    </main>
</x-market-layout>
