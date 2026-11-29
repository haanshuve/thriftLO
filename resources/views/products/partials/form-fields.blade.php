{{-- Field produk untuk form upload (modal dashboard) dan edit. Butuh: $product (null saat upload), $sellerInBatam --}}
@php
    $shippingRows = old('shipping_options', $product?->shipping_options ?? []);
    if (empty($shippingRows)) {
        $shippingRows = [['courier' => '', 'cost' => '']];
    }
    $inputBase = 'min-w-0 border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500';
    $input = 'w-full ' . $inputBase;
@endphp

<div>
    <label for="nama_barang" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama barang</label>
    <input type="text" id="nama_barang" name="nama_barang" value="{{ old('nama_barang', $product?->title) }}" maxlength="255" required placeholder="Contoh: Jaket denim Levi's ukuran L" class="{{ $input }}">
</div>

<div class="grid grid-cols-2 gap-3">
    <div>
        <label for="kategori" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori</label>
        <select id="kategori" name="kategori" required class="{{ $input }}">
            @foreach(\App\Models\Category::options() as $value => $cat)
                <option value="{{ $value }}" @selected(old('kategori', $product?->kategori) === $value)>{{ $cat['icon'] }} {{ $cat['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="mode_jual" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Mode jual</label>
        <select id="mode_jual" name="mode_jual" class="{{ $input }}">
            <option value="ecer" @selected(old('mode_jual', $product?->mode_jual ?? 'ecer') === 'ecer')>Eceran (satuan)</option>
            <option value="borongan" @selected(old('mode_jual', $product?->mode_jual) === 'borongan')>Borongan / paket</option>
        </select>
    </div>
</div>

@php
    // Merek aktif, plus merek lama produk ini kalau sudah dinonaktifkan admin
    $brandOptions = \App\Models\Brand::where(fn ($q) => $q->active()->orWhere('id', $product?->brand_id ?? 0))->ordered()->get(['id', 'name']);
    $otherBrand = \App\Http\Controllers\ProductController::OTHER_BRAND;
    $brandChoice = (string) old('brand_id', $product?->brand_id ?? ($product?->brand_other ? $otherBrand : ''));
    $brandError = $errors->product->first('brand_id') ?: $errors->product->first('brand_other');
@endphp
<div x-data="{ brand: @js($brandChoice) }">
    <label for="brand_id" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek <span class="font-normal text-slate-400">(opsional)</span></label>
    <select id="brand_id" name="brand_id" x-model="brand" class="{{ $input }}">
        <option value="" @selected($brandChoice === '')>Tanpa merek / tidak tahu</option>
        @foreach($brandOptions as $brandOption)
            <option value="{{ $brandOption->id }}" @selected($brandChoice === (string) $brandOption->id)>{{ $brandOption->name }}</option>
        @endforeach
        <option value="{{ $otherBrand }}" @selected($brandChoice === $otherBrand)>Merek lain…</option>
    </select>
    <div x-show="brand === @js($otherBrand)" class="mt-2" @if($brandChoice !== $otherBrand) style="display: none" @endif>
        <label for="brand_other" class="sr-only">Nama merek lain</label>
        <input type="text" id="brand_other" name="brand_other" value="{{ old('brand_other', $product?->brand_other) }}" maxlength="60"
               placeholder="Tulis nama mereknya, mis. Kickers" class="{{ $input }}">
    </div>
    @if($brandError)
        <p class="mt-1 text-sm text-rose-600 dark:text-rose-400" role="alert">{{ $brandError }}</p>
    @else
        <p class="text-xs text-slate-400 mt-1">Isi sesuai label asli barang. Pembeli bisa mencari barang berdasarkan merek.</p>
    @endif
</div>

<div class="grid grid-cols-2 gap-3">
    <div>
        <label for="harga" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Harga (Rp)</label>
        <input type="number" id="harga" name="harga" value="{{ old('harga', $product ? (int) $product->price : null) }}" min="0" step="500" inputmode="numeric" required placeholder="150000" class="{{ $input }}">
    </div>
    <div>
        <label for="grade" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Kondisi</label>
        <select id="grade" name="grade" class="{{ $input }}">
            @foreach(config('thriftlo.grades') as $grade)
                <option value="{{ $grade }}" @selected(old('grade', $product?->grade) === $grade)>{{ $grade }}</option>
            @endforeach
        </select>
    </div>
</div>

@php
    $maxImages = \App\Models\Product::MAX_IMAGES;
    $maxImageMb = \App\Models\Product::MAX_IMAGE_KB / 1024;
    // Foto yang sudah ada: kunci hapus_foto[] + url. Produk lama tanpa baris galeri memakai kunci khusus.
    $currentImages = [];
    if ($product) {
        $currentImages = $product->images->isNotEmpty()
            ? $product->images->map(fn ($image) => ['key' => (string) $image->id, 'url' => $image->url()])->all()
            : array_map(fn ($url) => ['key' => \App\Http\Controllers\ProductController::LEGACY_IMAGE_KEY, 'url' => $url], $product->galleryUrls());
    }
    // Centang dipertahankan saat form dibuka ulang karena gagal validasi
    $markedForRemoval = array_map('strval', (array) old('hapus_foto', []));
    $keptKeys = array_values(array_filter(array_column($currentImages, 'key'), fn ($key) => !in_array($key, $markedForRemoval, true)));
    $mainKey = $keptKeys[0] ?? null;
    $imagesError = $errors->product->first('images') ?: ($errors->product->first('images.*') ?: $errors->product->first('hapus_foto'));
@endphp
<div class="min-w-0">
    <div class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5 mb-1">
        <label for="images" class="block text-sm font-semibold text-slate-700 dark:text-slate-300">
            Foto produk <span class="font-normal text-slate-400">(1–{{ $maxImages }} foto)</span>
        </label>
        <p id="images_quota" class="min-w-0 text-xs font-semibold text-slate-500 dark:text-slate-400 tabular-nums" aria-live="polite">{{ count($keptKeys) }} dari {{ $maxImages }} foto</p>
    </div>
    @if($currentImages)
        <ul class="mb-2 grid grid-cols-3 sm:grid-cols-5 gap-2" aria-label="Foto saat ini">
            @foreach($currentImages as $i => $image)
                @php $marked = in_array($image['key'], $markedForRemoval, true); @endphp
                <li class="space-y-1" data-existing-photo>
                    <div class="relative">
                        <img src="{{ $image['url'] }}" alt="Foto {{ $i + 1 }}" data-photo-thumb
                             class="w-full aspect-square rounded-lg object-cover border border-slate-200 dark:border-slate-700 {{ $marked ? 'opacity-40 grayscale' : '' }}">
                        <span data-main-badge class="absolute bottom-0 inset-x-0 rounded-b-lg bg-emerald-600/90 text-[10px] font-semibold text-white text-center {{ $image['key'] === $mainKey ? '' : 'hidden' }}">Utama</span>
                    </div>
                    <label class="flex items-center justify-center gap-1 rounded-md border border-slate-200 dark:border-slate-700 py-1 text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer">
                        <input type="checkbox" name="hapus_foto[]" value="{{ $image['key'] }}" data-remove-photo @checked($marked)
                               class="rounded border-slate-300 dark:border-slate-600 text-rose-600 dark:text-rose-400 focus:ring-rose-500">
                        Hapus<span class="sr-only"> foto {{ $i + 1 }}</span>
                    </label>
                </li>
            @endforeach
        </ul>
    @endif
    <input type="file" id="images" name="images[]" multiple accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
           data-max-files="{{ $maxImages }}" data-max-bytes="{{ \App\Models\Product::MAX_IMAGE_KB * 1024 }}" @unless($product) required @endunless
           aria-describedby="images_hint images_quota images_status images_error"
           class="block w-full min-w-0 max-w-full text-sm text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 dark:file:bg-emerald-950/40 file:text-emerald-700 dark:file:text-emerald-300 hover:file:bg-emerald-100 dark:hover:file:bg-emerald-900/40">
    <p id="images_hint" class="text-xs text-slate-400 mt-1 break-words">
        JPG, PNG, atau WEBP, maksimal {{ $maxImageMb }}MB per foto. Foto besar otomatis diperkecil sebelum diunggah.
        @if($product)
            Foto baru ditambahkan di belakang foto yang ada. Centang "Hapus" untuk membuang foto; foto pertama yang tersisa jadi foto utama.
        @else
            Foto pertama yang dipilih jadi foto utama di katalog.
        @endif
    </p>
    <p id="images_status" class="text-xs font-medium text-emerald-700 dark:text-emerald-300 mt-1 break-words hidden" role="status" aria-live="polite"></p>
    <p id="images_error" class="text-xs font-semibold text-rose-600 dark:text-rose-400 mt-1 break-words {{ $imagesError ? '' : 'hidden' }}" role="alert">{{ $imagesError }}</p>
</div>

<script>
    // Cek jumlah total (foto lama yang tidak dihapus + foto baru), format, dan ukuran foto sebelum dikirim
    (function () {
        const input = document.getElementById('images');
        const error = document.getElementById('images_error');
        const quota = document.getElementById('images_quota');
        const existing = Array.from(document.querySelectorAll('[data-existing-photo]'));
        const allowed = ['jpg', 'jpeg', 'png', 'webp'];
        const maxFiles = Number(input.dataset.maxFiles);
        const maxBytes = Number(input.dataset.maxBytes);

        // Redupkan foto yang dicentang dan pindahkan label "Utama" ke foto pertama yang tersisa
        function keptCount() {
            let kept = 0;
            existing.forEach(function (item) {
                const removed = item.querySelector('[data-remove-photo]').checked;
                const thumb = item.querySelector('[data-photo-thumb]');
                thumb.classList.toggle('opacity-40', removed);
                thumb.classList.toggle('grayscale', removed);
                item.querySelector('[data-main-badge]').classList.toggle('hidden', removed || kept > 0);
                if (!removed) kept++;
            });
            return kept;
        }

        function check() {
            const files = Array.from(input.files);
            const kept = keptCount();
            const total = kept + files.length;
            quota.textContent = total + ' dari ' + maxFiles + ' foto';
            quota.classList.toggle('text-rose-600', total > maxFiles);
            quota.classList.toggle('dark:text-rose-400', total > maxFiles);
            quota.classList.toggle('text-slate-500', total <= maxFiles);
            quota.classList.toggle('dark:text-slate-400', total <= maxFiles);

            let message = '';
            if (total > maxFiles) {
                message = existing.length
                    ? 'Total foto maksimal ' + maxFiles + ' per produk. Masih ada ' + kept + ' foto, jadi kamu hanya bisa menambah ' + Math.max(0, maxFiles - kept) + ' foto lagi (kamu memilih ' + files.length + ').'
                    : 'Maksimal ' + maxFiles + ' foto per produk. Kamu memilih ' + files.length + ' foto.';
            } else if (existing.length && total === 0) {
                message = 'Produk harus punya minimal 1 foto. Unggah foto baru kalau ingin menghapus semua foto lama.';
            } else {
                for (const file of files) {
                    const ext = file.name.split('.').pop().toLowerCase();
                    if (!allowed.includes(ext)) {
                        message = '"' + file.name + '" bukan JPG, PNG, atau WEBP.';
                        break;
                    }
                    // Selama diperkecil ukuran akhirnya belum diketahui; dicek lagi setelah selesai
                    if (!resizing && file.size > maxBytes) {
                        message = '"' + file.name + '" berukuran ' + (file.size / 1048576).toFixed(1) + 'MB, maksimal {{ $maxImageMb }}MB per foto.';
                        break;
                    }
                }
            }
            input.setCustomValidity(message);
            error.textContent = message;
            error.classList.toggle('hidden', message === '');
            return message === '';
        }

        // Pengecilan foto di browser: sisi terpanjang maks. 1600px, JPEG kualitas 0,82.
        // Hanya untuk foto > 1MB atau > 1600px. Gagal/tidak didukung → file asli dipakai (tetap divalidasi 5MB).
        const RESIZE_MAX_SIDE = 1600;
        const RESIZE_MIN_BYTES = 1024 * 1024;
        const RESIZE_QUALITY = 0.82;
        const status = document.getElementById('images_status');
        let resizing = false;
        let resizeRun = 0;

        const canResize = typeof HTMLCanvasElement !== 'undefined'
            && typeof HTMLCanvasElement.prototype.toBlob === 'function'
            && typeof DataTransfer === 'function';

        // Gambar dibaca dengan orientasi EXIF diterapkan, supaya foto HP yang diputar tetap tegak
        function decode(file) {
            if (typeof createImageBitmap === 'function') {
                return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return decodeWithImg(file); });
            }
            return decodeWithImg(file);
        }

        function decodeWithImg(file) {
            return new Promise(function (resolve, reject) {
                const url = URL.createObjectURL(file);
                const img = new Image();
                img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
                img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
                img.src = url;
            });
        }

        async function shrink(file) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
            const source = await decode(file);
            const width = source.naturalWidth || source.width;
            const height = source.naturalHeight || source.height;
            const longest = Math.max(width, height);
            if (!width || !height || (file.size <= RESIZE_MIN_BYTES && longest <= RESIZE_MAX_SIDE)) {
                if (source.close) source.close();
                return file;
            }

            const scale = Math.min(1, RESIZE_MAX_SIDE / longest);
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff'; // PNG/WEBP transparan jadi latar putih, bukan hitam
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
            if (source.close) source.close();

            const blob = await new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', RESIZE_QUALITY); });
            // Hasil tidak lebih kecil dan dimensi sudah sesuai: tidak ada untungnya, pakai yang asli
            if (!blob || (blob.size >= file.size && scale === 1)) return file;
            const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
            return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified });
        }

        function setBusy(busy) {
            resizing = busy;
            status.textContent = busy ? 'Memperkecil foto...' : '';
            status.classList.toggle('hidden', !busy);
            // Dicari saat dipakai: tombol submit dirender setelah partial ini
            input.form.querySelectorAll('[type=submit]').forEach(function (button) {
                // Hanya buka tombol yang dikunci di sini, bukan yang dikunci saat form dikirim
                if (busy && !button.disabled) {
                    button.disabled = true;
                    button.dataset.resizeLock = '1';
                } else if (!busy && button.dataset.resizeLock) {
                    button.disabled = false;
                    delete button.dataset.resizeLock;
                }
            });
        }

        async function onFilesChosen() {
            const files = Array.from(input.files);
            const run = ++resizeRun;
            if (!canResize || files.length === 0) return;

            setBusy(true);
            try {
                const results = [];
                for (const file of files) {
                    try {
                        results.push(await shrink(file));
                    } catch (e) {
                        results.push(file); // gagal diperkecil: kirim file asli
                    }
                }
                // Pilihan foto sudah berganti selama diproses: abaikan hasil lama
                if (run !== resizeRun) return;
                if (results.some(function (file, i) { return file !== files[i]; })) {
                    const transfer = new DataTransfer();
                    results.forEach(function (file) { transfer.items.add(file); });
                    input.files = transfer.files;
                }
            } catch (e) {
                // DataTransfer gagal: file asli tetap di input
            } finally {
                if (run === resizeRun) {
                    setBusy(false);
                    check();
                }
            }
        }

        input.addEventListener('change', function () {
            onFilesChosen(); // menyalakan status "Memperkecil foto..." secara sinkron sebelum check()
            check();
        });
        existing.forEach(function (item) {
            item.querySelector('[data-remove-photo]').addEventListener('change', check);
        });
        input.form.addEventListener('submit', function (e) {
            if (resizing || !check()) {
                e.preventDefault();
                input.focus();
            }
        });
    })();
