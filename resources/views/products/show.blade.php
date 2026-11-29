<x-market-layout :title="$product->title">

    @php
        $seller = $product->user;
        // Produk lama tanpa galeri tetap tampil dengan satu foto dari image_url
        $gallery = $product->galleryUrls();
        $img = $gallery[0] ?? \App\Models\Product::publicImageUrl($product->image_url ?? $product->image_path);
        $status = strtolower($product->status);
        $isTakenDown = $product->isTakenDown();
        $isAvailable = $status === 'available' && !$isTakenDown;
        // Admin hanya mengelola platform: tombol booking & checkout disembunyikan
        $isAdminViewer = (bool) auth()->user()?->isAdmin();
        $canCod = $product->supportsCod();
        $shippingOptions = $product->shippingOptions();
        // Kurir instan dalam Batam: dibentuk sistem dari tarif penjual Batam, hanya untuk tujuan Dalam Batam
        $instantCost = $product->instantShippingCost();
        $offersShipping = !empty($shippingOptions) || $instantCost !== null;
        $shippingCosts = [...array_column($shippingOptions, 'cost'), ...($instantCost !== null ? [$instantCost] : [])];
        $price = (int) $product->price;
        $rupiah = fn ($n) => 'Rp' . number_format($n, 0, ',', '.');
        $selectedOption = old('shipping_option');
    @endphp

    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-4 sm:py-6 space-y-4">

        <a href="{{ route('home') }}" class="inline-flex items-center gap-1 text-sm font-medium text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-300">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            Kembali ke katalog
        </a>

        @if(session('error'))
            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-900 dark:text-amber-200" role="alert">⚠️ {{ session('error') }}</div>
        @endif

        @if($isTakenDown)
            <div class="rounded-lg border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm text-rose-800 dark:text-rose-300" role="alert">
                <p class="font-semibold">⛔ Barang ini diturunkan admin dan tidak tampil di katalog.</p>
                <p class="mt-0.5">Alasan: {{ $product->takedown_reason }}</p>
            </div>
        @endif

        <div class="grid md:grid-cols-2 gap-5 md:gap-8 items-start">
            <!-- Galeri foto -->
            <div class="space-y-2" data-gallery>
                <div class="relative aspect-square rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700">
                    <img id="galleryMain" src="{{ $img }}" alt="{{ $product->title }}" class="w-full h-full object-cover {{ $isAvailable ? '' : 'grayscale-[40%]' }}"
                         onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=800&q=80'">
                    @if(count($gallery) > 1)
                        <span id="galleryCounter" class="absolute top-2 right-2 rounded-full bg-slate-900/70 px-2 py-0.5 text-xs font-semibold text-white tabular-nums" aria-live="polite">1/{{ count($gallery) }}</span>
                        <button type="button" data-gallery-prev aria-label="Foto sebelumnya"
                                class="absolute left-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-white/85 hover:bg-white dark:hover:bg-slate-900 text-slate-800 shadow flex items-center justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        <button type="button" data-gallery-next aria-label="Foto berikutnya"
                                class="absolute right-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-white/85 hover:bg-white dark:hover:bg-slate-900 text-slate-800 shadow flex items-center justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    @endif
                    @unless($isAvailable)
                        <span class="absolute inset-x-0 bottom-0 bg-slate-900/75 text-white text-sm font-semibold text-center py-2">
                            {{ $isTakenDown ? 'Diturunkan admin' : ($status === 'booked' ? 'Sedang dalam transaksi' : 'Sudah terjual') }}
                        </span>
                    @endunless
                </div>

                @if(count($gallery) > 1)
                    <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Pilih foto produk">
                        @foreach($gallery as $i => $url)
                            <button type="button" data-gallery-thumb data-src="{{ $url }}" data-index="{{ $i + 1 }}"
                                    aria-label="Lihat foto {{ $i + 1 }} dari {{ count($gallery) }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}"
                                    class="shrink-0 w-16 h-16 sm:w-20 sm:h-20 rounded-lg overflow-hidden border-2 {{ $i === 0 ? 'border-emerald-600' : 'border-transparent opacity-70 hover:opacity-100' }} focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                                <img src="{{ $url }}" alt="" loading="lazy" class="w-full h-full object-cover">
                            </button>
                        @endforeach
                    </div>
                    <script>
                        // Galeri slide: panah kiri/kanan (berputar), thumbnail, tombol panah keyboard, dan geser di layar sentuh
                        (function () {
                            const gallery = document.querySelector('[data-gallery]');
                            const main = document.getElementById('galleryMain');
                            const counter = document.getElementById('galleryCounter');
                            const thumbs = Array.from(document.querySelectorAll('[data-gallery-thumb]'));
                            const total = thumbs.length;
                            let current = 0;

                            function show(index) {
                                current = (index + total) % total;
                                const thumb = thumbs[current];
                                main.src = thumb.dataset.src;
                                counter.textContent = (current + 1) + '/' + total;
                                thumbs.forEach(function (t, i) {
                                    const active = i === current;
                                    t.setAttribute('aria-pressed', active ? 'true' : 'false');
                                    t.classList.toggle('border-emerald-600', active);
                                    t.classList.toggle('border-transparent', !active);
                                    t.classList.toggle('opacity-70', !active);
                                });
                                thumb.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                            }

                            thumbs.forEach(function (thumb, i) {
                                thumb.addEventListener('click', function () { show(i); });
                            });
                            gallery.querySelector('[data-gallery-prev]').addEventListener('click', function () { show(current - 1); });
                            gallery.querySelector('[data-gallery-next]').addEventListener('click', function () { show(current + 1); });

                            gallery.addEventListener('keydown', function (e) {
                                if (e.key === 'ArrowLeft') { e.preventDefault(); show(current - 1); }
                                if (e.key === 'ArrowRight') { e.preventDefault(); show(current + 1); }
                            });

                            let touchX = null;
                            main.addEventListener('touchstart', function (e) { touchX = e.touches[0].clientX; }, { passive: true });
                            main.addEventListener('touchend', function (e) {
                                if (touchX === null) return;
                                const dx = e.changedTouches[0].clientX - touchX;
                                touchX = null;
                                if (Math.abs(dx) > 40) show(current + (dx < 0 ? 1 : -1));
                            });
                        })();
                    </script>
                @endif
            </div>

            <!-- Info & aksi -->
            <div class="space-y-4">
                <div>
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                        {{ $categories[$product->kategori]['label'] ?? ($product->kategori ?: 'Tanpa kategori') }}
                        · {{ $product->grade ?: 'Preloved' }}
                        @if($product->mode_jual === 'borongan') · 📦 Borongan @endif
                    </p>
                    @if($brandName = $product->brandName())
                        <p class="mt-1.5 text-sm font-bold uppercase tracking-wide text-slate-600 dark:text-slate-400">
                            @if($brandUrl = $product->brandUrl())
                                <a href="{{ $brandUrl }}" class="hover:text-emerald-700 dark:hover:text-emerald-300 hover:underline">{{ $brandName }}</a>
                            @else
                                {{ $brandName }}
                            @endif
                        </p>
                    @endif
                    <h1 class="mt-1 text-xl sm:text-2xl font-bold text-slate-900 dark:text-slate-100 leading-snug">{{ $product->title }}</h1>
                    <p class="mt-2 text-2xl sm:text-3xl font-black text-emerald-700 dark:text-emerald-300 tabular-nums">{{ $rupiah($price) }}</p>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Harga pas, sesuai yang tertera.</p>
                    @if($brandName)
                        <p class="mt-2 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 px-3 py-2 text-xs text-amber-900 dark:text-amber-200 leading-relaxed">
                            ℹ️ Merek diisi oleh penjual. ThriftLO tidak menjamin keaslian barang.
                            Cek dulu
                            @if($product->hasVideoProof())
                                <a href="#videoProofTitle" class="font-semibold underline">Video Proof</a>
                            @else
                                foto barangnya
                            @endif
                            dan tanyakan detail ke penjual lewat
                            @if($isOwner)
                                chat
                            @else
                                <a href="{{ route('chat.index', ['user_id' => $product->user_id, 'product_id' => $product->id]) }}" class="font-semibold underline">chat</a>
                            @endif
                            sebelum membeli.
                        </p>
                    @endif
                </div>

                <!-- Penjual -->
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2.5">
                    <x-avatar :user="$seller" :name="$seller->nama_toko ?: $seller->name" size="md" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                            {{ $seller->nama_toko ?: $seller->name }}
                            @if($seller->seller_status === 'verified')<span class="text-emerald-600 dark:text-emerald-400" title="Penjual terverifikasi">✓</span>@endif
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ $canCod ? '📍' : '🚚' }} {{ $seller->locationLabel() }} ·{{ $canCod ? 'Bisa COD di Batam' : 'Hanya pengiriman' }}</p>
                        @if($sellerRating['count'] > 0)
                            <a href="#ulasan" class="mt-0.5 inline-flex items-center gap-1 text-xs text-slate-600 dark:text-slate-400 hover:text-emerald-700 dark:hover:text-emerald-300 hover:underline">
                                <span class="text-amber-400" aria-hidden="true">★</span>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ number_format($sellerRating['average'], 1, ',', '') }}</span>
                                <span>· {{ $sellerRating['count'] }} ulasan</span>
                            </a>
                        @else
                            <p class="mt-0.5 text-xs text-slate-400">Belum ada ulasan</p>
                        @endif
                    </div>
                    @unless($isOwner)
                        <a href="{{ route('chat.index', ['user_id' => $seller->id, 'product_id' => $product->id]) }}" class="shrink-0 h-9 px-3 inline-flex items-center rounded-lg border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 text-sm font-semibold">Tanya</a>
                    @endunless
                </div>

                <!-- Aksi beli -->
                @if($isOwner)
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-4 text-sm text-slate-600 dark:text-slate-400 flex items-center justify-between gap-3">
                        <span>Ini barang kamu.</span>
                        <a href="{{ route('product.edit', $product->id) }}" class="h-9 px-4 inline-flex items-center rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-semibold">Edit barang</a>
                    </div>
                @elseif($isAdminViewer)
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-4 text-sm text-slate-600 dark:text-slate-400 flex items-center justify-between gap-3">
                        <span>Kamu masuk sebagai admin, jadi tidak bisa booking atau checkout.</span>
                        <a href="{{ route('admin.products', ['q' => $product->title]) }}" class="shrink-0 h-9 px-4 inline-flex items-center rounded-lg bg-slate-900 hover:bg-slate-700 text-white font-semibold">Kelola di panel</a>
                    </div>
                @elseif(!$isAvailable)
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-4 text-sm text-slate-600 dark:text-slate-400">
                        {{ $isTakenDown ? 'Barang ini tidak bisa dibeli.' : ($status === 'booked' ? 'Barang ini sedang dalam transaksi dengan pembeli lain.' : 'Barang ini sudah terjual.') }}
                        <a href="{{ route('home') }}" class="font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">Cari barang lain</a>
                    </div>
                @else
                    @php
                        $bothMethods = $canCod && $offersShipping;
                        // Setelah checkout gagal validasi, langsung buka pilihan Kirim lagi
                        $startWithShipping = $selectedOption !== null || $errors->has('shipping_address') || $errors->has('shipping_option');
                    @endphp

                    @if($bothMethods)
                        <!-- Pilih cara beli: COD atau Kirim -->
                        <fieldset id="buyMethod">
                            <legend class="text-sm font-semibold text-slate-900 dark:text-slate-100 mb-2">Mau beli dengan cara apa?</legend>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach([
                                    ['cod', '🤝', 'COD di Batam', 'Ketemuan, cek barang, bayar di tempat', !$startWithShipping],
                                    ['ship', '🚚', 'Kirim ke alamat', 'Ongkir mulai ' . $rupiah(min($shippingCosts)), $startWithShipping],
                                ] as [$value, $icon, $title, $hint, $checked])
                                    <label class="flex flex-col gap-0.5 rounded-xl border-2 border-slate-200 dark:border-slate-700 p-3 cursor-pointer transition hover:border-slate-300 dark:hover:border-slate-600 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/70 dark:has-[:checked]:bg-emerald-950/40 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-emerald-500">
                                        <input type="radio" name="buy_method" value="{{ $value }}" class="sr-only" @checked($checked)>
                                        <span class="text-xl" aria-hidden="true">{{ $icon }}</span>
                                        <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</span>
                                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    @if($canCod)
                        <div data-method="cod" class="rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/40 p-4">
                            <h2 class="font-semibold text-slate-900 dark:text-slate-100">Booking COD</h2>
                            <p class="text-sm text-slate-600 dark:text-slate-400 mt-0.5">Ketemuan di Batam, cek barangnya, baru bayar di tempat.</p>
                            @if($seller->hasCodPoint())
                                <div class="mt-3">
                                    <p class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Lokasi acuan COD penjual <span class="font-normal text-slate-500 dark:text-slate-400">· kamu memilih titik ketemuannya saat booking</span></p>
                                    <x-cod-point-map :seller="$seller" />
                                </div>
                            @endif
                            @auth
                                <button type="button" data-url="{{ route('product.book', $product->id) }}" data-name="{{ $product->title }}" data-price="{{ $price }}" onclick="openBookingModal(this)"
                                        data-suggest-url="{{ route('product.codSuggestions', $product) }}"
                                        @if($seller->hasCodPoint()) data-seller-lat="{{ $seller->cod_latitude }}" data-seller-lng="{{ $seller->cod_longitude }}" data-seller-label="{{ $seller->cod_address }}" @endif
                                        class="mt-3 w-full h-11 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold transition active:scale-[0.98] motion-reduce:transform-none">
                                    Booking COD
                                </button>
                                <p class="mt-2 text-[11px] text-slate-500 dark:text-slate-400">
                                    Biaya booking {{ $rupiah((int) config('thriftlo.booking.fee')) }} dibayar via QRIS untuk mengunci barang. Biaya ini tidak dapat dikembalikan dan menjadi milik platform.
                                </p>
                            @else
                                <a href="{{ route('login') }}" class="mt-3 w-full h-11 inline-flex items-center justify-center rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Masuk untuk booking COD</a>
                            @endauth
                        </div>
                    @endif

                    @if($offersShipping)
                        <!-- Pilih pengiriman -->
                        <form id="pengiriman" data-method="ship" action="{{ route('order.store', $product) }}" method="POST" class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 space-y-3 scroll-mt-20">
                            @csrf
                            <x-form-token />
                            <div>
                                <h2 class="font-semibold text-slate-900 dark:text-slate-100">Pilih Pengiriman</h2>
                                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Dikirim dari {{ $seller->isInBatam() || $seller->kota_lapak ? $seller->locationLabel() : 'luar Batam' }}.</p>
                            </div>

                            {{-- Tujuan dipilih pembeli (bukan ditebak dari teks alamat); menentukan tersedianya kurir instan --}}
                            @php
                                $tujuanBatam = \App\Http\Controllers\OrderController::TUJUAN_BATAM;
                                $tujuanValue = (string) old('tujuan_pengiriman');
                            @endphp
                            <fieldset class="min-w-0 space-y-2" x-data="{ tujuan: @js($tujuanValue) }">
                                <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Tujuan pengiriman</legend>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach([$tujuanBatam => 'Dalam Batam', \App\Http\Controllers\OrderController::TUJUAN_LUAR => 'Luar Batam'] as $value => $label)
                                        <label class="flex min-w-0 items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/60 dark:has-[:checked]:bg-emerald-950/40">
                                            <input type="radio" name="tujuan_pengiriman" value="{{ $value }}" x-model="tujuan" required
                                                   @checked($tujuanValue === $value)
                                                   class="text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500">
                                            <span class="min-w-0 text-sm font-medium text-slate-800 dark:text-slate-200">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('tujuan_pengiriman')
                                    <p class="text-sm text-rose-600 dark:text-rose-400 break-words" role="alert">{{ $message }}</p>
                                @enderror

                                <div x-show="tujuan === @js($tujuanBatam)" @if($tujuanValue !== $tujuanBatam) style="display: none" @endif>
                                    <label for="kecamatan" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Kecamatan tujuan</label>
                                    <select id="kecamatan" name="kecamatan" x-bind:required="tujuan === @js($tujuanBatam)" @if($tujuanValue === $tujuanBatam) required @endif
                                            class="w-full min-w-0 border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500">
                                        <option value="" disabled @selected(!old('kecamatan'))>Pilih kecamatan di Batam</option>
                                        @foreach(\App\Models\Order::kecamatanOptions() as $value => $label)
                                            <option value="{{ $value }}" @selected(old('kecamatan') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('kecamatan')
                                        <p class="mt-1 text-sm text-rose-600 dark:text-rose-400 break-words" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            </fieldset>

                            <fieldset class="min-w-0 space-y-2" id="opsiPengiriman">
                                <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Kurir</legend>
                                @foreach($shippingOptions as $i => $option)
                                    <label class="flex min-w-0 items-center gap-3 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/60 dark:has-[:checked]:bg-emerald-950/40">
                                        <input type="radio" name="shipping_option" value="{{ $i }}" data-cost="{{ (int) $option['cost'] }}" required
                                               @checked((string) $selectedOption === (string) $i)
                                               class="text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500">
                                        <span class="flex-1 min-w-0 text-sm font-medium text-slate-800 dark:text-slate-200 break-words">{{ $option['courier'] }}</span>
                                        <span class="shrink-0 text-sm font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ $rupiah($option['cost']) }}</span>
                                    </label>
                                @endforeach
                                @if($instantCost !== null)
                                    @php $instantShown = $tujuanValue === $tujuanBatam; @endphp
                                    {{-- Muncul/hilang langsung saat tujuan diganti (script di bawah); server tetap menolak untuk Luar Batam --}}
                                    <label data-instant-option class="{{ $instantShown ? 'flex' : 'hidden' }} min-w-0 items-center gap-3 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/60 dark:has-[:checked]:bg-emerald-950/40">
                                        <input type="radio" name="shipping_option" value="{{ \App\Models\Order::INSTANT_OPTION }}" data-cost="{{ $instantCost }}" required
                                               @checked($instantShown && (string) $selectedOption === \App\Models\Order::INSTANT_OPTION) @disabled(!$instantShown)
                                               class="text-emerald-600 dark:text-emerald-400 focus:ring-emerald-500">
                                        <span class="flex-1 min-w-0 text-sm text-slate-800 dark:text-slate-200 break-words">
                                            <span class="block font-medium">{{ \App\Models\Order::INSTANT_OPTION_LABEL }}</span>
                                            <span class="block text-xs text-slate-500 dark:text-slate-400">GoSend, Grab Express, Lalamove, dll. · khusus tujuan Dalam Batam</span>
                                        </span>
                                        <span class="shrink-0 text-sm font-semibold text-slate-700 dark:text-slate-300 tabular-nums">{{ $rupiah($instantCost) }}</span>
                                    </label>
                                    @if(empty($shippingOptions))
                                        <p data-instant-only-note class="{{ $instantShown ? 'hidden' : '' }} rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 px-3 py-2 text-xs text-amber-900 dark:text-amber-200 break-words">
                                            Barang ini hanya bisa dikirim dengan kurir instan untuk tujuan Dalam Batam. Pilih tujuan Dalam Batam, atau tanya penjual lewat chat.
                                        </p>
                                    @endif
                                @endif
                            </fieldset>
                            @error('shipping_option')
                                <p class="text-sm text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>
                            @enderror

                            <div>
                                <label for="shipping_address" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat pengiriman</label>
                                <textarea id="shipping_address" name="shipping_address" rows="3" maxlength="500" required
                                          placeholder="Nama penerima, jalan, nomor rumah, kelurahan, kecamatan, kota, kode pos"
                                          class="w-full border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500">{{ old('shipping_address') }}</textarea>
                                @error('shipping_address')
                                    <p class="mt-1 text-sm text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Rincian harga -->
                            <dl class="rounded-lg bg-slate-50 dark:bg-slate-800/50 px-3 py-2.5 text-sm space-y-1">
                                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Harga barang</dt><dd class="tabular-nums">{{ $rupiah($price) }}</dd></div>
                                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Ongkir</dt><dd id="ongkirText" class="tabular-nums">Pilih kurir dulu</dd></div>
                                <div class="flex justify-between border-t border-slate-200 dark:border-slate-700 pt-1 font-bold text-slate-900 dark:text-slate-100"><dt>Total</dt><dd id="totalText" class="tabular-nums">{{ $rupiah($price) }}</dd></div>
                            </dl>

                            {{-- Escrow: pembeli tidak dikenai biaya tambahan, komisi dipotong dari penjual --}}
                            <p class="rounded-lg bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 px-3 py-2.5 text-xs text-sky-900 dark:text-sky-200 leading-relaxed">
                                🔒 <span class="font-semibold">Pembayaran aman.</span> Uangmu ditahan thriftLO dulu dan baru diteruskan ke penjual setelah kamu konfirmasi barang diterima. Kalau tidak dikonfirmasi, dana diteruskan otomatis {{ config('thriftlo.escrow.auto_release_days') }} hari setelah barang dikirim.
                            </p>

                            @auth
                                <button type="submit" class="w-full h-11 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-semibold transition active:scale-[0.98] disabled:opacity-70 motion-reduce:transform-none">
                                    Checkout
                                </button>
                            @else
                                <a href="{{ route('login') }}" class="w-full h-11 inline-flex items-center justify-center rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-semibold">Masuk untuk checkout</a>
                            @endauth
                        </form>

                        <script>
                            (function () {
                                const price = {{ $price }};
                                const rupiah = n => 'Rp' + n.toLocaleString('id-ID');
                                const form = document.getElementById('pengiriman');

                                // Total = harga barang + ongkir kurir yang dipilih
                                function updateTotal() {
                                    const picked = form.querySelector('input[name="shipping_option"]:checked');
                                    const cost = picked ? parseInt(picked.dataset.cost, 10) : null;
                                    document.getElementById('ongkirText').textContent = cost === null ? 'Pilih kurir dulu' : rupiah(cost);
                                    document.getElementById('totalText').textContent = rupiah(price + (cost ?? 0));
                                }

                                // Kurir instan hanya untuk tujuan Dalam Batam: tampilkan/sembunyikan tanpa reload
                                const instantRow = form.querySelector('[data-instant-option]');
                                const instantOnlyNote = form.querySelector('[data-instant-only-note]');
                                function syncInstant() {
                                    if (!instantRow) return;
                                    const inBatam = form.querySelector('input[name="tujuan_pengiriman"]:checked')?.value === @js(\App\Http\Controllers\OrderController::TUJUAN_BATAM);
                                    const radio = instantRow.querySelector('input');
                                    instantRow.classList.toggle('hidden', !inBatam);
                                    instantRow.classList.toggle('flex', inBatam);
                                    radio.disabled = !inBatam;
                                    if (!inBatam) radio.checked = false;
                                    instantOnlyNote?.classList.toggle('hidden', inBatam);
                                }

                                form.addEventListener('change', () => { syncInstant(); updateTotal(); });
                                syncInstant();
                                form.addEventListener('submit', () => form.querySelector('button[type="submit"]')?.setAttribute('disabled', ''));
                                updateTotal();
                            })();
                        </script>
                    @elseif(!$canCod)
                        <div class="rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 p-4 text-sm text-amber-900 dark:text-amber-200">
                            Penjual belum mengatur opsi pengiriman untuk barang ini. Tanya penjual lewat chat, ya.
                        </div>
                    @endif

                    @if($bothMethods)
                        <script>
                            (function () {
                                // Tampilkan hanya bagian cara beli yang dipilih (tanpa JS keduanya tetap tampil)
                                const radios = document.querySelectorAll('input[name="buy_method"]');
                                function sync() {
                                    const picked = document.querySelector('input[name="buy_method"]:checked')?.value;
                                    document.querySelectorAll('[data-method]').forEach(el => { el.hidden = el.dataset.method !== picked; });
                                }
                                // Dari badge "Bisa Kirim" di katalog langsung ke pilihan Kirim
                                if (location.hash === '#pengiriman') {
                                    document.querySelector('input[name="buy_method"][value="ship"]').checked = true;
                                }
                                radios.forEach(r => r.addEventListener('change', sync));
                                sync();
                            })();
                        </script>
                    @endif
                @endif

                @if($product->description)
                    <div>
                        <h2 class="font-semibold text-slate-900 dark:text-slate-100">Deskripsi</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 whitespace-pre-line">{{ $product->description }}</p>
                    </div>
                @endif
                @if($product->hasVideoProof())
                    <section aria-labelledby="videoProofTitle">
                        <h2 id="videoProofTitle" class="font-semibold text-slate-900 dark:text-slate-100">🎥 Video Proof dari penjual</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Rekaman kondisi asli barang yang diunggah penjual.</p>
                        <video src="{{ $product->videoProofUrl() }}" controls preload="metadata" playsinline
                               class="mt-2 w-full max-h-96 rounded-xl bg-slate-900 border border-slate-200 dark:border-slate-700">
                            Browser kamu tidak bisa memutar video ini. <a href="{{ $product->videoProofUrl() }}" class="underline">Unduh videonya</a>.
                        </video>
                    </section>
                @elseif($product->video_proof)
                    {{-- Produk lama: video proof masih berupa link eksternal --}}
                    <a href="{{ $product->video_proof }}" target="_blank" rel="noopener" class="inline-block text-sm font-semibold text-sky-700 dark:text-sky-300 hover:underline">🎥 Lihat video kondisi barang</a>
                @endif

                <!-- Ulasan pembeli untuk penjual -->
                <section id="ulasan" aria-labelledby="ulasanTitle" class="scroll-mt-20">
                    <h2 id="ulasanTitle" class="font-semibold text-slate-900 dark:text-slate-100">Ulasan untuk {{ $seller->nama_toko ?: $seller->name }}</h2>
                    @if($sellerRating['count'] > 0)
                        <div class="mt-2 flex items-center gap-3">
                            <p class="text-3xl font-black text-slate-900 dark:text-slate-100 tabular-nums">{{ number_format($sellerRating['average'], 1, ',', '') }}</p>
                            <div>
                                @include('reviews.partials.stars', ['rating' => $sellerRating['average'], 'size' => 'text-lg'])
                                <p class="text-xs text-slate-500 dark:text-slate-400">dari {{ $sellerRating['count'] }} ulasan pembeli</p>
                            </div>
                        </div>
                        <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
                            @foreach($sellerReviews as $review)
                                <li class="px-3 py-2.5" data-review="{{ $review->id }}">
                                    <div class="flex items-center justify-between gap-2">
                                        @include('reviews.partials.stars', ['rating' => $review->rating, 'size' => 'text-sm'])
                                        <time datetime="{{ $review->created_at->toDateString() }}" class="text-xs text-slate-400">{{ $review->created_at->translatedFormat('d M Y') }}</time>
                                    </div>
                                    @if($review->comment)
                                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300 break-words">{{ $review->comment }}</p>
                                    @endif
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 truncate">
                                        {{ $review->buyerDisplayName() }} · {{ $review->product?->title ?? 'Barang sudah dihapus' }}
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Belum ada ulasan. Ulasan hanya bisa diberikan pembeli setelah transaksinya selesai.</p>
                    @endif
                </section>
            </div>
        </div>
    </main>

    @if($canCod && $isAvailable && !$isOwner && !$isAdminViewer)
        <x-booking-modal />
    @endif
</x-market-layout>
