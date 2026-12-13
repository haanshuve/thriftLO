{{-- Isi daftar percakapan (terbaru di atas). Dirender di halaman chat dan oleh GET /chat/conversations
     untuk pembaruan otomatis, jadi markup-nya harus sama persis di kedua tempat. --}}
@php
    $me = Auth::id();
    $displayName = fn ($u) => $u->role === 'penjual' && $u->nama_toko ? $u->nama_toko : $u->name;
    $shortTime = function ($date) {
        if ($date->isToday()) return $date->format('H:i');
        if ($date->isYesterday()) return 'Kemarin';
        return $date->format('d/m/y');
    };
@endphp
@forelse($conversations as $conv)
    @php
        $partner = $conv['partner'];
        $last = $conv['last'];
        $isActive = $activeContact && $activeContact->id === $partner->id;
    @endphp
    <li>
        <a href="{{ route('chat.index', ['user_id' => $partner->id]) }}"
           class="flex items-center gap-3 px-4 py-3 transition {{ $isActive ? 'bg-emerald-50 dark:bg-emerald-950/40' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }}"
           @if($isActive) aria-current="page" @endif>
            <x-avatar :user="$partner" :name="$displayName($partner)" size="lg" :tone="$partner->role === 'penjual' ? 'solid' : 'soft'" />
            <span class="flex-1 min-w-0">
                <span class="flex items-baseline justify-between gap-2">
                    <span class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $displayName($partner) }}</span>
                    @if($last)
                        <span class="shrink-0 text-[11px] {{ $conv['unread'] ? 'text-emerald-700 dark:text-emerald-300 font-semibold' : 'text-slate-400' }}">{{ $shortTime($last->created_at) }}</span>
                    @endif
                </span>
                <span class="flex items-center justify-between gap-2 mt-0.5">
                    <span class="text-xs truncate {{ $conv['unread'] ? 'text-slate-800 dark:text-slate-200 font-medium' : 'text-slate-500 dark:text-slate-400' }}">
                        @if($last)
                            {{ (int) $last->sender_id === $me ? 'Kamu: ' : '' }}{{ \App\Support\ContactInfo::mask($last->message) }}
                        @else
                            <span class="italic">Percakapan baru</span>
                        @endif
                    </span>
                    @if($conv['unread'] > 0)
                        <span class="shrink-0 min-w-[20px] h-5 px-1.5 rounded-full bg-emerald-700 text-white text-[11px] font-bold flex items-center justify-center" aria-label="{{ $conv['unread'] }} pesan belum dibaca">{{ $conv['unread'] }}</span>
                    @endif
                </span>
            </span>
        </a>
    </li>
@empty
    <li class="px-6 py-14 text-center">
        <p class="text-4xl mb-2" aria-hidden="true">💬</p>
        <p class="font-bold text-slate-800 dark:text-slate-200">Belum ada percakapan</p>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Tekan tombol chat di kartu barang untuk bertanya atau menawar ke penjual.</p>
        <a href="{{ route('home') }}" class="inline-block mt-4 px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Lihat katalog</a>
    </li>
@endforelse
