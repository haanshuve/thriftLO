{{-- Form kurir + nomor resi pesanan Kirim. Butuh: $order, $action, $submitLabel, $suffix (pembeda id: ship/edit) --}}
@php
    $bag = $errors->getBag('order' . $order->id);
    // old() hanya dipakai untuk pesanan yang barusan gagal divalidasi, bukan pesanan lain di halaman yang sama
    $kurirValue = $bag->any() ? old('kurir') : $order->kurir;
    $resiValue = $bag->any() ? old('nomor_resi') : $order->nomor_resi;
    $idPrefix = 'order' . $order->id . '_' . $suffix;
    $field = 'w-full min-w-0 border-slate-300 rounded-lg text-sm focus:border-emerald-500 focus:ring-emerald-500';
@endphp
<form action="{{ $action }}" method="POST" class="mt-2 space-y-2">
    @csrf
    @method('PATCH')
    <div class="grid grid-cols-1 sm:grid-cols-[10rem_minmax(0,1fr)] gap-2">
        <div class="min-w-0">
            <label for="{{ $idPrefix }}_kurir" class="block text-xs font-semibold text-slate-700 mb-0.5">Kurir</label>
            <select id="{{ $idPrefix }}_kurir" name="kurir" required class="{{ $field }}">
                <option value="" disabled @selected(!$kurirValue)>Pilih kurir</option>
                @foreach(\App\Models\Order::kurirOptions() as $value => $label)
                    <option value="{{ $value }}" @selected($kurirValue === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0">
            <label for="{{ $idPrefix }}_resi" class="block text-xs font-semibold text-slate-700 mb-0.5">Nomor resi</label>
            <input type="text" id="{{ $idPrefix }}_resi" name="nomor_resi" value="{{ $resiValue }}" required
                   minlength="6" maxlength="30" pattern="[A-Za-z0-9]{6,30}" title="6-30 huruf dan angka, tanpa spasi"
                   autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Contoh: JP1234567890"
                   class="{{ $field }} uppercase font-mono">
        </div>
    </div>
    @if($bag->any())
        <ul class="text-xs font-semibold text-rose-600 break-words space-y-0.5" role="alert">
            @foreach($bag->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif
    <button type="submit" class="w-full sm:w-auto h-9 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold">{{ $submitLabel }}</button>
</form>