</script>

@php
    $videoMaxMb = (int) config('thriftlo.video_proof.max_mb');
    $hasVideo = (bool) $product?->hasVideoProof();
    $videoError = $errors->product->first('video_proof');
@endphp
<div>
    <label for="video_proof" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">
        🎥 Video Proof
        @if($hasVideo)
            <span class="font-normal text-slate-400">(kosongkan kalau tidak diganti)</span>
        @elseif($product)
            <span class="font-normal text-slate-400">(sangat disarankan)</span>
        @else
            <span class="font-normal text-rose-600 dark:text-rose-400">(wajib)</span>
        @endif
    </label>
    @if($hasVideo)
        <video src="{{ $product->videoProofUrl() }}" controls preload="metadata" class="mb-2 w-full max-h-48 rounded-lg bg-slate-900"></video>
    @endif
    <input type="file" id="video_proof" name="video_proof" accept="video/mp4,video/quicktime,video/webm,.mp4,.mov,.webm"
           data-max-bytes="{{ $videoMaxMb * 1024 * 1024 }}" @unless($product) required @endunless
           aria-describedby="video_proof_hint video_proof_error"
           class="block w-full min-w-0 max-w-full text-sm text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-emerald-50 dark:file:bg-emerald-950/40 file:text-emerald-700 dark:file:text-emerald-300 hover:file:bg-emerald-100 dark:hover:file:bg-emerald-900/40">
    <p id="video_proof_hint" class="text-xs text-slate-500 dark:text-slate-400 mt-1 break-words">
        Rekam video singkat (maks. 60 detik) yang menunjukkan kondisi asli barang. MP4, MOV, atau WEBM, maksimal {{ $videoMaxMb }}MB.
    </p>
    <p id="video_proof_error" class="text-xs font-semibold text-rose-600 dark:text-rose-400 mt-1 break-words {{ $videoError ? '' : 'hidden' }}" role="alert">{{ $videoError }}</p>
