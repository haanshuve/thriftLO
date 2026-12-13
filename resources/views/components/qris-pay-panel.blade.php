{{--
    Panel bayar QRIS statis (PAYMENT_DRIVER=qris_static), dipakai halaman bayar biaya booking,
    langganan penjual, dan pesanan Kirim: QR (dinamis dirender di server, atau gambar QR statis asli), total tebal,
    hitung mundur, unggah bukti, dan status. Alpine qrisPayPanel (resources/js/qris-pay-panel.js) mem-poll
    GET /pembayaran-qris/{id}/status tiap 3 dtk tanpa reload: lunas -> overlay "Pembayaran berhasil" lalu
    pindah ke halaman yang tepat; ditolak -> alasan + "Bayar ulang"; kedaluwarsa -> "Buat tagihan baru".
--}}
@props(['payment', 'uploadAction'])

@php
    $rupiah = fn (int $n) => 'Rp' . number_format($n, 0, ',', '.');
    $total = $rupiah($payment->total_amount);
    $merchant = config('payment.qris_static.merchant_name');
    $isDynamic = $payment->mode === \App\Models\QrisPayment::MODE_DYNAMIC;
    $qrSvg = null;
    if ($isDynamic) {
        try {
            $qrSvg = \App\Support\QrCode::svg($payment->qrPayload(), 240);
        } catch (\App\Services\Qris\InvalidQrisPayload) {
            $qrSvg = null;
        }
    }
    $initialStatus = $payment->pollStatus();
    $submitted = $initialStatus === 'menunggu_verifikasi';
    // QR + form unggah hanya dirender untuk tagihan yang masih bisa dibayar
    $payable = $payment->canUploadProof();
    $maxMb = intdiv((int) config('payment.qris_static.proof_max_kb'), 1024);
    $baseLabel = $payment->baseLabel();
@endphp

