<x-market-layout title="Profil">

    @php
        $roleLabel = match ($user->role) {
            'penjual' => 'Penjual',
            'admin'   => 'Admin',
            default   => 'Pembeli',
        };
        $menu = array_filter([
            $user->role === 'penjual' ? ['Toko Saya', route('dashboard'), '🏬'] : null,
            $user->role === 'pembeli' ? ['Tiket Saya', route('bookings.index'), '🎟️'] : null,
            $user->role === 'admin' ? ['Panel Admin', route('admin.dashboard'), '🛡️'] : null,
            ['Chat', route('chat.index'), '💬'],
            ['Request Barang', route('requests.index'), '🔎'],
        ]);
    @endphp

    <main class="max-w-2xl mx-auto px-4 sm:px-6 py-4 sm:py-6 space-y-4">

        <!-- Ringkasan akun -->
        <section class="flex items-center gap-4">
            <x-avatar :user="$user" size="2xl" />
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100 truncate">{{ $user->name }}</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 truncate">{{ $user->email }}</p>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">{{ $roleLabel }}</span>
                    @if($user->role === 'penjual')
                        @if($user->seller_status === 'verified')
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">✓ Terverifikasi</span>
                        @elseif($user->seller_status === 'rejected')
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800">Verifikasi ditolak</span>
                        @else
                            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">⏳ Menunggu verifikasi</span>
                        @endif
                    @endif
                    @if($user->google_id)
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">Terhubung dengan Google</span>
                    @endif
                </div>
            </div>
        </section>

        <!-- Langganan penjual -->
        @if($user->role === 'penjual' && $user->seller_status === 'verified')
            <a href="{{ route('subscription.show') }}" class="flex items-center gap-3 rounded-xl border px-4 py-3 hover:shadow-sm transition {{ $user->hasActiveSubscription() ? 'border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/40' : 'border-slate-200 dark:border-slate-700' }}">
                <span class="text-2xl" aria-hidden="true">{{ $user->hasActiveSubscription() ? '⭐' : '📦' }}</span>
                <div class="flex-1 min-w-0 text-sm">
                    @if($user->hasActiveSubscription())
                        <p class="font-semibold text-slate-900 dark:text-slate-100">Langganan Unlimited · sisa {{ $user->subscriptionDaysLeft() }} hari</p>
                        <p class="text-slate-600 dark:text-slate-400">Aktif sampai {{ $user->subscription_expires_at->locale('id')->translatedFormat('j F Y, H:i') }} WIB</p>
                    @else
                        <p class="font-semibold text-slate-900 dark:text-slate-100">Paket Gratis · maks. {{ config('thriftlo.subscription.free_product_limit') }} produk aktif</p>
                        <p class="text-slate-500 dark:text-slate-400">Upgrade ke Unlimited Rp5.000/bulan</p>
                    @endif
                </div>
                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
        @endif

        <!-- Menu pintas -->
        <nav class="rounded-xl border border-slate-200 dark:border-slate-700 divide-y divide-slate-100 dark:divide-slate-800" aria-label="Menu akun">
            @foreach($menu as [$label, $url, $icon])
                <a href="{{ $url }}" class="flex items-center gap-3 px-4 py-3 text-sm font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <span class="w-6 text-center" aria-hidden="true">{{ $icon }}</span>
                    <span class="flex-1">{{ $label }}</span>
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            @endforeach
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full flex items-center gap-3 px-4 py-3 text-sm font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-left">
                    <span class="w-6 text-center" aria-hidden="true">🚪</span>
                    <span class="flex-1">Keluar</span>
                </button>
            </form>
        </nav>

        <section id="foto-profil" class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 sm:p-6">
            @include('profile.partials.update-avatar-form')
        </section>

        <section class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 sm:p-6">
            @include('profile.partials.update-profile-information-form')
        </section>

        @if($user->role === 'penjual')
            <section id="titik-cod" class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 sm:p-6 scroll-mt-20">
                @include('profile.partials.update-cod-point-form')
            </section>
        @endif

        <section class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 sm:p-6">
            @include('profile.partials.update-password-form')
        </section>

        <section class="rounded-xl border border-rose-200 dark:border-rose-800 p-4 sm:p-6">
            @include('profile.partials.delete-user-form')
        </section>
    </main>
</x-market-layout>
