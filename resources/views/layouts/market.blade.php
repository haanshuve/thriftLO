<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        {{-- Lencana chat diperbarui tiap 15 dtk (resources/js/chat.js, registerChatUnread) --}}
        <meta name="chat-unread-url" content="{{ route('chat.unreadCount') }}" data-count="{{ $unreadCount }}">
    @endauth
    <title>{{ $title ? $title . ' - thriftLO' : 'thriftLO - Smart Preloved & Thrifting Hub Batam' }}</title>
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-slate-800 dark:bg-slate-950 dark:text-slate-200 font-sans antialiased sm:pb-0 selection:bg-emerald-500 selection:text-white {{ $mobileBottomNav ? 'pb-20' : '' }} {{ $fullHeight ? 'h-[100dvh] flex flex-col overflow-hidden' : '' }}">

    @php
        $onTransaksi = request()->routeIs('dashboard', 'bookings.index', 'admin.*');
        $role = auth()->user()?->role;
        $transaksiLabel = match ($role) {
            'penjual' => 'Toko Saya',
            'admin'   => 'Panel Admin',
            default   => 'Transaksi',
        };
        $transaksiShortLabel = match ($role) {
            'penjual' => 'Toko',
            'admin'   => 'Admin',
            default   => 'Transaksi',
        };
        $onHome = request()->routeIs('home');
    @endphp

    <!-- Header / Navbar -->
    <header class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 sticky top-0 z-40 shrink-0"
            x-data="{ drawer: false }" @keydown.escape.window="drawer = false">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3 flex items-center gap-2 sm:gap-6">

            @if($categoryMenu)
                <!-- Menu kategori (ponsel/tablet) -->
                <button type="button" @click="drawer = true; $nextTick(() => $refs.drawerClose.focus())"
                        class="lg:hidden -ml-1.5 p-1.5 sm:p-2 rounded-lg text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-emerald-700 dark:hover:text-emerald-300"
                        aria-label="Menu kategori" aria-haspopup="true" aria-expanded="false" :aria-expanded="drawer.toString()" aria-controls="category-drawer">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            @endif

            <!-- Logo -->
            <a href="{{ route('home') }}" class="flex items-center gap-2 shrink-0">
                <img src="{{ asset('images/logo.jpeg.jpeg') }}" alt="Logo thriftLO" class="w-8 h-8 sm:w-9 sm:h-9 rounded-lg object-cover border border-slate-200 dark:border-slate-700">
                <span class="hidden sm:flex flex-col leading-none">
                    <span class="text-lg font-black tracking-tight text-emerald-700 dark:text-emerald-300">thriftLO</span>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Batam</span>
                </span>
            </a>

            <!-- Search (selalu mencari di katalog) -->
            <form action="{{ route('home') }}" method="GET" class="flex-1 min-w-[8.5rem] relative" role="search">
                @if($onHome && $activeKategori !== 'all')
                    <input type="hidden" name="kategori" value="{{ $activeKategori }}">
                @endif
                @if($onHome && request()->filled('merek'))
                    <input type="hidden" name="merek" value="{{ request('merek') }}">
                @endif
                <label for="search" class="sr-only">Cari barang preloved</label>
                <svg class="absolute left-2.5 sm:left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" id="search" name="search" value="{{ $onHome ? request('search') : '' }}" placeholder="Cari barang..."
                       {{-- Placeholder pendek di HP supaya tidak terpotong; contoh lengkap di layar lebar --}}
                       x-data x-bind:placeholder="window.matchMedia('(min-width: 640px)').matches ? 'Cari jaket, sepatu, kamera...' : 'Cari barang...'"
                       class="w-full bg-slate-100 dark:bg-slate-800 border border-transparent rounded-lg pl-8 sm:pl-9 pr-2 sm:pr-3 py-2 text-sm placeholder-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:border-emerald-500 focus:ring-emerald-500">
            </form>

            <!-- Aksi kanan -->
            <nav class="flex items-center gap-0.5 sm:gap-2 shrink-0 text-sm font-semibold" aria-label="Menu utama">
                <x-theme-toggle />

                <a href="{{ route('chat.index') }}" class="relative p-1.5 sm:p-2 rounded-lg text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-emerald-700 dark:hover:text-emerald-300" aria-label="Chat{{ $unreadCount ? ", $unreadCount pesan belum dibaca" : '' }}"
                   @auth x-data :aria-label="'Chat' + ($store.chatUnread.count ? ', ' + $store.chatUnread.count + ' pesan belum dibaca' : '')" @endauth>
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>
                    @auth
                        <span x-show="$store.chatUnread.count > 0" x-text="$store.chatUnread.label()" @if($unreadCount === 0) style="display: none" @endif
                              class="absolute top-0.5 right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold flex items-center justify-center">{{ $unreadCount > 0 ? ($unreadCount > 99 ? '99+' : $unreadCount) : '' }}</span>
                    @endauth
                </a>

                @auth
                    <a href="{{ $transaksiUrl }}" class="hidden sm:flex items-center gap-1.5 px-3 py-2 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 {{ $onTransaksi ? 'text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40' : 'text-slate-600 dark:text-slate-400 hover:text-emerald-700 dark:hover:text-emerald-300' }}"
                       @if($onTransaksi) aria-current="page" @endif>
                        {{ $transaksiLabel }}
                    </a>
                    <span class="hidden sm:block w-px h-6 bg-slate-200 dark:bg-slate-700"></span>
                    <a href="{{ route('profile.edit') }}" class="hidden sm:flex items-center gap-2 pl-1 pr-2 py-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                        <x-avatar :user="auth()->user()" size="xs" tone="soft" />
                        <span class="max-w-[110px] truncate text-slate-700 dark:text-slate-300">{{ auth()->user()->name }}</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                        @csrf
                        <button type="submit" class="px-3 py-2 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-rose-600 dark:hover:text-rose-400">Keluar</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:block px-4 py-2 rounded-lg border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40">Masuk</a>
                    <a href="{{ route('register') }}" class="px-2.5 sm:px-4 py-2 rounded-lg bg-emerald-700 text-white hover:bg-emerald-800">Daftar</a>
                @endauth
            </nav>
        </div>

        @if($categoryMenu)
            <!-- Mega menu kategori (desktop) -->
            <x-category-menu :groups="$categoryMenu" :active-kategori="$activeKategori" />

            <!-- Laci kategori (ponsel/tablet) -->
            <div x-show="drawer" style="display: none" class="lg:hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="category-drawer-title">
                <div x-show="drawer" x-transition.opacity @click="drawer = false" class="absolute inset-0 bg-slate-900/50" aria-hidden="true"></div>
                <aside id="category-drawer" x-show="drawer"
                       x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
                       x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
                       class="absolute inset-y-0 left-0 w-80 max-w-[85vw] bg-white dark:bg-slate-900 shadow-xl flex flex-col">
                    <div class="h-14 px-4 flex items-center justify-between border-b border-slate-100 dark:border-slate-800 shrink-0">
                        <p id="category-drawer-title" class="font-bold text-slate-900 dark:text-slate-100">Kategori</p>
                        <button type="button" x-ref="drawerClose" @click="drawer = false" class="p-2 -mr-2 rounded-lg text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Tutup menu kategori">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-y-auto overscroll-contain">
                        <a href="{{ route('home', ['koleksi' => 'baru']) }}" class="block px-4 py-3 font-semibold text-emerald-700 dark:text-emerald-300 border-b border-slate-100 dark:border-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/40">Semua barang</a>
                        <x-category-menu :groups="$categoryMenu" :active-kategori="$activeKategori" :mobile="true" />
                        <a href="{{ route('brands.index') }}" class="block px-4 py-3 font-semibold text-slate-700 dark:text-slate-300 border-t border-slate-100 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/50">Semua merek</a>
                    </div>
                </aside>
            </div>
        @endif

        @if($showCategories)
            <!-- Kategori (chip horizontal) -->
            <div id="kategori" class="max-w-7xl mx-auto px-4 sm:px-6 pb-3 scroll-mt-20">
                <div class="flex gap-2 overflow-x-auto no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0">
                    <a href="{{ route('home', array_filter(['search' => request('search'), 'merek' => request('merek')])) }}"
                       class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full border text-sm font-semibold transition {{ $activeKategori === 'all' ? 'bg-emerald-700 border-emerald-700 text-white' : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-emerald-500 hover:text-emerald-700 dark:hover:text-emerald-300' }}"
                       @if($activeKategori === 'all') aria-current="page" @endif>
                        🛍️ Semua
                    </a>
                    @foreach($categories as $value => $cat)
                        <a href="{{ route('home', array_filter(['kategori' => $value, 'search' => request('search'), 'merek' => request('merek')])) }}"
                           class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full border text-sm font-semibold transition {{ $activeKategori === $value ? 'bg-emerald-700 border-emerald-700 text-white' : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-emerald-500 hover:text-emerald-700 dark:hover:text-emerald-300' }}"
                           @if($activeKategori === $value) aria-current="page" @endif>
                            <span aria-hidden="true">{{ $cat['icon'] }}</span> {{ $cat['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </header>

    @include('partials.payment-success-banner', ['banners' => $paymentBanners])

    @if($fullHeight)
        <div class="flex-1 min-h-0 flex flex-col">{{ $slot }}</div>
    @else
        {{ $slot }}
    @endif

    @if($mobileBottomNav)
    <!-- Bottom navigation (mobile) -->
    <nav class="sm:hidden fixed bottom-0 inset-x-0 z-40 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-700 pb-[env(safe-area-inset-bottom)]" aria-label="Navigasi bawah">
        <div class="grid grid-cols-5 text-[11px] font-semibold">
            <a href="{{ route('home') }}" class="flex flex-col items-center gap-0.5 py-2 {{ $onHome && $activeKategori === 'all' ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-8.5Z"/></svg>
                Beranda
            </a>
            <a href="{{ $onHome ? '#kategori' : route('home') . '#kategori' }}" class="flex flex-col items-center gap-0.5 py-2 {{ $onHome && $activeKategori !== 'all' ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg>
                Kategori
            </a>
            <a href="{{ route('chat.index') }}" class="relative flex flex-col items-center gap-0.5 py-2 {{ request()->routeIs('chat.*') ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg>
                @auth
                    <span x-data x-show="$store.chatUnread.count > 0" x-text="$store.chatUnread.label()" @if($unreadCount === 0) style="display: none" @endif
                          class="absolute top-1 left-1/2 ml-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center">{{ $unreadCount > 0 ? ($unreadCount > 99 ? '99+' : $unreadCount) : '' }}</span>
                @endauth
                Chat
            </a>
            <a href="{{ $transaksiUrl }}" class="flex flex-col items-center gap-0.5 py-2 {{ $onTransaksi ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v16l-3-2-2 2-2-2-2 2-2-2-3 2V4Z"/><path d="M9 9h6M9 13h6"/></svg>
                {{ $transaksiShortLabel }}
            </a>
            <a href="{{ auth()->check() ? route('profile.edit') : route('login') }}" class="flex flex-col items-center gap-0.5 py-2 {{ request()->routeIs('profile.*') ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                {{ auth()->check() ? 'Profil' : 'Masuk' }}
            </a>
        </div>
    </nav>
    @endif

    @if($floatingChat)
        <!-- Floating chat hanya di desktop; di mobile sudah ada tab Chat di bottom navigation -->
        <div class="hidden sm:block">
            @include('components.floating-chat')
        </div>
    @endif
</body>
</html>