<div class="space-y-4" x-data="qrisPayPanel(@js([
    'statusUrl'   => route('qris.status', $payment),
    'status'      => $initialStatus,
    'reason'      => $payment->reject_reason,
    'redirectUrl' => $initialStatus === 'paid' ? $payment->successUrl() : null,
    'retryUrl'    => in_array($initialStatus, ['rejected', 'expired'], true) ? $payment->retryUrl() : null,
    'hasPayForm'  => $payable,
    'expiresAt'   => $payment->expires_at->toIso8601String(),
]))">

    {{-- Menunggu verifikasi admin --}}
    <div x-show="status === 'menunggu_verifikasi'" @unless($submitted) style="display: none" @endunless
         class="rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 px-3 py-3 text-sm text-sky-900 dark:text-sky-200" role="status">
        <p class="font-semibold">Bukti terkirim, menunggu admin memeriksa</p>
        <p class="text-xs mt-1">
            Bukti bayar {{ $total }} sudah kami terima{{ $payment->proof_uploaded_at ? ' ' . $payment->proof_uploaded_at->diffForHumans() : '' }}.
            Halaman ini berpindah otomatis begitu admin menyetujui.
        </p>
        @if($payment->proof_path)
            <a href="{{ route('qris.proof', $payment) }}" target="_blank" rel="noopener" class="inline-block mt-2 text-xs font-semibold underline">Lihat bukti yang dikirim</a>
        @endif
    </div>

    {{-- Bukti ditolak: alasan + bayar ulang (tagihan yang sama masih bisa dibayar sampai batas waktu) --}}
    <div x-show="status === 'rejected'" @if($initialStatus !== 'rejected') style="display: none" @endif
         class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-3 py-2.5 text-sm text-rose-800 dark:text-rose-300 text-left" role="alert">
        <p class="font-semibold">Bukti sebelumnya ditolak admin</p>
        <p class="text-xs mt-1">Alasan: <span x-text="reason">{{ $payment->reject_reason }}</span></p>
        <p class="text-xs mt-1" x-show="hasPayForm">Bayar lalu unggah bukti yang benar di bawah sebelum waktunya habis.</p>
        <a x-show="!hasPayForm" @if($payable) style="display: none" @endif :href="retryUrl" href="{{ $payment->payUrl() }}"
           class="mt-2 inline-flex items-center h-9 px-3 rounded-lg bg-rose-700 hover:bg-rose-800 text-white text-sm font-semibold">Bayar ulang</a>
    </div>

    {{-- Kedaluwarsa: tagihan ditutup, buat yang baru --}}
    <div x-show="status === 'expired'" @if($initialStatus !== 'expired') style="display: none" @endif
         class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-3 py-3 text-sm text-amber-900 dark:text-amber-200" role="alert">
        <p class="font-semibold">Batas waktu pembayaran sudah habis</p>
        <p class="text-xs mt-1">Tagihan ini kedaluwarsa dan tidak bisa dibayar lagi. Jangan transfer ke QR ini; buat tagihan baru kalau masih ingin melanjutkan.</p>
        <a :href="retryUrl" href="{{ $payment->retryUrl() }}" class="mt-2 inline-flex items-center h-9 px-3 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold">Buat tagihan baru</a>
    </div>

    @if($payable)
        {{-- QR + unggah bukti: disembunyikan begitu tagihan lunas atau kedaluwarsa --}}
        <div class="space-y-4" x-show="status === 'pending' || status === 'rejected'">
            <p class="text-sm text-slate-600 dark:text-slate-400">
                @if($isDynamic)
                    Pindai QRIS ini dengan e-wallet atau mobile banking. Nominalnya sudah terisi otomatis.
                @else
                    Pindai QRIS ini, lalu <strong>isi nominal tepat {{ $total }}</strong>.
                @endif
            </p>

            <div class="mx-auto w-60 h-60 p-2 bg-white border border-slate-200 dark:border-slate-700 rounded-xl [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="Kode QRIS {{ $merchant }} sebesar {{ $total }}">
                @if($qrSvg)
                    {!! $qrSvg !!}
                @elseif(!$isDynamic)
                    <img src="{{ route('qris.staticImage', $payment) }}" alt="" class="w-full h-full object-contain">
                @else
                    <p class="h-full flex items-center justify-center text-sm text-rose-600">QRIS sedang bermasalah. Hubungi admin thriftLO.</p>
                @endif
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $merchant }}</p>
        </div>
    @endif

    <div>
        <p class="text-xs text-slate-500 dark:text-slate-400">Total bayar</p>
        <p class="text-3xl font-black text-slate-900 dark:text-slate-100 tabular-nums">{{ $total }}</p>
        @if($payment->unique_code > 0)
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $baseLabel }} {{ $rupiah($payment->base_amount) }} + kode unik {{ $rupiah($payment->unique_code) }}</p>
        @endif
    </div>

    @if($payable)
        <div class="space-y-4" x-show="status === 'pending' || status === 'rejected'">
            @unless($isDynamic)
                <p class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-sm text-amber-900 dark:text-amber-200" role="note">
                    Transfer tepat <strong class="tabular-nums">{{ $total }}</strong>, jangan dibulatkan. Nominal ini yang dipakai admin untuk mencocokkan pembayaranmu.
                </p>
            @endunless

            <p class="text-sm text-slate-700 dark:text-slate-300">
                Bayar &amp; unggah bukti dalam <span id="payCountdown" class="font-semibold tabular-nums" x-text="countdown">--:--:--</span>
            </p>

            <form method="POST" action="{{ $uploadAction }}" enctype="multipart/form-data" class="text-left space-y-2 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-3">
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
        </div>
    @endif

    <p id="payStatus" class="text-xs text-slate-500 dark:text-slate-400" role="status" aria-live="polite" x-text="statusLabel()">{{ $payment->statusLabel() }}</p>

    {{-- Lunas: overlay besar, lalu pindah otomatis ke redirect_url setelah 3 detik --}}
    <div x-show="status === 'paid'" style="display: none" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm px-4"
         role="alertdialog" aria-modal="true" aria-labelledby="paySuccessTitle" aria-describedby="paySuccessText">
        <div class="w-full max-w-sm rounded-2xl bg-white dark:bg-slate-900 p-6 text-center shadow-2xl">
            <div class="mx-auto w-20 h-20 rounded-full bg-emerald-100 dark:bg-emerald-900/50 flex items-center justify-center">
                <svg class="w-12 h-12 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 13 4 4L19 7"/></svg>
            </div>
            <h2 id="paySuccessTitle" class="mt-4 text-xl font-black text-slate-900 dark:text-slate-100">Pembayaran berhasil</h2>
            <p id="paySuccessText" class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                Pembayaran {{ $total }} sudah diverifikasi admin. Mengalihkan dalam <span class="font-semibold tabular-nums" x-text="redirectIn"></span> detik…
            </p>
            <a :href="redirectUrl" x-ref="continue" class="mt-5 inline-flex w-full items-center justify-center h-11 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold">Lanjut sekarang</a>
        </div>
    </div>
</div>
