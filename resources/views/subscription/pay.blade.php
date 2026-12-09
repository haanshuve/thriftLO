{{--
    Bayar tagihan langganan penjual. QRIS statis: panel yang sama dengan biaya booking
    (<x-qris-pay-panel>: unggah bukti, admin memverifikasi). Midtrans: QR dari qr_string Midtrans,
    lunas lewat webhook. Masa aktif baru bertambah setelah tagihan ini lunas.
--}}
@php
    $total = 'Rp' . number_format($payment->amount, 0, ',', '.');
    $statusUrl = route('subscription.payStatus', $payment);
@endphp

<x-market-layout title="Bayar Langganan">
    <main class="max-w-md mx-auto px-4 sm:px-6 py-6 space-y-4">
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ session('error') }}</div>
        @endif

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6 shadow-sm space-y-4 text-center">
            <div>
                <h1 class="text-base font-bold text-slate-900 dark:text-slate-100">Bayar langganan penjual</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Unlimited {{ $payment->days }} hari · {{ $total }}</p>
            </div>

            @if($qris)
                <x-qris-pay-panel :payment="$qris" :upload-action="route('subscription.qrisProof', $payment)" :status-url="$statusUrl" />
            @else
                <p class="text-sm text-slate-600 dark:text-slate-400">Pindai QRIS ini dengan e-wallet atau mobile banking.</p>
                <div class="mx-auto w-56 h-56 p-2 bg-white border border-slate-200 dark:border-slate-700 rounded-xl [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="Kode QRIS langganan {{ $total }}">
                    @if($payment->payment_qr_string)
                        {!! \App\Support\QrCode::svg($payment->payment_qr_string, 220) !!}
                    @else
                        <p class="h-full flex items-center justify-center text-sm text-slate-500 dark:text-slate-400">Menyiapkan QRIS...</p>
                    @endif
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total bayar</p>
                    <p class="text-3xl font-black text-slate-900 dark:text-slate-100 tabular-nums">{{ $total }}</p>
                </div>
                @if($payment->payment_expires_at)
                    <p class="text-sm text-slate-700 dark:text-slate-300">
                        Selesaikan dalam <span id="subCountdown" class="font-semibold tabular-nums" data-expires="{{ $payment->payment_expires_at->toIso8601String() }}">--:--</span>
                    </p>
                @endif
                <p class="text-xs text-slate-500 dark:text-slate-400" role="status" aria-live="polite">Menunggu pembayaran...</p>

                <script>
                    (function () {
                        const countdown = document.getElementById('subCountdown');
                        if (countdown) {
                            const expires = new Date(countdown.dataset.expires).getTime();
                            const tick = function () {
                                const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
                                countdown.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
                            };
                            tick();
                            setInterval(tick, 1000);
                        }
                        const statusUrl = @json($statusUrl);
                        async function poll() {
                            try {
                                const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                                if ((await res.json()).status !== 'awaiting') {
                                    window.location.reload();
                                    return;
                                }
                            } catch (e) {
                                // coba lagi di putaran berikutnya
                            }
                            setTimeout(poll, 4000);
                        }
                        setTimeout(poll, 4000);
                    })();
                </script>
            @endif

            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-xs text-amber-900 dark:text-amber-200 text-left" role="note">
                Masa aktif langganan bertambah {{ $payment->days }} hari setelah pembayaran ini diterima. Kalau langgananmu masih aktif, tambahan dihitung dari tanggal berakhir saat ini.
            </div>

            <a href="{{ route('subscription.show') }}" class="block w-full h-10 leading-10 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 text-sm font-semibold">Kembali ke halaman langganan</a>
        </div>
    </main>
</x-market-layout>
