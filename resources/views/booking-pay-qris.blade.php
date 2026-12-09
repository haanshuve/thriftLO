{{--
    Bayar biaya booking COD lewat QRIS statis merchant (PAYMENT_DRIVER=qris_static).
    dynamic: QR dinamis dirender di server dari payload statis + nominal (tidak lewat layanan luar).
    static_unique: gambar QR statis asli + instruksi bayar nominal tepat.
    Tidak ada notifikasi otomatis: pembeli mengunggah bukti, admin memverifikasi. Halaman memeriksa
    status berkala dan dimuat ulang begitu admin menyetujui atau pembayaran kedaluwarsa.
--}}
@php
    $rupiah = fn (int $n) => 'Rp' . number_format($n, 0, ',', '.');
    $total = $rupiah($payment->total_amount);
    $merchant = config('payment.qris_static.merchant_name');
    $qrSvg = null;
    if ($payment->mode === \App\Models\QrisPayment::MODE_DYNAMIC) {
        try {
            $qrSvg = \App\Support\QrCode::svg($payment->qrPayload(), 240);
        } catch (\App\Services\Qris\InvalidQrisPayload) {
            $qrSvg = null;
        }
    }
    $submitted = $payment->status === \App\Models\QrisPayment::SUBMITTED;
    $rejected = $payment->status === \App\Models\QrisPayment::REJECTED;
    $maxMb = intdiv((int) config('payment.qris_static.proof_max_kb'), 1024);
@endphp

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

            @if($submitted)
                <div class="rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 px-3 py-3 text-sm text-sky-900 dark:text-sky-200" role="status">
                    <p class="font-semibold">Menunggu verifikasi admin</p>
                    <p class="text-xs mt-1">Bukti bayar {{ $total }} sudah kami terima {{ $payment->proof_uploaded_at?->diffForHumans() }}. Barang tetap ditahan untukmu sampai admin memutuskan.</p>
                    <a href="{{ route('qris.proof', $payment) }}" target="_blank" rel="noopener" class="inline-block mt-2 text-xs font-semibold underline">Lihat bukti yang dikirim</a>
                </div>
            @else
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    @if($payment->mode === \App\Models\QrisPayment::MODE_DYNAMIC)
                        Pindai QRIS ini dengan e-wallet atau mobile banking. Nominalnya sudah terisi otomatis.
                    @else
                        Pindai QRIS ini, lalu <strong>isi nominal tepat {{ $total }}</strong>.
                    @endif
                </p>

                <div class="mx-auto w-60 h-60 p-2 bg-white border border-slate-200 dark:border-slate-700 rounded-xl [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="Kode QRIS {{ $merchant }} sebesar {{ $total }}">
                    @if($qrSvg)
                        {!! $qrSvg !!}
                    @elseif($payment->mode === \App\Models\QrisPayment::MODE_STATIC_UNIQUE)
                        <img src="{{ route('qris.staticImage', $payment) }}" alt="" class="w-full h-full object-contain">
                    @else
                        <p class="h-full flex items-center justify-center text-sm text-rose-600">QRIS sedang bermasalah. Hubungi admin thriftLO.</p>
                    @endif
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $merchant }}</p>
            @endif

            <div>
                <p class="text-xs text-slate-500 dark:text-slate-400">Total bayar</p>
                <p class="text-3xl font-black text-slate-900 dark:text-slate-100 tabular-nums">{{ $total }}</p>
                @if($payment->unique_code > 0)
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Biaya booking {{ $rupiah($payment->base_amount) }} + kode unik {{ $rupiah($payment->unique_code) }}</p>
                @endif
            </div>

            @if($payment->mode === \App\Models\QrisPayment::MODE_STATIC_UNIQUE && !$submitted)
                <p class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-sm text-amber-900 dark:text-amber-200" role="note">
                    Transfer tepat <strong class="tabular-nums">{{ $total }}</strong>, jangan dibulatkan. Nominal ini yang dipakai admin untuk mencocokkan pembayaranmu.
                </p>
            @endif

            @unless($submitted)
                <p class="text-sm text-slate-700 dark:text-slate-300">
                    Bayar &amp; unggah bukti dalam <span id="payCountdown" class="font-semibold tabular-nums" data-expires="{{ $payment->expires_at->toIso8601String() }}">--:--:--</span>
                </p>
            @endunless

            @if($rejected)
                <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-3 py-2.5 text-sm text-rose-800 dark:text-rose-300 text-left" role="alert">
                    <p class="font-semibold">Bukti sebelumnya ditolak admin</p>
                    <p class="text-xs mt-1">Alasan: {{ $payment->reject_reason }}</p>
                    <p class="text-xs mt-1">Unggah bukti yang benar sebelum waktunya habis.</p>
                </div>
            @endif

            @if($payment->canUploadProof())
                <form method="POST" action="{{ route('booking.qrisProof', $booking) }}" enctype="multipart/form-data" class="text-left space-y-2 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-3">
                    @csrf
                    <label for="bukti" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">Sudah bayar? Unggah bukti bayar</label>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Tangkapan layar transaksi berhasil, JPG atau PNG, maksimal {{ $maxMb }} MB.</p>
                    <input id="bukti" name="bukti" type="file" accept="image/jpeg,image/png" required
                           class="block w-full text-sm text-slate-700 dark:text-slate-300 file:mr-3 file:rounded-md file:border-0 file:bg-emerald-700 file:px-3 file:py-1.5 file:text-white file:font-semibold">
                    @error('bukti')
                        <p class="text-xs text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="w-full h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Kirim bukti bayar</button>
                </form>
            @endif

            <p id="payStatus" class="text-xs text-slate-500 dark:text-slate-400" role="status" aria-live="polite">{{ $payment->statusLabel() }}</p>

            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-xs text-amber-900 dark:text-amber-200 text-left" role="note">
                Biaya booking tidak dapat dikembalikan dan menjadi milik platform. Token QR COD muncul di Tiket Saya setelah admin menyetujui pembayaran.
            </div>

            <a href="{{ route('bookings.index') }}" class="block w-full h-10 leading-10 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/50 text-sm font-semibold">Ke Tiket Saya</a>
        </div>
    </main>

    <script>
        (function () {
            const countdown = document.getElementById('payCountdown');
            if (countdown) {
                const expires = new Date(countdown.dataset.expires).getTime();
                const pad = (n) => String(n).padStart(2, '0');
                const tick = function () {
                    const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
                    countdown.textContent = pad(Math.floor(left / 3600)) + ':' + pad(Math.floor(left % 3600 / 60)) + ':' + pad(left % 60);
                };
                tick();
                setInterval(tick, 1000);
            }

            // Persetujuan admin atau kedaluwarsa mengubah status booking; muat ulang supaya diarahkan
            const statusUrl = @json(route('booking.payStatus', $booking));
            async function poll() {
                try {
                    const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                    const data = await res.json();
                    if (data.status !== 'awaiting') {
                        window.location.reload();
                        return;
                    }
                } catch (e) {
                    // Jaringan putus sebentar: coba lagi di putaran berikutnya
                }
                setTimeout(poll, 15000);
            }
            setTimeout(poll, 15000);
        })();
    </script>
</x-market-layout>
