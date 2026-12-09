<x-market-layout title="Toko Saya">

    @php
        $user = Auth::user();
        $isSeller = $user->role === 'penjual';
        $isVerified = $isSeller && $user->seller_status === 'verified';
        $categories = \App\Models\Category::options();
        $myProducts = $myProducts ?? collect();
        $myBookings = $myBookings ?? collect();

        $countAvailable = $myProducts->filter(fn ($p) => strtolower($p->status) === 'available')->count();
        $countBooked = $myProducts->filter(fn ($p) => strtolower($p->status) === 'booked')->count();
        $countSold = $myProducts->filter(fn ($p) => strtolower($p->status) === 'sold out')->count();
        $countPendingCod = $myBookings->whereIn('status_cod', ['Pending', 'Confirmed'])->count();

        $statusCodClass = [
            \App\Models\Booking::AWAITING_PAYMENT => 'bg-orange-100 dark:bg-orange-900/40 text-orange-800 dark:text-orange-300',
            'Pending'   => 'bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300',
            'Confirmed' => 'bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-300',
            'Completed' => 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300',
            'Cancelled' => 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-400',
        ];
        $imgSrc = fn ($p) => filter_var($p->image_url ?? $p->image_path, FILTER_VALIDATE_URL)
            ? ($p->image_url ?? $p->image_path)
            : asset('storage/' . ($p->image_url ?? $p->image_path));
        $openUploadOnLoad = $errors->product->any();

        // Kuota produk gratis & langganan
        $hiddenProductIds = $hiddenProductIds ?? [];
        $freeLimit = (int) config('thriftlo.subscription.free_product_limit');
        $isSubscribed = $user->hasActiveSubscription();
        $activeCount = $countAvailable + $countBooked;
        $atLimit = !$isSubscribed && $activeCount >= $freeLimit;
    @endphp

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-4 sm:py-6 space-y-5">

        @unless($isSeller)
            <section class="rounded-xl border border-slate-200 dark:border-slate-700 p-6 text-center">
                <p class="text-4xl mb-2" aria-hidden="true">🏬</p>
                <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100">Halaman ini khusus penjual</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Akunmu terdaftar sebagai pembeli. Lihat transaksi booking-mu di halaman Transaksi.</p>
                <a href="{{ route('bookings.index') }}" class="inline-block mt-4 px-4 py-2 rounded-lg bg-emerald-700 text-white text-sm font-semibold hover:bg-emerald-800">Ke Transaksi Saya</a>
            </section>
        @else

        <!-- Kepala toko -->
        <section class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <x-avatar :user="$user" :name="$user->nama_toko ?: $user->name" size="xl" />
                <div class="min-w-0">
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100 truncate">{{ $user->nama_toko ?: $user->name }}</h1>
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500 dark:text-slate-400">
                        <span>📍 {{ $user->locationLabel() }}</span>
                        @if($isVerified)
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-2 py-0.5 rounded-full">✓ Penjual terverifikasi</span>
                        @elseif($user->seller_status === 'rejected')
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-2 py-0.5 rounded-full">Verifikasi ditolak</span>
                        @else
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 px-2 py-0.5 rounded-full">⏳ Menunggu verifikasi</span>
                        @endif
                    </div>
                </div>
            </div>

            @if($isVerified && $atLimit)
                {{-- Kuota gratis penuh: arahkan ke halaman langganan, bukan form upload --}}
                <a href="{{ route('subscription.show') }}" class="shrink-0 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                    <span aria-hidden="true" class="text-lg leading-none">+</span> Jual Barang
                </a>
            @elseif($isVerified)
                <button type="button" onclick="openUploadModal()" class="shrink-0 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                    <span aria-hidden="true" class="text-lg leading-none">+</span> Jual Barang
                </button>
            @else
                <button type="button" disabled class="shrink-0 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-400 text-sm font-semibold cursor-not-allowed" aria-describedby="kycStatus">
                    🔒 Jual Barang
                </button>
            @endif
        </section>

        <!-- Notifikasi -->
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300" role="status">✅ {{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert">⚠️ {{ session('error') }}</div>
        @endif

        <!-- Status KYC -->
        @if($user->seller_status === 'pending')
            <div id="kycStatus" class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-900 dark:text-amber-200">
                <p class="font-semibold">Dokumen KYC sedang ditinjau admin</p>
                <p class="text-amber-800 dark:text-amber-300 mt-0.5">Foto KTP & selfie kamu diperiksa maksimal 1×24 jam. Setelah disetujui, kamu bisa mulai menayangkan barang.</p>
            </div>
        @elseif($user->seller_status === 'rejected')
            <div id="kycStatus" class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-800 dark:text-rose-300">
                <p class="font-semibold">Verifikasi penjual ditolak</p>
                <p class="mt-0.5">Dokumen KYC kamu belum bisa disetujui. Hubungi admin thriftLO lewat chat untuk informasi lebih lanjut.</p>
            </div>
        @endif

        <!-- Paket & kuota produk -->
        @if($isVerified)
            <a href="{{ route('subscription.show') }}" class="flex items-center gap-3 rounded-xl border px-4 py-3 transition hover:shadow-sm {{ $isSubscribed ? 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/40' : ($atLimit ? 'border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40' : 'border-slate-200 dark:border-slate-700') }}">
                <span class="text-2xl" aria-hidden="true">{{ $isSubscribed ? '⭐' : '📦' }}</span>
                <div class="flex-1 min-w-0 text-sm">
                    @if($isSubscribed)
                        <p class="font-semibold text-slate-900 dark:text-slate-100">Langganan Unlimited · sisa {{ $user->subscriptionDaysLeft() }} hari</p>
                        <p class="text-slate-600 dark:text-slate-400">Aktif sampai {{ $user->subscription_expires_at->locale('id')->translatedFormat('j F Y') }}. Tayangkan produk tanpa batas.</p>
                    @elseif(count($hiddenProductIds) > 0)
                        <p class="font-semibold text-amber-900 dark:text-amber-200">{{ count($hiddenProductIds) }} produk disembunyikan dari katalog</p>
                        <p class="text-amber-800 dark:text-amber-300">Langgananmu sudah habis. Berlangganan lagi supaya semua produk tampil.</p>
                    @else
                        <p class="font-semibold {{ $atLimit ? 'text-amber-900 dark:text-amber-200' : 'text-slate-900 dark:text-slate-100' }}">Paket Gratis · {{ $activeCount }}/{{ $freeLimit }} produk aktif</p>
                        <p class="{{ $atLimit ? 'text-amber-800 dark:text-amber-300' : 'text-slate-500 dark:text-slate-400' }}">
                            {{ $atLimit ? 'Kuota penuh. Berlangganan Rp5.000/bulan untuk produk tanpa batas.' : 'Butuh lebih dari ' . $freeLimit . ' produk? Lihat paket Unlimited.' }}
                        </p>
                    @endif
                </div>
                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
        @endif

        <!-- Statistik -->
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Ringkasan toko">
            @foreach([
                ['Barang tayang', $countAvailable, 'text-emerald-700 dark:text-emerald-300'],
                ['Sedang di-booking', $countBooked, 'text-amber-700 dark:text-amber-300'],
                ['Terjual', $countSold, 'text-slate-900 dark:text-slate-100'],
                ['Janji COD aktif', $countPendingCod, 'text-sky-700 dark:text-sky-300'],
            ] as [$label, $value, $color])
                <div class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-3">
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</p>
                    <p class="text-2xl font-bold tabular-nums {{ $color }}">{{ $value }}</p>
                </div>
            @endforeach
        </section>

        <div class="grid lg:grid-cols-3 gap-5 items-start">

            <!-- Verifikasi QR COD -->
            <section class="lg:order-2 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/40 p-4 sm:p-5">
                <h2 class="font-bold text-slate-900 dark:text-slate-100">Verifikasi token QR</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">Saat bertemu pembeli, minta ia menunjukkan token QR di HP-nya, lalu masukkan di sini untuk menyelesaikan transaksi.</p>
                <form action="{{ route('booking.verify') }}" method="POST" class="mt-3 flex gap-2">
                    @csrf
                    <label for="qr_code_token" class="sr-only">Token QR pembeli</label>
                    <input type="text" id="qr_code_token" name="qr_code_token" placeholder="TL-XXXXXXXX" required autocomplete="off" autocapitalize="characters"
                           class="flex-1 min-w-0 border-slate-300 dark:border-slate-600 rounded-lg text-sm uppercase font-mono font-semibold focus:border-emerald-500 focus:ring-emerald-500">
                    <button type="submit" class="shrink-0 px-4 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Verifikasi</button>
                </form>

                {{-- Scan QR pembeli dengan kamera: hanya mengisi kolom token, tidak submit otomatis --}}
                <div class="mt-3" data-qr-scanner data-qr-target="qr_code_token">
                    <button type="button" data-qr-start
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-emerald-300 dark:border-emerald-700 bg-white dark:bg-slate-900 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-sm font-semibold disabled:opacity-60">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/></svg>
                        Scan dengan kamera
                    </button>
                    <div data-qr-area hidden class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-white dark:bg-slate-900 p-2">
                        <div id="qr-reader" data-qr-reader class="w-full overflow-hidden rounded-md bg-slate-900"></div>
                        <button type="button" data-qr-stop
                                class="mt-2 w-full px-4 py-2 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold">Tutup kamera</button>
                    </div>
                    <p data-qr-status hidden role="status" aria-live="polite" class="mt-2 text-xs font-medium text-slate-600 dark:text-slate-400"></p>
                </div>
            </section>

            <!-- Janji COD -->
            <section class="lg:order-1 lg:col-span-2 rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-baseline justify-between">
                    <h2 class="font-bold text-slate-900 dark:text-slate-100">Janji COD</h2>
                    <span class="text-xs text-slate-400">{{ $myBookings->count() }} booking</span>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($myBookings as $booking)
                        @php $bp = $booking->product; @endphp
                        <li class="p-3 sm:p-4 flex gap-3">
                            <img src="{{ $bp ? $imgSrc($bp) : '' }}" alt="" class="w-14 h-14 rounded-lg object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                                 onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=200&q=70'">
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 line-clamp-1">{{ $bp->title ?? 'Produk dihapus' }}</p>
                                    <span class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $statusCodClass[$booking->status_cod] ?? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                                        {{ $booking->statusLabel() }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pembeli: <span class="font-medium text-slate-700 dark:text-slate-300">{{ $booking->user->name ?? '-' }}</span></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    📍 {{ $booking->cod_location }} · ⏰ {{ \Illuminate\Support\Carbon::parse($booking->cod_schedule)->format('d M Y, H:i') }}
                                </p>
                                @if($booking->hasMeetingPoint() && ($booking->isActive() || $booking->isAwaitingPayment()))
                                    {{-- Titik ketemuan usulan pembeli; booking lama tanpa koordinat cukup menampilkan teks di atas --}}
                                    <x-cod-point-map class="mt-2" compact
                                                     :lat="$booking->meeting_latitude" :lng="$booking->meeting_longitude" :label="$booking->cod_location"
                                                     :distance="$booking->meetingDistanceLabel()" />
                                @endif
                                @if($booking->status_cod === 'Cancelled')
                                    <p class="mt-1.5 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 px-2 py-1.5 text-xs text-slate-600 dark:text-slate-400">
                                        {{ match ($booking->cancelled_by) { \App\Models\Booking::CANCELLED_BY_SELLER => 'Kamu membatalkan', \App\Models\Booking::CANCELLED_BY_SYSTEM => 'Sistem membatalkan otomatis', default => 'Pembeli membatalkan' } }} booking ini{{ $booking->cancelled_at ? ' pada ' . $booking->cancelled_at->format('d M Y, H:i') : '' }}{{ $booking->cancelReasonLabel() ? ' · Alasan: ' . $booking->cancelReasonLabel() : '' }}.
                                        @if($booking->feeStatusLabel())
                                            Biaya booking: {{ strtolower($booking->feeStatusLabel()) }}.
                                        @endif
                                        @if($booking->cancelled_by === \App\Models\Booking::CANCELLED_BY_BUYER)
                                            Barang sudah tayang lagi di katalog.
                                        @endif
                                    </p>
                                @elseif($booking->isAwaitingPayment())
                                    <p class="mt-1.5 text-xs text-orange-700 dark:text-orange-300">Pembeli sedang membayar biaya booking lewat QRIS. Barang ditahan sementara; kalau tidak dibayar, barang tayang lagi otomatis.</p>
                                @elseif($booking->isActive())
                                    {{-- Token sengaja disamarkan: penjual harus meminta token dari HP pembeli saat COD --}}
                                    <div class="mt-1 flex items-center justify-between gap-2">
                                        <p class="text-[11px] font-mono text-slate-400" title="Minta pembeli menunjukkan token QR saat bertemu">TOKEN: TL-••••••••</p>
                                        <button type="button" onclick="openSellerCancelModal(this)"
                                                data-url="{{ route('booking.sellerCancel', $booking) }}"
                                                data-booking-id="{{ $booking->id }}"
                                                data-product="{{ $bp->title ?? 'Produk' }}"
                                                data-buyer="{{ $booking->user->name ?? '-' }}"
                                                data-fee="{{ $booking->booking_fee > 0 ? 'Rp' . number_format($booking->booking_fee, 0, ',', '.') : '' }}"
                                                class="shrink-0 text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline">
                                            Batalkan (penjual)
                                        </button>
                                    </div>
                                    @if($errors->sellerCancel->any() && (int) old('booking_id') === $booking->id)
                                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400" role="alert">{{ $errors->sellerCancel->first() }}</p>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada pembeli yang booking barangmu.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <!-- Pesanan lewat pengiriman -->
        @php $myOrders = $myOrders ?? collect(); @endphp
        @if($myOrders->isNotEmpty() || !$user->isInBatam())
            <section class="rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-baseline justify-between">
                    <h2 class="font-bold text-slate-900 dark:text-slate-100">Pesanan pengiriman</h2>
                    <span class="text-xs text-slate-400">{{ $myOrders->where('status', \App\Models\Order::AWAITING_SHIPMENT)->count() }} perlu dikirim</span>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($myOrders as $order)
                        @php $op = $order->product; $awaiting = $order->status === \App\Models\Order::AWAITING_SHIPMENT; @endphp
                        <li class="p-3 sm:p-4 flex flex-col sm:flex-row gap-3" id="pesanan-{{ $order->id }}">
                            <div class="flex gap-3 flex-1 min-w-0">
                                <img src="{{ $imgSrc($op) }}" alt="" class="w-14 h-14 rounded-lg object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=200&q=70'">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 line-clamp-1">{{ $op->title }}</p>
                                        <span class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ match ($order->status) {
                                            \App\Models\Order::AWAITING_PAYMENT  => 'bg-orange-100 dark:bg-orange-900/40 text-orange-800 dark:text-orange-300',
                                            \App\Models\Order::AWAITING_SHIPMENT => 'bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300',
                                            \App\Models\Order::COMPLETED         => 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300',
                                            \App\Models\Order::CANCELLED         => 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-400',
                                            default                              => 'bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-300',
                                        } }}">{{ $order->statusLabel() }}</span>
                                    </div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pembeli: <span class="font-medium text-slate-700 dark:text-slate-300">{{ $order->user->name ?? '-' }}</span> · {{ $order->created_at->format('d M Y, H:i') }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">🚚 {{ $order->courier }} · Ongkir Rp{{ number_format($order->shipping_cost, 0, ',', '.') }} · <span class="font-semibold text-slate-700 dark:text-slate-300">Total Rp{{ number_format($order->total_price, 0, ',', '.') }}</span></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 whitespace-pre-line break-words">🏠 {{ $order->shipping_address }}</p>
                                    @if($order->destinationLabel())
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-words">📍 Tujuan: <span class="font-medium text-slate-700 dark:text-slate-300">{{ $order->destinationLabel() }}</span></p>
                                    @endif
                                    @if($order->dikirim_at)
                                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-words">
                                            📦 Dikirim {{ $order->dikirim_at->format('d M Y, H:i') }}
                                            @if($order->isInstant())
                                                · {{ $order->kurirLabel() }}
                                                @if($order->nomor_resi) · Resi <span class="font-mono font-semibold text-slate-700 dark:text-slate-300 break-all">{{ $order->nomor_resi }}</span>@endif
                                                @if($order->trackingUrl()) · <a href="{{ $order->trackingUrl() }}" target="_blank" rel="noopener noreferrer nofollow" class="font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">tautan lacak</a>@endif
                                            @elseif($order->nomor_resi)
                                                · {{ $order->kurirLabel() }} · Resi <span class="font-mono font-semibold text-slate-700 dark:text-slate-300 break-all">{{ $order->nomor_resi }}</span>
                                            @else
                                                · <span class="text-amber-700 dark:text-amber-300">belum ada nomor resi</span>
                                            @endif
                                        </p>
                                        @if($order->trackingEditable())
                                            {{-- Koreksi resi selama pembeli belum konfirmasi terima; terbuka sendiri kalau koreksi barusan gagal --}}
                                            <details class="mt-1 group" @if($errors->getBag('order' . $order->id)->any() || !$order->hasTrackingInfo()) open @endif>
                                                <summary class="cursor-pointer text-xs font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">{{ $order->hasTrackingInfo() ? 'Koreksi resi' : 'Isi nomor resi' }}</summary>
                                                @include('orders.partials.tracking-form', ['order' => $order, 'action' => route('order.tracking', $order), 'submitLabel' => 'Simpan resi', 'suffix' => 'edit'])
                                            </details>
                                        @endif
                                    @endif

                                    @if($order->isReleased())
                                        <!-- Dana escrow sudah cair: rincian potongan komisi -->
                                        <div class="mt-2 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50/70 dark:bg-emerald-950/40 px-3 py-2 text-xs">
                                            <p class="font-semibold text-emerald-800 dark:text-emerald-300">💰 Dana sudah cair ke kamu · {{ $order->released_at->format('d M Y, H:i') }}</p>
                                            <dl class="mt-1 space-y-0.5 text-slate-600 dark:text-slate-400">
                                                <div class="flex justify-between gap-3"><dt>Total transaksi</dt><dd class="tabular-nums">Rp{{ number_format($order->total_price, 0, ',', '.') }}</dd></div>
                                                <div class="flex justify-between gap-3"><dt>Komisi platform</dt><dd class="tabular-nums">−Rp{{ number_format($order->biaya_platform, 0, ',', '.') }}</dd></div>
                                                <div class="flex justify-between gap-3 border-t border-emerald-200 dark:border-emerald-800 pt-0.5 font-bold text-emerald-800 dark:text-emerald-300"><dt>Diterima bersih</dt><dd class="tabular-nums">Rp{{ number_format($order->sellerPayout(), 0, ',', '.') }}</dd></div>
                                            </dl>
                                            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ $order->release_method === \App\Models\Order::RELEASED_BY_BUYER ? 'Pembeli sudah konfirmasi barang diterima.' : 'Cair otomatis karena pembeli tidak konfirmasi dalam ' . config('thriftlo.escrow.auto_release_days') . ' hari.' }}</p>
                                        </div>
                                    @elseif($order->dikirim_at)
                                        <p class="mt-2 rounded-lg bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 px-3 py-2 text-xs text-sky-900 dark:text-sky-200">
                                            🔒 Dana ditahan thriftLO sampai pembeli konfirmasi barang diterima, atau cair otomatis {{ $order->autoReleaseAt()->format('d M Y, H:i') }}.
                                        </p>
                                    @endif

                                    @if($order->isAwaitingPayment())
                                        {{-- Belum dibayar: tidak ada tombol kirim sampai admin memverifikasi pembayaran pembeli --}}
                                        <p class="mt-2 rounded-lg border border-orange-200 dark:border-orange-800 bg-orange-50 dark:bg-orange-950/40 px-3 py-2 text-xs text-orange-900 dark:text-orange-200">
                                            ⏳ Menunggu pembayaran pembeli diverifikasi admin. Barang ditahan; <strong>jangan dikirim dulu</strong>.
                                        </p>
                                    @elseif($order->status === \App\Models\Order::CANCELLED)
                                        <p class="mt-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 px-3 py-2 text-xs text-slate-600 dark:text-slate-400">
                                            Pesanan dibatalkan karena pembeli tidak menyelesaikan pembayaran. Barang tayang lagi di katalog.
                                        </p>
                                    @endif

                                    @if($awaiting)
                                        <div class="mt-2 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50/60 dark:bg-amber-950/40 px-3 py-2.5">
                                            <p class="text-xs font-semibold text-amber-900 dark:text-amber-200">Sudah diserahkan ke kurir? Isi kurir dan nomor resinya.</p>
                                            @include('orders.partials.tracking-form', ['order' => $order, 'action' => route('order.ship', $order), 'submitLabel' => 'Tandai Sudah Dikirim', 'suffix' => 'ship'])
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada pesanan. Pembeli dari luar Batam bisa memesan lewat opsi pengiriman di produkmu.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        <!-- Inventaris -->
        <section>
            <div class="flex items-baseline justify-between mb-3">
                <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100">Barang saya</h2>
                <span class="text-xs text-slate-400">{{ $myProducts->count() }} barang</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-3 sm:gap-4">
                @forelse($myProducts as $item)
                    @php
                        $status = strtolower($item->status);
                        [$statusText, $statusClass] = match ($status) {
                            'available' => ['Tayang', 'bg-emerald-700 text-white'],
                            'booked'    => ['Di-booking', 'bg-amber-400 text-amber-950'],
                            default     => ['Terjual', 'bg-slate-700 text-white'],
                        };
                        $kondisi = preg_match('/\(([^)]+)\)/', (string) $item->grade, $m) ? $m[1] : ($item->grade ?: 'Preloved');
                    @endphp
                    <article class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden flex flex-col">
                        <div class="relative aspect-square bg-slate-100 dark:bg-slate-800 overflow-hidden">
                            <img src="{{ $imgSrc($item) }}" alt="{{ $item->title }}" loading="lazy"
                                 class="w-full h-full object-cover {{ $status === 'available' ? '' : 'opacity-60' }}"
                                 onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=500&q=80'">
                            <span class="absolute top-2 left-2 text-[11px] font-bold px-2 py-0.5 rounded-md shadow-sm {{ $statusClass }}">{{ $statusText }}</span>
                            @if($item->isTakenDown())
                                <span class="absolute inset-x-0 bottom-0 bg-rose-700/90 text-white text-xs font-semibold text-center py-1.5">⛔ Diturunkan admin</span>
                            @elseif(in_array($item->id, $hiddenProductIds, true))
                                <span class="absolute inset-x-0 bottom-0 bg-slate-900/75 text-white text-xs font-semibold text-center py-1.5">🙈 Disembunyikan</span>
                            @endif
                            @if($item->mode_jual === 'borongan')
                                <span class="absolute top-2 right-2 text-[11px] font-bold px-2 py-0.5 rounded-md bg-white/90 text-slate-700 shadow-sm">📦 Borongan</span>
                            @endif
                        </div>
                        <div class="p-2.5 sm:p-3 flex flex-col flex-1">
                            <h3 class="text-sm text-slate-800 dark:text-slate-200 leading-snug line-clamp-2 min-h-[2.5rem]" title="{{ $item->title }}">{{ $item->title }}</h3>
                            <p class="mt-1 text-base font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">Rp{{ number_format($item->price, 0, ',', '.') }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $categories[$item->kategori]['label'] ?? ($item->kategori ?: 'Tanpa kategori') }} · {{ $kondisi }}</p>
                            @if($item->isTakenDown())
                                <p class="mt-1 rounded-md bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-2 py-1 text-[11px] text-rose-800 dark:text-rose-300">Alasan: {{ $item->takedown_reason }}</p>
                            @endif
                            @if($item->hasVideoProof())
                                <p class="mt-0.5 text-[11px] font-semibold text-sky-700 dark:text-sky-300">🎥 Ada Video Proof</p>
                            @elseif($item->video_proof)
                                <a href="{{ $item->video_proof }}" target="_blank" rel="noopener" class="mt-0.5 text-[11px] font-semibold text-sky-700 dark:text-sky-300 hover:underline">🎥 Lihat video proof</a>
                            @else
                                <a href="{{ route('product.edit', $item->id) }}" class="mt-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300 hover:underline">⚠️ Tambahkan Video Proof</a>
                            @endif
                            @if($item->shipping_options)
                                <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">🚚 {{ count($item->shipping_options) }} opsi pengiriman</p>
                            @endif
                            <div class="mt-auto pt-2.5 flex gap-1.5">
                                <a href="{{ route('product.edit', $item->id) }}" class="flex-1 h-8 inline-flex items-center justify-center rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-emerald-300 dark:hover:border-emerald-700 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 hover:text-emerald-700 dark:hover:text-emerald-300 text-xs font-semibold">
                                    Edit
                                </a>
                                <form action="{{ route('product.destroy', $item->id) }}" method="POST" class="flex-1"
                                      onsubmit="return confirm('Hapus &quot;{{ addslashes($item->title) }}&quot; dari katalog?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="w-full h-8 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 hover:border-rose-300 dark:hover:border-rose-700 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:text-rose-700 dark:hover:text-rose-300 text-xs font-semibold">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full text-center py-12 rounded-xl border border-dashed border-slate-300 dark:border-slate-600">
                        <p class="text-4xl mb-2" aria-hidden="true">📦</p>
                        <p class="font-bold text-slate-800 dark:text-slate-200">Belum ada barang yang ditayangkan</p>
                        @if($isVerified)
                            <button type="button" onclick="openUploadModal()" class="mt-3 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">+ Jual barang pertamamu</button>
                        @else
                            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Kamu bisa mulai berjualan setelah verifikasi KYC disetujui.</p>
                        @endif
                    </div>
                @endforelse
            </div>
        </section>

        @endunless
    </main>

    @if($isVerified)
        <!-- Modal Jual Barang -->
        <div id="uploadModal" class="fixed inset-0 bg-slate-900/60 {{ $openUploadOnLoad ? 'flex' : 'hidden' }} items-end sm:items-center justify-center z-50 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="uploadTitle">
            <div class="bg-white dark:bg-slate-900 w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl shadow-xl max-h-[92vh] overflow-y-auto">
                <div class="sticky top-0 bg-white dark:bg-slate-900 flex justify-between items-center px-5 sm:px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                    <h3 id="uploadTitle" class="text-base font-bold text-slate-900 dark:text-slate-100">Jual barang preloved</h3>
                    <button type="button" onclick="closeUploadModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-600 dark:hover:text-slate-400 text-xl" aria-label="Tutup">&times;</button>
                </div>

                <form action="{{ route('product.store') }}" method="POST" enctype="multipart/form-data" class="px-5 sm:px-6 py-4 space-y-3.5"
                          onsubmit="this.querySelector('[type=submit]').disabled = true">
                    @csrf
                    <x-form-token />

                    @if($errors->product->any())
                        <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-3 py-2.5 text-sm text-rose-700 dark:text-rose-300 break-words" role="alert">
                            <p class="font-semibold">Barang belum tersimpan:</p>
                            <ul class="list-disc list-inside mt-0.5">
                                @foreach($errors->product->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-1 text-rose-600 dark:text-rose-400">Foto produk dan Video Proof perlu dipilih ulang.</p>
                        </div>
                    @endif

                    @include('products.partials.form-fields', ['product' => null, 'sellerInBatam' => $user->isInBatam()])

                    <button type="submit" class="w-full bg-emerald-700 hover:bg-emerald-800 text-white font-semibold py-2.5 rounded-lg text-sm">
                        Tayangkan ke katalog
                    </button>
                </form>
            </div>
        </div>

        <script>
            function openUploadModal() {
                const modal = document.getElementById('uploadModal');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.getElementById('nama_barang').focus();
            }

            function closeUploadModal() {
                const modal = document.getElementById('uploadModal');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }

            document.getElementById('uploadModal').addEventListener('click', function (e) {
                if (e.target === this) closeUploadModal();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeUploadModal();
            });
        </script>
    @endif

    @if($isSeller && $myBookings->contains(fn ($b) => $b->isActive()))
        <!-- Popup pembatalan oleh penjual -->
        <div id="sellerCancelModal" class="fixed inset-0 bg-slate-900/60 hidden items-end sm:items-center justify-center z-50 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="sellerCancelTitle">
            <div class="animate-fade-up bg-white dark:bg-slate-900 w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl p-5 sm:p-6 shadow-xl max-h-[92vh] overflow-y-auto">
                <div class="flex justify-between items-start gap-3 mb-3">
                    <div>
                        <h3 id="sellerCancelTitle" class="text-base font-bold text-slate-900 dark:text-slate-100">Batalkan booking ini?</h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5"><span id="sellerCancelProduct" class="font-semibold text-slate-700 dark:text-slate-300"></span> · pembeli <span id="sellerCancelBuyer"></span></p>
                    </div>
                    <button type="button" onclick="closeSellerCancelModal()" class="w-8 h-8 shrink-0 rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-600 dark:hover:text-slate-400 text-xl transition" aria-label="Tutup">&times;</button>
                </div>

                <form id="sellerCancelForm" method="POST" action="" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="booking_id" id="sellerCancelBookingId" value="">

                    <p id="sellerCancelFeeNote" class="rounded-lg border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 px-3 py-2.5 text-xs text-sky-900 dark:text-sky-200">
                        Biaya booking <span id="sellerCancelFee" class="font-semibold"></span> yang dibayar pembeli tidak dapat dikembalikan dan menjadi milik platform. Token QR-nya tidak berlaku lagi.
                    </p>

                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Alasan pembatalan</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(\App\Models\Booking::SELLER_CANCEL_REASONS as $value => $label)
                                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm text-slate-700 dark:text-slate-300 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-950/40">
                                    <input type="radio" name="alasan" value="{{ $value }}" required class="text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500" onchange="suggestProductAction(this.value)">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Setelah dibatalkan, barangnya...</legend>
                        <div class="space-y-2">
                            <label class="flex items-start gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm text-slate-700 dark:text-slate-300 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-950/40">
                                <input type="radio" name="tindakan_produk" value="tayangkan" required class="mt-0.5 text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500">
                                <span><span class="font-semibold">Tayangkan lagi</span><span class="block text-xs text-slate-500 dark:text-slate-400">Barang tersedia lagi di katalog untuk pembeli lain.</span></span>
                            </label>
                            <label class="flex items-start gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm text-slate-700 dark:text-slate-300 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-950/40">
                                <input type="radio" name="tindakan_produk" value="nonaktifkan" required class="mt-0.5 text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500">
                                <span><span class="font-semibold">Turunkan dari katalog</span><span class="block text-xs text-slate-500 dark:text-slate-400">Barang ditandai tidak tersedia, mis. sudah terjual atau rusak.</span></span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="flex flex-col-reverse sm:flex-row gap-2 pt-1">
                        <button type="submit" class="sm:flex-1 h-10 rounded-lg border border-rose-300 dark:border-rose-700 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-sm font-semibold">
                            Ya, batalkan booking
                        </button>
                        <button type="button" onclick="closeSellerCancelModal()" class="sm:flex-1 h-10 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">
                            Tidak jadi
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openSellerCancelModal(button) {
                const d = button.dataset;
                const form = document.getElementById('sellerCancelForm');
                form.reset();
                form.action = d.url;
                document.getElementById('sellerCancelBookingId').value = d.bookingId;
                document.getElementById('sellerCancelProduct').textContent = d.product;
                document.getElementById('sellerCancelBuyer').textContent = d.buyer;
                document.getElementById('sellerCancelFee').textContent = d.fee;
                document.getElementById('sellerCancelFeeNote').classList.toggle('hidden', d.fee === '');

                const modal = document.getElementById('sellerCancelModal');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }

            function closeSellerCancelModal() {
                const modal = document.getElementById('sellerCancelModal');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }

            // Saran awal: barang terjual/rusak diturunkan, alasan lain ditayangkan lagi (penjual tetap bisa mengubah)
            function suggestProductAction(reason) {
                const action = ['sudah_terjual', 'barang_rusak'].includes(reason) ? 'nonaktifkan' : 'tayangkan';
                document.querySelector('#sellerCancelForm input[name="tindakan_produk"][value="' + action + '"]').checked = true;
            }

            document.getElementById('sellerCancelModal').addEventListener('click', function (e) {
                if (e.target === this) closeSellerCancelModal();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeSellerCancelModal();
            });
        </script>
    @endif
</x-market-layout>
