{{-- Tombol mode terang/gelap. Logikanya di partials/theme-init (tanpa Alpine, jadi jalan di semua layout). --}}
<button type="button" data-theme-toggle aria-pressed="false" aria-label="Ganti mode terang/gelap" title="Mode gelap"
        {{ $attributes->merge(['class' => 'p-1.5 sm:p-2 rounded-lg text-slate-600 hover:bg-slate-100 hover:text-emerald-700 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-emerald-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500']) }}>
    {{-- Bulan saat terang (ajakan ke gelap), matahari saat gelap --}}
    <svg class="w-6 h-6 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11Z"/></svg>
    <svg class="w-6 h-6 hidden dark:block" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
</button>