</div>

<script>
    // Tolak video yang terlalu besar/format salah sebelum dikirim, supaya penjual tidak menunggu upload yang pasti gagal
    (function () {
        const input = document.getElementById('video_proof');
        const error = document.getElementById('video_proof_error');
        const allowed = ['mp4', 'mov', 'webm'];

        function check() {
            const file = input.files[0];
            let message = '';
            if (file) {
                const ext = file.name.split('.').pop().toLowerCase();
                if (!allowed.includes(ext)) {
                    message = 'Video Proof harus berformat MP4, MOV, atau WEBM.';
                } else if (file.size > Number(input.dataset.maxBytes)) {
                    message = 'Ukuran Video Proof ' + (file.size / 1048576).toFixed(1) + 'MB, maksimal {{ $videoMaxMb }}MB. Rekam lebih singkat (maks. 60 detik) atau kecilkan resolusinya.';
                }
            }
            input.setCustomValidity(message);
            error.textContent = message;
            error.classList.toggle('hidden', message === '');
            return message === '';
        }

        input.addEventListener('change', check);
        input.form.addEventListener('submit', function (e) {
            if (!check()) {
                e.preventDefault();
                input.focus();
            }
        });
    })();
</script>

<div>
    <label for="deskripsi" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi <span class="font-normal text-slate-400">(opsional)</span></label>
    <textarea id="deskripsi" name="deskripsi" rows="3" maxlength="2000" placeholder="Ukuran, minus, kelengkapan, dan alasan dijual..." class="{{ $input }}">{{ old('deskripsi', $product?->description) }}</textarea>
