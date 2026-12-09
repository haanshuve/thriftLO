<x-market-layout title="Tiket Saya">

    @php
        $activeStatuses = \App\Models\Booking::ACTIVE_STATUSES;
        $rupiah = fn ($n) => 'Rp' . number_format($n, 0, ',', '.');
        // Popup pembatalan dibuka lagi kalau validasinya gagal (mis. kotak persetujuan belum dicentang)
        $cancelErrorBookingId = $errors->cancel->any() ? (int) old('booking_id') : null;
        // Booking yang masih menunggu pembayaran QRIS ikut di tab aktif, tapi tanpa QR COD
        $activeTabStatuses = [...$activeStatuses, \App\Models\Booking::AWAITING_PAYMENT];
        $activeBookings = $bookings->whereIn('status_cod', $activeTabStatuses);
        $historyBookings = $bookings->whereNotIn('status_cod', $activeTabStatuses);
        $tab = request('tab', $activeBookings->isNotEmpty() || $historyBookings->isEmpty() ? 'aktif' : 'riwayat');
        $tab = in_array($tab, ['aktif', 'riwayat'], true) ? $tab : 'aktif';
        $shown = $tab === 'aktif' ? $activeBookings : $historyBookings;

        $statusClass = [
            \App\Models\Booking::AWAITING_PAYMENT => 'bg-orange-100 dark:bg-orange-900/40 text-orange-800 dark:text-orange-300',
            'Pending'   => 'bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300',
            'Confirmed' => 'bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-300',
            'Completed' => 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300',
            'Cancelled' => 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-400',
        ];
        $imgSrc = fn ($p) => filter_var($p->image_url ?? $p->image_path, FILTER_VALIDATE_URL)
            ? ($p->image_url ?? $p->image_path)
            : asset('storage/' . ($p->image_url ?? $p->image_path));
        $firstActiveId = $activeBookings->whereIn('status_cod', $activeStatuses)->first()?->id;
        $orderBadge = [
            \App\Models\Order::AWAITING_PAYMENT  => 'bg-orange-100 dark:bg-orange-900/40 text-orange-800 dark:text-orange-300',
            \App\Models\Order::AWAITING_SHIPMENT => 'bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300',
            \App\Models\Order::SHIPPED           => 'bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-300',
            \App\Models\Order::COMPLETED         => 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300',
            \App\Models\Order::CANCELLED         => 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-400',
        ];
    @endphp

    <main class="max-w-3xl mx-auto px-4 sm:px-6 py-4 sm:py-6 space-y-4">

        <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100">Tiket Saya</h1>

        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300" role="status">✅ {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert">⚠️ {{ session('error') }}</div>
        @endif

        <!-- Pesanan lewat pengiriman -->
        @php $orders = $orders ?? collect(); @endphp
        @if($orders->isNotEmpty())
            <section aria-labelledby="judulPesanan" class="space-y-3">
                <h2 id="judulPesanan" class="text-base font-bold text-slate-900 dark:text-slate-100">Pesanan pengiriman</h2>
                @foreach($orders as $order)
                    @php $op = $order->product; $awaiting = $order->status === \App\Models\Order::AWAITING_SHIPMENT; @endphp
                    <article class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 overflow-hidden">
                        <div class="flex items-center justify-between gap-2 px-4 py-2.5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/60">
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-300 truncate">🏬 {{ $op->user->nama_toko ?? $op->user->name ?? 'Penjual' }}</p>
                            <span class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $orderBadge[$order->status] ?? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">{{ $order->statusLabel() }}</span>
                        </div>
                        <div class="p-4 flex gap-3">
                            <img src="{{ $imgSrc($op) }}" alt="" class="w-16 h-16 sm:w-20 sm:h-20 rounded-lg object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                                 onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=200&q=70'">
                            <div class="flex-1 min-w-0 text-xs text-slate-500 dark:text-slate-400 space-y-0.5">
                                <h3 class="text-sm sm:text-base text-slate-900 dark:text-slate-100 leading-snug line-clamp-2">{{ $op->title }}</h3>
                                <p>🚚 {{ $order->courier }} · Ongkir Rp{{ number_format($order->shipping_cost, 0, ',', '.') }}</p>
                                <p class="text-sm font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">Total Rp{{ number_format($order->total_price, 0, ',', '.') }}</p>
                                <p class="whitespace-pre-line break-words">🏠 {{ $order->shipping_address }}</p>
                                @if($order->destinationLabel())
                                    <p class="break-words">📍 Tujuan: {{ $order->destinationLabel() }}</p>
                                @endif
                            </div>
                        </div>

                        @php $payState = $order->paymentDisplayStatus(); $qris = $order->qrisPayment; @endphp
                        @if($payState !== 'paid')
                            {{-- Belum dibayar: status tagihan QRIS dan tombol ke tagihan yang sama (tidak pernah membuat tagihan baru) --}}
                            <div class="mx-4 mb-3 rounded-lg border px-3 py-2.5 text-xs space-y-2 {{ in_array($payState, ['expired', 'cancelled'], true) ? 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-600 dark:text-slate-400' : ($payState === 'rejected' ? 'border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300' : 'border-orange-200 dark:border-orange-800 bg-orange-50 dark:bg-orange-950/40 text-orange-900 dark:text-orange-200') }}"
                                 data-payment-state="{{ $payState }}">
                                @switch($payState)
                                    @case('awaiting_payment')
                                        <p class="font-semibold">Menunggu pembayaran</p>
                                        <p>Bayar {{ $qris ? $rupiah($qris->total_amount) : $rupiah($order->total_price) }} lewat QRIS lalu unggah buktinya{{ $qris ? ' sebelum ' . $qris->expires_at->format('d M Y, H:i') : '' }}. Barang ditahan untukmu sampai saat itu.</p>
                                        @break
                                    @case('awaiting_verification')
                                        <p class="font-semibold">Menunggu verifikasi admin</p>
                                        <p>Bukti bayar sudah terkirim. Penjual mengirim barang setelah pembayaranmu diverifikasi.</p>
                                        @break
                                    @case('rejected')
                                        <p class="font-semibold">Bukti bayar ditolak</p>
                                        <p class="break-words">Alasan: {{ $qris?->reject_reason }}</p>
                                        <p>Unggah bukti yang benar sebelum {{ $qris?->expires_at->format('d M Y, H:i') }}.</p>
                                        @break
                                    @case('expired')
                                        <p class="font-semibold">Pembayaran kedaluwarsa</p>
                                        <p>Pesanan dibatalkan karena tidak dibayar sampai batas waktu. Barangnya sudah dilepas.</p>
                                        @break
                                    @default
                                        <p class="font-semibold">Pesanan dibatalkan</p>
                                        <p>Pembayaran tidak selesai, jadi barangnya sudah dilepas.</p>
                                @endswitch
                                @if($order->isAwaitingPayment())
                                    <a href="{{ route('order.payment', $order) }}"
                                       class="flex items-center justify-center h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                                        {{ $payState === 'awaiting_verification' ? 'Lihat tagihan' : 'Bayar sekarang' }}
                                    </a>
                                @endif
                            </div>
                        @endif

                        @if($order->isPaid())
                        @php
                            // Linimasa sederhana: dibayar -> dikirim -> diterima/dana dicairkan
                            $steps = [
                                ['Dibayar', $order->paidAt(), 'Dana ditahan thriftLO'],
                                ['Dikirim', $order->dikirim_at, $awaiting ? 'Menunggu penjual mengirim' : null],
                                [$order->release_method === \App\Models\Order::RELEASED_AUTOMATICALLY ? 'Dana dicairkan otomatis' : 'Diterima · dana dicairkan',
                                    $order->released_at, $order->isReleased() ? null : 'Menunggu konfirmasimu'],
                            ];
                        @endphp
                        <ol class="mx-4 mb-3 space-y-1.5" aria-label="Status pesanan">
                            @foreach($steps as $i => [$label, $at, $note])
                                <li class="flex items-start gap-2 text-xs min-w-0">
                                    <span class="mt-0.5 w-4 h-4 shrink-0 rounded-full grid place-items-center text-[10px] font-bold {{ $at ? 'bg-emerald-700 text-white' : 'border border-slate-300 dark:border-slate-600 text-slate-400' }}" aria-hidden="true">{{ $at ? '✓' : $i + 1 }}</span>
                                    <p class="min-w-0 break-words {{ $at ? 'text-slate-700 dark:text-slate-300' : 'text-slate-400' }}">
                                        <span class="font-semibold">{{ $label }}</span>
                                        <span class="sr-only">{{ $at ? '(selesai)' : '(belum)' }}</span>
                                        @if($at) · {{ $at->format('d M Y, H:i') }}@elseif($note) · {{ $note }}@endif
                                    </p>
                                </li>
                            @endforeach
                        </ol>
                        @endif

                        @if($order->dikirim_at)
                            <!-- Info resi: salin lalu lacak di situs kurir -->
                            <div class="mx-4 mb-3 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5 text-xs text-slate-600 dark:text-slate-400 space-y-1.5 min-w-0">
                                @if($order->isInstant())
                                    {{-- Kurir instan dalam Batam: nama layanan + tautan lacak dari penjual (tanpa nomor telepon driver) --}}
                                    <p class="break-words">Kurir: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $order->layananInstanLabel() ?? 'Kurir instan' }}</span> <span class="text-slate-400">(kurir instan dalam kota)</span> · Dikirim {{ $order->dikirim_at->format('d M Y, H:i') }}</p>
                                    @if($order->nomor_resi)
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <span>Nomor resi:</span>
                                            <span class="font-mono text-sm font-bold tracking-wide text-slate-900 dark:text-slate-100 break-all">{{ $order->nomor_resi }}</span>
                                            <button type="button" data-token="{{ $order->nomor_resi }}" data-label="Salin resi" onclick="copyToken(this)"
                                                    class="shrink-0 px-2.5 py-1 rounded-md border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/50">Salin resi</button>
                                        </div>
                                    @endif
                                    @if($order->trackingUrl())
                                        <a href="{{ $order->trackingUrl() }}" target="_blank" rel="noopener noreferrer nofollow"
                                           class="flex items-center justify-center gap-1 w-full sm:w-auto sm:inline-flex h-9 px-4 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                                            Buka pelacakan <span aria-hidden="true">↗</span>
                                        </a>
                                    @else
                                        <p class="font-semibold text-slate-700 dark:text-slate-300">🛵 Kurir instan dipesan penjual</p>
                                    @endif
                                @elseif($order->nomor_resi)
                                    <p>Kurir: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $order->kurirLabel() }}</span> · Dikirim {{ $order->dikirim_at->format('d M Y, H:i') }}</p>
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span>Nomor resi:</span>
                                        <span class="font-mono text-sm font-bold tracking-wide text-slate-900 dark:text-slate-100 break-all">{{ $order->nomor_resi }}</span>
                                        <button type="button" data-token="{{ $order->nomor_resi }}" data-label="Salin resi" onclick="copyToken(this)"
                                                class="shrink-0 px-2.5 py-1 rounded-md border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/50">Salin resi</button>
                                    </div>
                                    @if($order->trackingUrl())
                                        <a href="{{ $order->trackingUrl() }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">
                                            Lacak paket di situs {{ $order->kurirLabel() }} <span aria-hidden="true">↗</span>
                                        </a>
                                        <p class="text-[11px] text-slate-400">Salin nomor resi, lalu tempel di halaman lacak kurir.</p>
                                    @else
                                        <p class="text-[11px] text-slate-400">Tanyakan halaman lacak paketnya ke penjual lewat chat.</p>
                                    @endif
                                @else
                                    <p>Dikirim {{ $order->dikirim_at->format('d M Y, H:i') }}. Penjual belum mencantumkan nomor resi; tanyakan lewat chat.</p>
                                @endif
                            </div>
                        @endif
                        @if($order->isReleased())
                            <p class="mx-4 mb-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-3 py-2 text-xs text-emerald-800 dark:text-emerald-300">
                                ✅ Pesanan selesai {{ $order->released_at->format('d M Y, H:i') }}. Dana sudah diteruskan ke penjual.
                            </p>
                        @elseif($order->status === \App\Models\Order::SHIPPED)
                            <!-- Escrow: dana dipegang thriftLO sampai pembeli konfirmasi -->
                            <div class="mx-4 mb-3 rounded-lg bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 px-3 py-2.5 text-xs text-sky-900 dark:text-sky-200 space-y-2">
                                <p>🔒 Pembayaranmu masih ditahan thriftLO. Sudah terima barangnya dan sesuai? Konfirmasi supaya dana diteruskan ke penjual. Kalau tidak dikonfirmasi, dana cair otomatis {{ $order->autoReleaseAt()->format('d M Y, H:i') }}.</p>
                                <form action="{{ route('order.confirm', $order) }}" method="POST"
                                      onsubmit="return confirm('Konfirmasi barang &quot;{{ addslashes($op->title) }}&quot; sudah diterima? Dana akan diteruskan ke penjual dan tidak bisa dibatalkan.')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="w-full h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Barang Sudah Diterima</button>
                                </form>
                            </div>
                        @endif
                        <div class="px-4 pb-4">
                            <a href="{{ route('chat.index', ['user_id' => $op->user_id, 'product_id' => $op->id]) }}"
                               class="flex items-center justify-center gap-2 h-10 rounded-lg border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 text-sm font-semibold">
                                Chat Penjual
                            </a>
                        </div>
                        @if($order->isReleased())
                            @include('reviews.partials.form', [
                                'review' => $order->review, 'action' => route('review.storeOrder', $order),
                                'field' => 'order_id', 'id' => $order->id,
                                'hint' => 'Bagaimana kondisi barang dan pengirimannya? (opsional)',
                            ])
                        @endif
                    </article>
                @endforeach
            </section>

            <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 pt-2">Tiket COD</h2>
        @endif

        <!-- Tab status -->
        <nav class="flex border-b border-slate-200 dark:border-slate-700" aria-label="Status tiket">
            @foreach(['aktif' => ['Aktif', $activeBookings->count()], 'riwayat' => ['Riwayat', $historyBookings->count()]] as $key => [$label, $count])
                <a href="{{ route('bookings.index', ['tab' => $key]) }}"
                   class="flex-1 sm:flex-none sm:px-6 text-center py-2.5 text-sm font-semibold border-b-2 -mb-px transition {{ $tab === $key ? 'border-emerald-600 text-emerald-700 dark:text-emerald-300' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-300' }}"
                   @if($tab === $key) aria-current="page" @endif>
                    {{ $label }} <span class="ml-1 text-xs font-bold px-1.5 py-0.5 rounded-full {{ $tab === $key ? 'bg-emerald-100 dark:bg-emerald-900/40' : 'bg-slate-100 dark:bg-slate-800' }}">{{ $count }}</span>
                </a>
            @endforeach
        </nav>

        <!-- Daftar tiket -->
        <div class="space-y-3">
            @forelse($shown as $b)
                @php
                    $p = $b->product;
                    $seller = $p->user;
                    $isActive = in_array($b->status_cod, $activeStatuses, true);
                @endphp

                <article class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 overflow-hidden">
                    <!-- Penjual & status -->
                    <div class="flex items-center justify-between gap-2 px-4 py-2.5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/60">
                        <p class="text-sm font-semibold text-slate-700 dark:text-slate-300 truncate">🏬 {{ $seller->nama_toko ?? $seller->name ?? 'Penjual' }}</p>
                        <span class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $statusClass[$b->status_cod] ?? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                            {{ $b->statusLabel() }}
                        </span>
                    </div>

                    <!-- Barang & info COD -->
                    <div class="p-4 flex gap-3">
                        <img src="{{ $imgSrc($p) }}" alt="" class="w-16 h-16 sm:w-20 sm:h-20 rounded-lg object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                             onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=200&q=70'">
                        <div class="flex-1 min-w-0">
                            <h2 class="text-sm sm:text-base text-slate-900 dark:text-slate-100 leading-snug line-clamp-2">{{ $p->title }}</h2>
                            <p class="mt-0.5 font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">Rp{{ number_format($p->price, 0, ',', '.') }}</p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">📍 {{ $b->cod_location }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">⏰ {{ \Illuminate\Support\Carbon::parse($b->cod_schedule)->format('d M Y, H:i') }}</p>
                            @if($b->booking_fee > 0)
                                <p class="text-xs text-slate-500 dark:text-slate-400">💳 Biaya booking {{ $rupiah($b->booking_fee) }} · {{ $b->feeStatusLabel() }}</p>
                            @endif
                        </div>
                    </div>

                    @if($isActive && $b->hasMeetingPoint())
                        <!-- Titik ketemuan yang kamu pilih saat booking -->
                        <div class="mx-4 mb-4">
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Titik ketemuan</p>
                            <x-cod-point-map compact :lat="$b->meeting_latitude" :lng="$b->meeting_longitude" :label="$b->cod_location"
                                             :distance="$b->meetingDistanceLabel('Kamu')" />
                        </div>
                    @elseif($isActive && $seller?->hasCodPoint())
                        <!-- Booking lama tanpa titik ketemuan: tampilkan lokasi acuan penjual seperti sebelumnya -->
                        <div class="mx-4 mb-4">
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Lokasi acuan COD penjual</p>
                            <x-cod-point-map :seller="$seller" compact />
                        </div>
                    @endif

                    @if($b->status_cod === 'Cancelled')
                        <!-- Informasi pembatalan -->
                        @php $bySeller = $b->cancelled_by === \App\Models\Booking::CANCELLED_BY_SELLER; @endphp
                        <div class="mx-4 mb-4 rounded-lg border px-3 py-2.5 text-xs space-y-0.5 {{ $bySeller ? 'border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 text-sky-900 dark:text-sky-200' : 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 text-slate-700 dark:text-slate-300' }}">
                            <p class="font-semibold">
                                {{ $bySeller ? 'Penjual membatalkan booking ini' : ($b->cancelled_by === \App\Models\Booking::CANCELLED_BY_SYSTEM ? 'Booking ini dibatalkan otomatis oleh sistem' : ($b->cancelled_by ? 'Kamu membatalkan booking ini' : 'Booking ini dibatalkan')) }}{{ $b->cancelled_at ? ' pada ' . $b->cancelled_at->format('d M Y, H:i') : '' }}.
                            </p>
                            @if($b->cancelReasonLabel())
                                <p>Alasan: {{ $b->cancelReasonLabel() }}</p>
                            @endif
                            {{-- Status refunded hanya ada di data lama --}}
                            @if($b->fee_status === \App\Models\Booking::FEE_REFUNDED)
                                <p>✅ Biaya booking {{ $rupiah($b->booking_fee) }} dikembalikan ke kamu.</p>
                            @elseif($b->fee_status === \App\Models\Booking::FEE_FORFEITED)
                                <p>Biaya booking {{ $rupiah($b->booking_fee) }} tidak dapat dikembalikan dan menjadi milik platform.</p>
                            @endif
                            <p>Token QR booking ini sudah tidak berlaku.</p>
                        </div>
                    @endif

                    @if($b->isAwaitingPayment())
                        <!-- Tagihan QRIS biaya booking belum dibayar (mode Midtrans) -->
                        <div class="mx-4 mb-4 rounded-lg border border-orange-200 dark:border-orange-800 bg-orange-50 dark:bg-orange-950/40 px-3 py-2.5 text-xs text-orange-900 dark:text-orange-200 flex items-center justify-between gap-3">
                            <p>Selesaikan pembayaran biaya booking{{ $b->payment_expires_at ? ' sebelum ' . $b->payment_expires_at->format('H:i') : '' }}. Token QR COD muncul setelah lunas.</p>
                            <a href="{{ route('booking.pay', $b) }}" class="shrink-0 rounded-lg bg-emerald-700 hover:bg-emerald-800 px-3 py-1.5 text-white font-semibold">Bayar sekarang</a>
                        </div>
                    @endif

                    @if($isActive)
                        <!-- QR untuk COD -->
                        <details class="group border-t border-slate-100 dark:border-slate-800" @if($b->id === $firstActiveId) open @endif>
                            <summary class="list-none cursor-pointer select-none px-4 py-3 flex items-center justify-between text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50/60 dark:hover:bg-emerald-950/40">
                                <span>Tampilkan QR untuk COD</span>
                                <svg class="w-4 h-4 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </summary>
                            <div class="px-4 pb-4 flex flex-col items-center text-center">
                                <div class="w-48 h-48 p-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl [&>svg]:w-full [&>svg]:h-full" role="img" aria-label="QR code token {{ $b->qr_token }}">
                                    {!! $b->qrCodeSvg() !!}
                                </div>
                                <p class="mt-3 font-mono text-lg font-bold tracking-widest text-slate-900 dark:text-slate-100">{{ $b->qr_token }}</p>
                                <button type="button" data-token="{{ $b->qr_token }}" onclick="copyToken(this)"
                                        class="mt-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">Salin token</button>
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400 max-w-xs">Tunjukkan QR atau token ini ke penjual saat bertemu. Jangan bagikan sebelum barang kamu cek.</p>
                            </div>
                        </details>

                        <div class="px-4 pb-4 pt-0">
                            <a href="{{ route('chat.index', ['user_id' => $p->user_id, 'product_id' => $p->id]) }}"
                               class="flex items-center justify-center gap-2 h-10 rounded-lg border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 text-sm font-semibold">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>
                                Chat Penjual
                            </a>
                            @if($cancelErrorBookingId === $b->id)
                                <p class="mt-2 text-sm text-rose-600 dark:text-rose-400" role="alert">{{ $errors->cancel->first() }}</p>
                            @endif
                            <button type="button" onclick="openCancelModal(this)"
                                    data-booking-id="{{ $b->id }}"
                                    data-url="{{ route('booking.cancel', $b) }}"
                                    data-product="{{ $p->title }}"
                                    data-seller="{{ $seller->nama_toko ?? $seller->name ?? 'Penjual' }}"
                                    data-schedule="{{ \Illuminate\Support\Carbon::parse($b->cod_schedule)->format('d M Y, H:i') }} · {{ $b->cod_location }}"
                                    data-status="{{ $b->statusLabel() }}"
                                    data-fee="{{ $b->booking_fee > 0 ? $rupiah($b->booking_fee) : '' }}"
                                    class="mt-2 w-full h-10 rounded-lg text-sm font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40">
                                Batalkan booking
                            </button>
                        </div>

                    @elseif($b->status_cod === 'Completed')
                        <!-- Ulasan -->
                        @include('reviews.partials.form', [
                            'review' => $b->review, 'action' => route('review.store', $b->id),
                            'field' => 'booking_id', 'id' => $b->id,
                            'hint' => 'Bagaimana kondisi barang dan pengalaman COD-nya? (opsional)',
                        ])
                    @endif
                </article>
            @empty
                <div class="text-center py-14 rounded-xl border border-dashed border-slate-300 dark:border-slate-600">
                    <p class="text-4xl mb-2" aria-hidden="true">🎟️</p>
                    @if($tab === 'aktif')
                        <p class="font-bold text-slate-800 dark:text-slate-200">Belum ada tiket aktif</p>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Booking barang di katalog untuk mendapatkan token QR COD.</p>
                    @else
                        <p class="font-bold text-slate-800 dark:text-slate-200">Belum ada riwayat transaksi</p>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Transaksi COD yang sudah selesai atau dibatalkan akan muncul di sini.</p>
                    @endif
                    <a href="{{ route('home') }}" class="inline-block mt-4 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Cari barang preloved</a>
                </div>
            @endforelse
        </div>
    </main>

    <!-- Popup konsekuensi pembatalan oleh pembeli -->
    <div id="cancelModal" class="fixed inset-0 bg-slate-900/60 hidden items-end sm:items-center justify-center z-50 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="cancelTitle">
        <div class="animate-fade-up bg-white dark:bg-slate-900 w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl p-5 sm:p-6 shadow-xl max-h-[92vh] overflow-y-auto">
            <div class="flex justify-between items-start gap-3 mb-3">
                <h3 id="cancelTitle" class="text-base font-bold text-slate-900 dark:text-slate-100">Batalkan booking COD?</h3>
                <button type="button" onclick="closeCancelModal()" class="w-8 h-8 shrink-0 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-600 dark:hover:text-slate-400 text-xl transition" aria-label="Tutup">&times;</button>
            </div>

            <form id="cancelForm" method="POST" action="" class="space-y-3">
                @csrf
                @method('PATCH')
                <input type="hidden" name="booking_id" id="cancelBookingId" value="">

                <dl class="rounded-xl border border-slate-200 dark:border-slate-700 divide-y divide-slate-100 dark:divide-slate-800 text-sm">
                    <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500 dark:text-slate-400">Barang</dt><dd id="cancelProduct" class="font-semibold text-slate-900 dark:text-slate-100 text-right"></dd></div>
                    <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500 dark:text-slate-400">Penjual</dt><dd id="cancelSeller" class="text-slate-800 dark:text-slate-200 text-right"></dd></div>
                    <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500 dark:text-slate-400">Jadwal</dt><dd id="cancelSchedule" class="text-slate-800 dark:text-slate-200 text-right"></dd></div>
                    <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500 dark:text-slate-400">Status</dt><dd id="cancelStatus" class="text-slate-800 dark:text-slate-200 text-right"></dd></div>
                </dl>

                <div id="cancelFeeWarning" class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-3 py-2.5 text-sm text-amber-900 dark:text-amber-200" role="note">
                    <p class="font-bold">⚠️ Biaya booking <span id="cancelFee"></span> yang sudah dibayar tidak dapat dikembalikan dan menjadi milik platform.</p>
                    <p class="mt-1 text-xs text-amber-800 dark:text-amber-300">Biaya booking menjaga barang tetap tertahan untukmu dan melindungi penjual dari pembatalan sepihak. Setelah dibatalkan, barang tayang lagi di katalog dan token QR-mu tidak berlaku.</p>
                </div>

                <div>
                    <label for="cancelReason" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Alasan pembatalan <span class="font-normal text-slate-400">(opsional)</span></label>
                    <select id="cancelReason" name="alasan" class="w-full border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500">
                        <option value="">Pilih alasan</option>
                        @foreach(\App\Models\Booking::BUYER_CANCEL_REASONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('alasan') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5 text-sm text-slate-700 dark:text-slate-300 cursor-pointer has-[:checked]:border-rose-300 dark:has-[:checked]:border-rose-700 has-[:checked]:bg-rose-50/50 dark:has-[:checked]:bg-rose-950/40">
                    <input type="checkbox" id="cancelAgree" name="setuju_konsekuensi" value="1" class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-rose-600 dark:text-rose-400 focus:ring-rose-500">
                    <span id="cancelAgreeText">Saya mengerti dan setuju biaya booking tidak dapat dikembalikan dan menjadi milik platform</span>
                </label>

                <p id="cancelError" class="hidden text-sm text-rose-600 dark:text-rose-400" role="alert"></p>

                <div class="flex flex-col-reverse sm:flex-row gap-2 pt-1">
                    <button type="submit" id="cancelSubmit" disabled
                            class="sm:flex-1 h-10 rounded-lg border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-sm font-semibold disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent">
                        Ya, batalkan booking
                    </button>
                    <button type="button" onclick="closeCancelModal()" class="sm:flex-1 h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                        Tetap lanjutkan booking
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCancelModal(button) {
            const d = button.dataset;
            document.getElementById('cancelForm').action = d.url;
            document.getElementById('cancelBookingId').value = d.bookingId;
            document.getElementById('cancelProduct').textContent = d.product;
            document.getElementById('cancelSeller').textContent = d.seller;
            document.getElementById('cancelSchedule').textContent = d.schedule;
            document.getElementById('cancelStatus').textContent = d.status;

            // Booking lama tanpa biaya booking: tidak ada biaya yang menjadi milik platform
            const hasFee = d.fee !== '';
            document.getElementById('cancelFee').textContent = d.fee;
            document.getElementById('cancelFeeWarning').classList.toggle('hidden', !hasFee);
            document.getElementById('cancelAgreeText').textContent = hasFee
                ? 'Saya mengerti dan setuju biaya booking tidak dapat dikembalikan dan menjadi milik platform'
                : 'Saya mengerti barang akan tayang lagi dan token QR-ku tidak berlaku';

            const agree = document.getElementById('cancelAgree');
            agree.checked = false;
            document.getElementById('cancelSubmit').disabled = true;

            const error = document.getElementById('cancelError');
            error.textContent = d.error || '';
            error.classList.toggle('hidden', !d.error);

            const modal = document.getElementById('cancelModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            agree.focus();
        }

        function closeCancelModal() {
            const modal = document.getElementById('cancelModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        // Tombol pembatalan baru aktif setelah kotak persetujuan dicentang (server tetap memvalidasi)
        document.getElementById('cancelAgree').addEventListener('change', function () {
            document.getElementById('cancelSubmit').disabled = !this.checked;
        });
        document.getElementById('cancelModal').addEventListener('click', function (e) {
            if (e.target === this) closeCancelModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeCancelModal();
        });

        @if($cancelErrorBookingId)
            // Validasi pembatalan gagal: buka lagi popup untuk booking yang sama beserta pesannya
            (function () {
                const button = document.querySelector('[data-booking-id="{{ $cancelErrorBookingId }}"]');
                if (button) {
                    button.dataset.error = @json($errors->cancel->first());
                    openCancelModal(button);
                }
            })();
        @endif

        function copyToken(button) {
            const token = button.dataset.token;
            const label = button.dataset.label || 'Salin token';
            const done = () => {
                button.textContent = 'Tersalin ✓';
                setTimeout(() => { button.textContent = label; }, 2000);
            };
            if (navigator.clipboard) {
                navigator.clipboard.writeText(token).then(done).catch(() => {});
            }
        }
    </script>
</x-market-layout>
