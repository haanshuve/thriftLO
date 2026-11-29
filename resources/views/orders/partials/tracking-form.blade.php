{{-- Form kurir + nomor resi pesanan Kirim. Butuh: $order, $action, $submitLabel, $suffix (pembeda id: ship/edit) --}}
@php
    $bag = $errors->getBag('order' . $order->id);
    // old() hanya dipakai untuk pesanan yang barusan gagal divalidasi, bukan pesanan lain di halaman yang sama
    // Pembeli memilih kurir instan saat checkout: langsung terpilih di form "Tandai dikirim"
    $defaultKurir = $order->kurir ?? ($order->buyerChoseInstant() && $order->allowsInstantCourier() ? \App\Models\Order::KURIR_INSTAN : null);
    $kurirValue = (string) ($bag->any() ? old('kurir') : $defaultKurir);
    $resiValue = $bag->any() ? old('nomor_resi') : $order->nomor_resi;
    $layananValue = (string) ($bag->any() ? old('layanan_instan') : $order->layanan_instan);
    $tautanValue = $bag->any() ? old('tautan_lacak') : $order->tautan_lacak;
    $instant = \App\Models\Order::KURIR_INSTAN;
    $kurirOptions = $order->kurirOptions();
    $idPrefix = 'order' . $order->id . '_' . $suffix;
    $field = 'w-full min-w-0 border-slate-300 dark:border-slate-600 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500';
@endphp
<form action="{{ $action }}" method="POST" class="mt-2 space-y-2" x-data="{ kurir: @js($kurirValue) }">
    @csrf
    @method('PATCH')
    <div class="grid grid-cols-1 sm:grid-cols-[12rem_minmax(0,1fr)] gap-2">
        <div class="min-w-0">
            <label for="{{ $idPrefix }}_kurir" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-0.5">Kurir</label>
            <select id="{{ $idPrefix }}_kurir" name="kurir" required x-model="kurir" class="{{ $field }}">
                <option value="" disabled @selected($kurirValue === '')>Pilih kurir</option>
                @foreach($kurirOptions as $value => $label)
                    <option value="{{ $value }}" @selected($kurirValue === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0">
            <label for="{{ $idPrefix }}_resi" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-0.5">
                Nomor resi <span class="font-normal text-slate-400" x-show="kurir === @js($instant)" @if($kurirValue !== $instant) style="display: none" @endif>(opsional)</span>
            </label>
            <input type="text" id="{{ $idPrefix }}_resi" name="nomor_resi" value="{{ $resiValue }}"
                   @if($kurirValue !== $instant) required @endif x-bind:required="kurir !== @js($instant)"
                   minlength="6" maxlength="30" pattern="[A-Za-z0-9]{6,30}" title="6-30 huruf dan angka, tanpa spasi"
                   autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Contoh: JP1234567890"
                   class="{{ $field }} uppercase font-mono">
        </div>
    </div>

    @if(isset($kurirOptions[$instant]))
        {{-- Kurir instan dalam Batam: wajib pilih layanan, tautan lacak opsional. Nomor telepon driver tidak diminta. --}}
        <div class="grid grid-cols-1 sm:grid-cols-[12rem_minmax(0,1fr)] gap-2" x-show="kurir === @js($instant)" @if($kurirValue !== $instant) style="display: none" @endif>
            <div class="min-w-0">
                <label for="{{ $idPrefix }}_layanan" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-0.5">Layanan</label>
                <select id="{{ $idPrefix }}_layanan" name="layanan_instan" @if($kurirValue === $instant) required @endif x-bind:required="kurir === @js($instant)" class="{{ $field }}">
                    <option value="" disabled @selected($layananValue === '')>Pilih layanan</option>
                    @foreach(\App\Models\Order::layananInstanOptions() as $value => $label)
                        <option value="{{ $value }}" @selected($layananValue === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label for="{{ $idPrefix }}_tautan" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-0.5">Tautan lacak <span class="font-normal text-slate-400">(opsional)</span></label>
                <input type="url" id="{{ $idPrefix }}_tautan" name="tautan_lacak" value="{{ $tautanValue }}" maxlength="255"
                       inputmode="url" autocomplete="off" spellcheck="false" placeholder="https://..."
                       class="{{ $field }}">
            </div>
            <p class="sm:col-span-2 text-[11px] text-slate-500 dark:text-slate-400 break-words">Tempel tautan "bagikan perjalanan" dari aplikasi kurir kalau ada. Jangan tulis nomor telepon driver.</p>
        </div>
    @endif

    @if($bag->any())
        <ul class="text-xs font-semibold text-rose-600 dark:text-rose-400 break-words space-y-0.5" role="alert">
            @foreach($bag->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif
    <button type="submit" class="w-full sm:w-auto h-9 px-4 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">{{ $submitLabel }}</button>
</form>
