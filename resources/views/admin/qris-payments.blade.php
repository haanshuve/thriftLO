<x-admin-layout title="Verifikasi QRIS">

    @php
        $rupiah = fn ($n) => 'Rp' . number_format((int) $n, 0, ',', '.');
    @endphp

    <div class="space-y-5">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100">Verifikasi pembayaran QRIS</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                Cocokkan <strong>nominal tepat</strong> dan waktu di bukti dengan mutasi GoPay Merchant sebelum menyetujui.
                Setujui = biaya booking lunas dan booking pembeli aktif.
            </p>
        </div>

        <section aria-labelledby="judulMenunggu" class="rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
            <h2 id="judulMenunggu" class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 text-sm font-semibold text-slate-700 dark:text-slate-300">
                Menunggu verifikasi ({{ $waiting->count() }})
            </h2>

            @if($waiting->isEmpty())
                <p class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Tidak ada bukti bayar yang menunggu verifikasi.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($waiting as $payment)
                        <li class="p-4 grid gap-3 sm:grid-cols-[1fr_auto] items-start">
                            <div class="space-y-1 text-sm">
                                <p class="text-2xl font-black tabular-nums text-slate-900 dark:text-slate-100">{{ $rupiah($payment->total_amount) }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    Biaya booking {{ $rupiah($payment->base_amount) }}@if($payment->unique_code) + kode unik {{ $payment->unique_code }}@endif
                                    · mode {{ $payment->mode }}
                                </p>
                                <p class="text-slate-700 dark:text-slate-300">{{ $payment->booking?->product?->title ?? '-' }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    Pembeli: {{ $payment->user?->name }} ({{ $payment->user?->email }})
                                    · Token {{ $payment->booking?->qr_token }}
                                </p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    Bukti diunggah {{ $payment->proof_uploaded_at?->format('d/m/Y H:i') }}
                                    · batas bayar {{ $payment->expires_at->format('d/m/Y H:i') }}
                                </p>
                                <a href="{{ route('qris.proof', $payment) }}" target="_blank" rel="noopener" class="inline-block text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">Lihat bukti bayar ↗</a>
                            </div>

                            <div class="flex flex-col gap-2 sm:w-64">
                                <form method="POST" action="{{ route('admin.qris.approve', $payment) }}">
                                    @csrf
                                    <button type="submit" class="w-full h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold"
                                            onclick="return confirm('Setujui pembayaran {{ $rupiah($payment->total_amount) }}? Pastikan dana sudah masuk di GoPay Merchant.')">Setujui</button>
                                </form>
                                <form method="POST" action="{{ route('admin.qris.reject', $payment) }}" class="space-y-1.5">
                                    @csrf
                                    <label for="alasan-{{ $payment->id }}" class="sr-only">Alasan penolakan</label>
                                    <input id="alasan-{{ $payment->id }}" name="alasan" type="text" maxlength="255" required placeholder="Alasan penolakan"
                                           class="w-full rounded-lg border-slate-300 dark:border-slate-600 text-sm focus:border-rose-500 focus:ring-rose-500">
                                    <button type="submit" class="w-full h-9 rounded-lg border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-sm font-semibold">Tolak</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('alasan')
                <p class="px-4 pb-3 text-sm text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>
            @enderror
        </section>

        <section aria-labelledby="judulRiwayat" class="rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">
            <h2 id="judulRiwayat" class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 text-sm font-semibold text-slate-700 dark:text-slate-300">Baru diverifikasi</h2>
            @if($recent->isEmpty())
                <p class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Total</th>
                                <th class="px-4 py-2 font-semibold">Barang</th>
                                <th class="px-4 py-2 font-semibold">Pembeli</th>
                                <th class="px-4 py-2 font-semibold">Status</th>
                                <th class="px-4 py-2 font-semibold">Oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($recent as $payment)
                                <tr>
                                    <td class="px-4 py-2 tabular-nums font-semibold">{{ $rupiah($payment->total_amount) }}</td>
                                    <td class="px-4 py-2">{{ $payment->booking?->product?->title ?? '-' }}</td>
                                    <td class="px-4 py-2">{{ $payment->user?->name }}</td>
                                    <td class="px-4 py-2">
                                        {{ $payment->statusLabel() }}
                                        @if($payment->reject_reason)
                                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $payment->reject_reason }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-xs text-slate-500 dark:text-slate-400">{{ $payment->reviewer?->name }} · {{ $payment->reviewed_at?->format('d/m H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

</x-admin-layout>
