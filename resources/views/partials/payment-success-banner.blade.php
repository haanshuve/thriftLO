{{-- Banner "Pembayaran berhasil" (App\Support\PaymentSuccess): setelah pindah dari halaman bayar QRIS,
     atau sekali di halaman berikutnya kalau admin menyetujui saat pemiliknya sudah pergi. --}}
@if(!empty($banners))
    <div class="shrink-0 max-w-5xl w-full mx-auto px-4 sm:px-6 pt-4 space-y-2" data-payment-success>
        @foreach($banners as $banner)
            <div class="animate-fade-up flex items-start gap-3 rounded-xl border border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-950/50 px-4 py-3 text-emerald-900 dark:text-emerald-200 shadow-sm" role="status">
                <span class="shrink-0 w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center" aria-hidden="true">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path d="m5 13 4 4L19 7"/></svg>
                </span>
                <div class="flex-1 min-w-0">
                    <p class="font-bold">{{ $banner['title'] }}</p>
                    <p class="text-sm mt-0.5">{{ $banner['message'] }}</p>
                </div>
                <a href="{{ $banner['action_url'] }}" class="shrink-0 self-center inline-flex items-center h-9 px-3 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">{{ $banner['action_label'] }}</a>
            </div>
        @endforeach
    </div>
@endif
