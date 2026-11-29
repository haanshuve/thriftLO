{{--
    Nama merek sebagai wordmark bergaya (hanya tipografi, BUKAN logo resmi merek).
    Warna aksen dan gaya huruf dipilih dari id merek supaya tiap merek konsisten di semua halaman.
    Pakai: <x-brand-wordmark :brand="$brand" size="md" />
    - size : sm (admin/daftar) | md (kartu beranda) | lg (judul halaman merek)
--}}
@props(['brand', 'size' => 'md'])

@php
    $palettes = [
        'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 ring-emerald-100 dark:ring-emerald-900',
        'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 ring-sky-100 dark:ring-sky-900',
        'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 ring-rose-100 dark:ring-rose-900',
        'bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 ring-amber-100 dark:ring-amber-900',
        'bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300 ring-violet-100 dark:ring-violet-900',
        'bg-slate-900 text-white ring-slate-800',
        'bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 ring-teal-100 dark:ring-teal-900',
        'bg-orange-50 dark:bg-orange-950/40 text-orange-700 dark:text-orange-300 ring-orange-100 dark:ring-orange-900',
        'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 ring-indigo-100 dark:ring-indigo-900',
    ];
    $styles = [
        'font-black tracking-tight',
        'font-black italic tracking-tighter',
        'font-extrabold uppercase tracking-widest',
        'font-black uppercase tracking-tight',
        'font-extrabold italic',
    ];
    $id = (int) $brand->id;
    $palette = $palettes[$id % count($palettes)];
    $style = $styles[$id % count($styles)];
    $name = $brand->name;
    $long = mb_strlen($name) > 10;

    [$box, $text] = match ($size) {
        'sm'    => ['w-12 h-12 rounded-lg', $long ? 'text-[8px]' : 'text-[10px]'],
        'lg'    => ['w-20 h-20 sm:w-24 sm:h-24 rounded-2xl', $long ? 'text-sm' : 'text-lg sm:text-xl'],
        default => ['w-full aspect-[4/3] rounded-xl', $long ? 'text-sm sm:text-base' : 'text-lg sm:text-xl'],
    };
@endphp

<span {{ $attributes->merge(['class' => "shrink-0 flex items-center justify-center text-center px-2 ring-1 ring-inset {$box} {$palette}"]) }} aria-hidden="true">
    <span class="leading-none break-words line-clamp-2 {{ $style }} {{ $text }}">{{ $name }}</span>
</span>