</div>

<!-- Opsi pengiriman -->
<fieldset class="min-w-0 rounded-lg border border-slate-200 dark:border-slate-700 p-3">
    <legend class="px-1 text-sm font-semibold text-slate-700 dark:text-slate-300">
        Opsi pengiriman
        <span class="font-normal {{ $sellerInBatam ? 'text-slate-400' : 'text-rose-600 dark:text-rose-400' }}">{{ $sellerInBatam ? '(opsional)' : '(wajib, minimal 1)' }}</span>
    </legend>
    <p class="text-xs text-slate-500 dark:text-slate-400 mb-2 break-words">
        {{ $sellerInBatam
            ? 'Lapakmu di Batam, jadi pembeli bisa COD. Tambahkan pengiriman kalau mau melayani pembeli dari luar Batam.'
            : 'Lapakmu di luar Batam, jadi pembeli tidak bisa COD dan hanya bisa membeli lewat pengiriman.' }}
    </p>

    <div id="shippingRows" class="space-y-2">
        @foreach(array_values($shippingRows) as $i => $row)
            <div class="shipping-row flex min-w-0 gap-2">
                <input type="text" name="shipping_options[{{ $i }}][courier]" value="{{ $row['courier'] ?? '' }}" maxlength="60" placeholder="Kurir, mis. JNE Reguler" aria-label="Nama kurir" class="flex-1 {{ $input }}">
                <input type="number" name="shipping_options[{{ $i }}][cost]" value="{{ $row['cost'] ?? '' }}" min="0" step="500" inputmode="numeric" placeholder="Ongkir (Rp)" aria-label="Ongkir (Rp)" class="w-24 sm:w-32 shrink-0 {{ $inputBase }}">
                <button type="button" onclick="removeShippingRow(this)" class="shrink-0 w-9 rounded-lg text-slate-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:text-rose-600 dark:hover:text-rose-400 text-lg" aria-label="Hapus opsi pengiriman">&times;</button>
            </div>
        @endforeach
    </div>
    <button type="button" onclick="addShippingRow()" class="mt-2 max-w-full text-left text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:underline">+ Tambah opsi pengiriman</button>

    @if($sellerInBatam)
        {{-- Kurir instan muncul otomatis di checkout untuk tujuan Dalam Batam kalau tarifnya diisi --}}
        @php $instantError = $errors->product->first('ongkir_instan'); @endphp
        <div class="mt-3 border-t border-slate-200 dark:border-slate-700 pt-3">
            <label for="ongkir_instan" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Tarif kurir instan dalam Batam (Rp) <span class="font-normal text-slate-400">(opsional)</span>
            </label>
            <input type="number" id="ongkir_instan" name="ongkir_instan" value="{{ old('ongkir_instan', $product?->ongkir_instan) }}"
                   min="0" max="10000000" step="500" inputmode="numeric" placeholder="Contoh: 15000"
                   aria-describedby="ongkir_instan_hint" class="{{ $input }}">
            <p id="ongkir_instan_hint" class="text-xs text-slate-500 dark:text-slate-400 mt-1 break-words">
                Isi kalau kamu mau mengirim lewat GoSend, Grab Express, Lalamove, dll. Opsi "Kurir instan (dalam kota)" otomatis tampil di checkout untuk pembeli dengan tujuan Dalam Batam. Kosongkan kalau tidak melayani.
            </p>
            @if($instantError)
                <p class="text-xs font-semibold text-rose-600 dark:text-rose-400 mt-1 break-words" role="alert">{{ $instantError }}</p>
            @endif
        </div>
    @endif
