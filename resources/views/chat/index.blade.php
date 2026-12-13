<x-market-layout title="Chat" :full-height="true" :mobile-bottom-nav="!$activeContact" :floating-chat="false">

    @php
        $me = Auth::id();
        $displayName = fn ($u) => $u->role === 'penjual' && $u->nama_toko ? $u->nama_toko : $u->name;
        $roleLabel = fn ($u) => match ($u->role) {
            'penjual' => 'Penjual' . ($u->lokasi_lapak ? ' · ' . $u->lokasi_lapak : ''),
            'admin'   => 'Admin thriftLO',
            default   => 'Pembeli',
        };
        $dayLabel = function ($date) {
            if ($date->isToday()) return 'Hari ini';
            if ($date->isYesterday()) return 'Kemarin';
            return $date->format('d M Y');
        };
        $imgSrc = fn ($p) => filter_var($p->image_url ?? $p->image_path, FILTER_VALIDATE_URL)
            ? ($p->image_url ?? $p->image_path)
            : asset('storage/' . ($p->image_url ?? $p->image_path));

        // Titik awal polling ruang percakapan (resources/js/chat-room.js)
        $roomConfig = $activeContact ? [
            'pollUrl'       => route('chat.messages', $conversationKey),
            'sendUrl'       => route('chat.send'),
            'receiverId'    => $activeContact->id,
            'productId'     => $selectedProduct?->id,
            'lastId'        => (int) ($messages->last()?->id ?? 0),
            'lastDay'       => $messages->last()?->created_at->toDateString(),
            'lastProductId' => $messages->pluck('product_id')->filter()->last(),
            'hasMessages'   => $messages->isNotEmpty(),
        ] : null;
    @endphp

    <main class="flex-1 min-h-0 w-full max-w-6xl mx-auto sm:px-6 sm:py-4 flex">
        <div class="flex-1 min-h-0 flex bg-white dark:bg-slate-900 sm:border sm:border-slate-200 dark:sm:border-slate-700 sm:rounded-xl overflow-hidden">

            <!-- Daftar percakapan: diperbarui otomatis tiap 10 detik (GET /chat/conversations) -->
            <aside class="{{ $activeContact ? 'hidden md:flex' : 'flex' }} w-full md:w-80 lg:w-96 shrink-0 flex-col min-h-0 md:border-r border-slate-200 dark:border-slate-700" aria-label="Daftar percakapan">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                    <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100">Chat</h1>
                </div>

                <ul class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800"
                    x-data="chatList(@js(route('chat.conversations', array_filter(['active' => $activeContact?->id]))))">
                    @include('chat.partials.conversation-items')
                </ul>
            </aside>

            <!-- Ruang percakapan -->
            <section class="{{ $activeContact ? 'flex' : 'hidden md:flex' }} relative flex-1 min-w-0 min-h-0 flex-col"
                     @if($roomConfig) x-data="chatRoom(@js($roomConfig))" @endif>
                @if($activeContact)
                    <!-- Kepala percakapan -->
                    <div class="flex items-center gap-3 px-3 sm:px-4 py-2.5 border-b border-slate-200 dark:border-slate-700">
                        <a href="{{ route('chat.index') }}" class="md:hidden w-9 h-9 -ml-1 rounded-lg flex items-center justify-center text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Kembali ke daftar chat">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                        </a>
                        <x-avatar :user="$activeContact" :name="$displayName($activeContact)" size="md" :tone="$activeContact->role === 'penjual' ? 'solid' : 'soft'" />
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $displayName($activeContact) }}</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ $roleLabel($activeContact) }}</p>
                        </div>
                    </div>

                    <!-- Produk yang dibahas -->
                    @if($selectedProduct)
                        <div class="flex items-center gap-3 px-3 sm:px-4 py-2.5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                            <img src="{{ $imgSrc($selectedProduct) }}" alt="" class="w-12 h-12 rounded-lg object-cover bg-slate-100 dark:bg-slate-800 shrink-0"
                                 onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=200&q=70'">
                            <div class="min-w-0 flex-1">
                                <p class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">Membahas barang</p>
                                <p class="text-sm text-slate-900 dark:text-slate-100 truncate">{{ $selectedProduct->title }}</p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-sm font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">Rp{{ number_format($selectedProduct->price, 0, ',', '.') }}</p>
                                @if(strtolower($selectedProduct->status) !== 'available')
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ strtolower($selectedProduct->status) === 'booked' ? 'Sedang di-booking' : 'Terjual' }}</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    <!-- Riwayat pesan: yang sudah ada dirender server, pesan baru ditambahkan Alpine (items) -->
                    <div id="chatScroll" x-ref="scroll" @scroll.passive="onScroll()" class="flex-1 min-h-0 overflow-y-auto px-3 sm:px-6 py-4 space-y-2 bg-slate-50/60 dark:bg-slate-800/60" aria-live="polite">
                        @php $prevDay = null; $prevProductId = null; @endphp
                        @foreach($messages as $m)
                            @php
                                $mine = (int) $m->sender_id === $me;
                                $day = $m->created_at->toDateString();
                            @endphp

                            @if($day !== $prevDay)
                                <div class="flex justify-center py-2">
                                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-full px-3 py-0.5">{{ $dayLabel($m->created_at) }}</span>
                                </div>
                                @php $prevDay = $day; @endphp
                            @endif

                            @if($m->product && $m->product_id !== $prevProductId)
                                <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md px-2 py-0.5 max-w-[75%] truncate">📦 {{ $m->product->title }}</span>
                                </div>
                            @endif
                            @php $prevProductId = $m->product_id ?: $prevProductId; @endphp

                            <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                                <div class="max-w-[80%] sm:max-w-md rounded-2xl px-3.5 py-2 text-sm leading-relaxed shadow-sm {{ $mine ? 'bg-emerald-700 text-white rounded-br-md' : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-bl-md' }}">
                                    <p class="whitespace-pre-line break-words">{{ \App\Support\ContactInfo::mask($m->message) }}</p>
                                    <p class="mt-0.5 text-[10px] text-right {{ $mine ? 'text-emerald-100' : 'text-slate-400' }}">
                                        {{ $m->created_at->format('H:i') }}
                                        @if($mine)
                                            {{-- data-receipt-id: centang jadi dua saat polling melaporkan pesan ini sudah dibaca --}}
                                            <span data-receipt-id="{{ $m->id }}" aria-label="{{ $m->is_read ? 'Sudah dibaca' : 'Terkirim' }}">{{ $m->is_read ? '✓✓' : '✓' }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @endforeach

                        <!-- Pesan baru dari polling dan pesan yang sedang dikirim (optimistic); kunci = id pesan / client id -->
                        <template x-for="item in items" :key="item.key">
                            <div class="space-y-2">
                                <div x-show="item.showDay" class="flex justify-center py-2">
                                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-full px-3 py-0.5" x-text="item.dayLabel"></span>
                                </div>
                                <div x-show="item.showProduct" class="flex" :class="item.mine ? 'justify-end' : 'justify-start'">
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md px-2 py-0.5 max-w-[75%] truncate" x-text="'📦 ' + item.product"></span>
                                </div>
                                <div class="flex" :class="item.mine ? 'justify-end' : 'justify-start'">
                                    <div class="max-w-[80%] sm:max-w-md rounded-2xl px-3.5 py-2 text-sm leading-relaxed shadow-sm"
                                         :class="!item.mine
                                             ? 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-bl-md'
                                             : (item.status === 'failed'
                                                 ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-900 dark:text-rose-200 border border-rose-300 dark:border-rose-800 rounded-br-md'
                                                 : 'bg-emerald-700 text-white rounded-br-md' + (item.status === 'sending' ? ' opacity-70' : ''))">
                                        <p class="whitespace-pre-line break-words" x-text="item.text"></p>
                                        <p class="mt-0.5 text-[10px] text-right" :class="item.mine && item.status !== 'failed' ? 'text-emerald-100' : 'text-slate-400'">
                                            <span x-text="item.time"></span>
                                            <span x-show="item.mine && item.status === 'sent'" x-text="item.read ? '✓✓' : '✓'" :aria-label="item.read ? 'Sudah dibaca' : 'Terkirim'"></span>
                                            <span x-show="item.status === 'sending'" aria-label="Mengirim">🕓</span>
                                        </p>
                                    </div>
                                </div>
                                <div x-show="item.status === 'failed'" class="flex justify-end">
                                    <p class="flex flex-wrap items-center justify-end gap-x-2 text-[11px] text-rose-700 dark:text-rose-300 max-w-[80%] text-right" role="alert">
                                        <span x-text="item.error"></span>
                                        <button type="button" x-show="item.retryable" @click="deliver(item)" class="font-semibold underline">Coba lagi</button>
                                        <button type="button" @click="discard(item)" class="font-semibold underline">Hapus</button>
                                    </p>
                                </div>
                            </div>
                        </template>

                        <div x-show="!hasMessages" @if($messages->isNotEmpty()) style="display: none" @endif class="h-full flex flex-col items-center justify-center text-center px-6">
                            <p class="text-4xl mb-2" aria-hidden="true">👋</p>
                            <p class="font-semibold text-slate-800 dark:text-slate-200">Mulai percakapan dengan {{ $displayName($activeContact) }}</p>
                            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Tanyakan kondisi barang, atau atur lokasi dan waktu COD.</p>
                        </div>
                    </div>

                    <!-- Muncul saat ada pesan masuk sementara pengguna sedang membaca pesan lama di atas -->
                    <button type="button" x-show="newCount > 0" style="display: none" @click="scrollToBottom()"
                            class="absolute left-1/2 -translate-x-1/2 bottom-36 z-10 inline-flex items-center gap-1.5 rounded-full bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold px-3.5 py-2 shadow-lg">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                        Pesan baru <span x-text="newCount > 1 ? '(' + newCount + ')' : ''"></span>
                    </button>

                    <!-- Kirim pesan: lewat fetch tanpa reload; tanpa JavaScript tetap terkirim lewat form biasa -->
                    <form action="{{ route('chat.send') }}" method="POST" @submit.prevent="send()" class="border-t border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 sm:px-4 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                        @csrf
                        <input type="hidden" name="receiver_id" value="{{ $activeContact->id }}">
                        @if($selectedProduct)
                            <input type="hidden" name="product_id" value="{{ $selectedProduct->id }}">
                        @endif

                        <div class="flex gap-2 overflow-x-auto no-scrollbar pb-2" aria-label="Balasan cepat">
                            @foreach(['Halo, barangnya masih ada?', 'Ada minus/cacat?', 'Bisa COD di mana?', 'Boleh minta foto/video detail?'] as $quick)
                                <button type="button" onclick="useQuickReply(this)" class="shrink-0 text-xs font-medium text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 rounded-full px-3 py-1">{{ $quick }}</button>
                            @endforeach
                        </div>

                        @error('message')
                            <div class="flex items-start gap-2 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2 mb-2 text-sm text-amber-900 dark:text-amber-200" role="alert">
                                <span aria-hidden="true">🛡️</span>
                                <p>{{ $message }}</p>
                            </div>
                        @else
                            <p class="text-[11px] text-slate-400 mb-1.5">🛡️ Harga sesuai yang tertera. Jangan bagikan nomor HP/WA, transaksi tetap di thriftLO biar aman.</p>
                        @enderror

                        <div class="flex items-end gap-2">
                            <label for="messageInput" class="sr-only">Tulis pesan</label>
                            <input type="text" id="messageInput" x-ref="input" name="message" value="{{ old('message') }}" required maxlength="1000" autocomplete="off" placeholder="Tulis pesan..."
                                   class="flex-1 min-w-0 bg-slate-100 dark:bg-slate-800 border-transparent rounded-full px-4 py-2.5 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-emerald-500 focus:ring-emerald-500">
                            <button type="submit" class="shrink-0 w-11 h-11 rounded-full bg-emerald-700 hover:bg-emerald-800 text-white flex items-center justify-center" aria-label="Kirim pesan">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </button>
                        </div>
                    </form>
                @else
                    <div class="flex-1 flex flex-col items-center justify-center text-center px-8">
                        <p class="text-5xl mb-3" aria-hidden="true">💬</p>
                        <p class="font-semibold text-slate-800 dark:text-slate-200">Pilih percakapan</p>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1 max-w-sm">Pilih kontak di sebelah kiri untuk tanya kondisi barang atau atur jadwal COD.</p>
                    </div>
                @endif
            </section>
        </div>
    </main>

    @if($activeContact)
        <script>
            // Mulai dari pesan terbaru (sebelum Alpine siap; Alpine juga menggulir saat init)
            const chatScroll = document.getElementById('chatScroll');
            chatScroll.scrollTop = chatScroll.scrollHeight;

            function useQuickReply(button) {
                const input = document.getElementById('messageInput');
                input.value = button.textContent.trim();
                input.focus();
            }
        </script>
    @endif
</x-market-layout>
