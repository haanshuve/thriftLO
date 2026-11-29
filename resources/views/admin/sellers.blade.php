<x-admin-layout title="Verifikasi Penjual">

    @php
        $tabs = [
            'pending'  => 'Menunggu',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
        ];
        $emptyText = [
            'pending'  => 'Tidak ada penjual yang menunggu verifikasi. Semua sudah ditinjau 🎉',
            'verified' => 'Belum ada penjual yang terverifikasi.',
            'rejected' => 'Belum ada penjual yang ditolak.',
        ];
    @endphp

    <div class="space-y-4">

        <div>
            <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100">Verifikasi penjual</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Cocokkan foto KTP dengan selfie sebelum menyetujui. Penjual baru bisa menayangkan barang setelah disetujui.</p>
        </div>

        <!-- Pendapatan platform dari komisi Kirim (terpisah dari langganan dan COD) -->
        @isset($commission)
            <section aria-labelledby="judulKomisi" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="judulKomisi" class="text-sm font-semibold text-slate-700 dark:text-slate-300">Pendapatan komisi Kirim</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Rp{{ number_format(config('thriftlo.escrow.platform_fee'), 0, ',', '.') }} per transaksi, dari {{ number_format($commission->orders, 0, ',', '.') }} pesanan yang dananya sudah cair. Belum termasuk langganan dan COD.
                    </p>
                </div>
                <p class="text-xl font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">Rp{{ number_format($commission->total, 0, ',', '.') }}</p>
            </section>
        @endisset

        <!-- Tab status -->
        <nav class="flex border-b border-slate-200 dark:border-slate-700" aria-label="Status verifikasi">
            @foreach($tabs as $key => $label)
                <a href="{{ route('admin.sellers', $key === 'pending' ? [] : ['status' => $key]) }}"
                   class="flex-1 sm:flex-none sm:px-6 text-center py-2.5 text-sm font-semibold border-b-2 -mb-px transition {{ $status === $key ? 'border-emerald-600 text-emerald-700 dark:text-emerald-300' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-300' }}"
                   @if($status === $key) aria-current="page" @endif>
                    {{ $label }}
                    <span class="ml-1 text-xs font-bold px-1.5 py-0.5 rounded-full {{ $key === 'pending' && ($counts[$key] ?? 0) > 0 ? 'bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300' : ($status === $key ? 'bg-emerald-100 dark:bg-emerald-900/40' : 'bg-slate-100 dark:bg-slate-800') }}">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <!-- Daftar penjual -->
        <div class="space-y-3">
            @forelse($sellers as $seller)
                @php $shopName = $seller->nama_toko ?: $seller->name; @endphp
                <article class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 overflow-hidden">
                    <div class="p-4 flex items-start gap-3">
                        <x-avatar :user="$seller" :name="$shopName" size="lg" />
                        <div class="flex-1 min-w-0">
                            <h2 class="font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $shopName }}</h2>
                            <p class="text-sm text-slate-600 dark:text-slate-400 truncate">{{ $seller->name }} · {{ $seller->email }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                📍 {{ $seller->lokasi_lapak ?: '-' }}
                                @if($seller->phone_number) · 📱 {{ $seller->phone_number }} @endif
                                · Daftar {{ $seller->created_at->locale('id')->diffForHumans() }}
                            </p>
                        </div>
                    </div>

                    <!-- Dokumen KYC -->
                    <div class="px-4 grid grid-cols-2 gap-3">
                        @foreach([
                            ['KTP', $seller->ktp_photo_path, 'admin.sellerKtp'],
                            ['Selfie dengan KTP', $seller->selfie_path, 'admin.sellerSelfie'],
                        ] as [$docLabel, $docPath, $docRoute])
                            <figure>
                                @if($docPath)
                                    <a href="{{ route($docRoute, $seller->id) }}" target="_blank" rel="noopener" class="block aspect-[4/3] rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 hover:opacity-90" title="Buka {{ $docLabel }} ukuran penuh">
                                        <img src="{{ route($docRoute, $seller->id) }}" alt="{{ $docLabel }} {{ $seller->name }}" loading="lazy" class="w-full h-full object-cover">
                                    </a>
                                @else
                                    <div class="aspect-[4/3] rounded-lg border border-dashed border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800/50 flex items-center justify-center text-xs text-slate-400 text-center px-2">Tidak ada file</div>
                                @endif
                                <figcaption class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $docLabel }}</figcaption>
                            </figure>
                        @endforeach
                    </div>

                    <!-- Aksi sesuai status -->
                    <div class="p-4 flex flex-wrap justify-end gap-2">
                        @if($seller->seller_status !== 'verified')
                            <form action="{{ route('admin.verifySeller', $seller->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="h-10 px-4 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">✓ Setujui</button>
                            </form>
                        @endif
                        @if($seller->seller_status === 'pending')
                            <form action="{{ route('admin.rejectSeller', $seller->id) }}" method="POST" onsubmit="return confirm('Tolak verifikasi {{ addslashes($shopName) }}? Penjual tidak akan bisa menayangkan barang.')">
                                @csrf
                                <button type="submit" class="h-10 px-4 rounded-lg border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-sm font-semibold">Tolak</button>
                            </form>
                        @elseif($seller->seller_status === 'verified')
                            <form action="{{ route('admin.rejectSeller', $seller->id) }}" method="POST" onsubmit="return confirm('Cabut verifikasi {{ addslashes($shopName) }}? Penjual tidak akan bisa menayangkan barang baru.')">
                                @csrf
                                <button type="submit" class="h-10 px-4 rounded-lg border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-sm font-semibold">Cabut verifikasi</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="text-center py-14 rounded-xl border border-dashed border-slate-300 dark:border-slate-600">
                    <p class="text-4xl mb-2" aria-hidden="true">🛡️</p>
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $emptyText[$status] }}</p>
                </div>
            @endforelse
        </div>
    </div>
</x-admin-layout>