</fieldset>

<template id="shippingRowTemplate">
    <div class="shipping-row flex min-w-0 gap-2">
        <input type="text" name="shipping_options[__INDEX__][courier]" maxlength="60" placeholder="Kurir, mis. J&T Ekonomi" aria-label="Nama kurir" class="flex-1 {{ $input }}">
        <input type="number" name="shipping_options[__INDEX__][cost]" min="0" step="500" inputmode="numeric" placeholder="Ongkir (Rp)" aria-label="Ongkir (Rp)" class="w-24 sm:w-32 shrink-0 {{ $inputBase }}">
        <button type="button" onclick="removeShippingRow(this)" class="shrink-0 w-9 rounded-lg text-slate-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:text-rose-600 dark:hover:text-rose-400 text-lg" aria-label="Hapus opsi pengiriman">&times;</button>
    </div>
</template>

<script>
    let shippingRowIndex = {{ count($shippingRows) }};

    function addShippingRow() {
        const html = document.getElementById('shippingRowTemplate').innerHTML.replaceAll('__INDEX__', shippingRowIndex++);
        document.getElementById('shippingRows').insertAdjacentHTML('beforeend', html);
        document.querySelector('#shippingRows .shipping-row:last-child input').focus();
    }

    function removeShippingRow(button) {
        button.closest('.shipping-row').remove();
        // Selalu sisakan satu baris kosong supaya form tetap bisa diisi
        if (!document.querySelector('#shippingRows .shipping-row')) addShippingRow();
    }
</script>
