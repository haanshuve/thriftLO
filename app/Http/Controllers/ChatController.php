<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Support\ChatConversation;
use App\Support\ContactInfo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    // Batas pesan per panggilan polling; sisanya diambil di panggilan berikutnya (ada_lagi = true)
    public const POLL_LIMIT = 50;

    // Menampilkan Halaman Pusat Percakapan
    public function index(Request $request)
    {
        $userId = Auth::id();

        $activeContact = null;
        $messages = collect();
        $selectedProduct = null;

        if ($request->filled('user_id')) {
            if ((int) $request->user_id === $userId) {
                return redirect()->route('chat.index');
            }

            $activeContact = User::findOrFail($request->user_id);

            // Produk hanya dilampirkan kalau milik salah satu pihak dalam percakapan
            if ($request->filled('product_id')) {
                $selectedProduct = Product::whereKey($request->product_id)
                    ->whereIn('user_id', [$userId, $activeContact->id])
                    ->first();
            }

            // Ambil riwayat pesan antara user login dan kontak aktif
            $messages = ChatConversation::between($userId, $activeContact->id)->messages()
                ->with('product')
                ->orderBy('created_at', 'asc')->orderBy('id', 'asc')->get();

            // Tandai pesan sebagai dibaca
            Message::where('sender_id', $activeContact->id)
                ->where('receiver_id', $userId)
                ->where('is_read', false)
                ->update(['is_read' => true]);
        }

        $conversations = $this->conversationList(Auth::user(), $activeContact);
        $conversationKey = $activeContact ? ChatConversation::between($userId, $activeContact->id)->key() : null;

        return view('chat.index', compact('conversations', 'activeContact', 'messages', 'selectedProduct', 'conversationKey'));
    }

    // Mengirim Pesan Baru. Form biasa -> redirect; fetch/AJAX (Accept: application/json) -> JSON
    public function store(Request $request)
    {
        $request->validate([
            'receiver_id' => ['required', 'exists:users,id', Rule::notIn([Auth::id()])],
            'message'     => ['required', 'string', 'max:1000', function ($attribute, $value, $fail) {
                // Transaksi harus tetap di dalam platform: tolak nomor HP/WA dan ajakan pindah aplikasi
                if (is_string($value) && ContactInfo::contains($value)) {
                    $fail(ContactInfo::WARNING);
                }
            }],
            'product_id'  => 'nullable|exists:products,id',
            // Id buatan browser untuk kirim lewat AJAX: kirim ulang dengan id yang sama tidak membuat pesan ganda
            'client_id'   => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], [
            'receiver_id.not_in' => 'Kamu tidak bisa mengirim pesan ke diri sendiri.',
            'message.required'   => 'Pesan tidak boleh kosong.',
            'message.max'        => 'Pesan maksimal 1000 karakter.',
        ]);

        $message = $this->createMessage($request);

        if ($request->expectsJson()) {
            $title = $message->product_id ? Product::whereKey($message->product_id)->value('title') : null;

            return response()->json([
                'pesan' => $this->payload($message, Auth::id(), $title),
            ], $message->wasRecentlyCreated ? 201 : 200);
        }

        return redirect()->route('chat.index', array_filter([
            'user_id'    => $request->receiver_id,
            'product_id' => $request->product_id,
        ]));
    }

    /**
     * Polling pesan baru: GET /chat/{conversation}/messages?after={id}. Hanya pesan id > after,
     * urut naik, maks. POLL_LIMIT. Pesan lawan bicara yang ikut dikembalikan ditandai dibaca;
     * tidak ada tulisan ke database kalau tidak ada pesan baru dari lawan bicara.
     */
    public function messages(Request $request, ChatConversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $after = $request->validate(['after' => 'nullable|integer|min:0'])['after'] ?? 0;
        $me = (int) Auth::id();
        $partner = $conversation->partnerOf($me);

        $rows = $conversation->messages()
            ->select(['id', 'sender_id', 'product_id', 'message', 'is_read', 'client_id', 'created_at'])
            ->where('id', '>', (int) $after)
            ->orderBy('id')
            ->limit(self::POLL_LIMIT + 1)
            ->get();

        $hasMore = $rows->count() > self::POLL_LIMIT;
        $rows = $rows->take(self::POLL_LIMIT);

        $unreadFromPartner = $rows->filter(fn (Message $m) => (int) $m->sender_id === $partner && !$m->is_read)->pluck('id');
        if ($unreadFromPartner->isNotEmpty()) {
            Message::whereIn('id', $unreadFromPartner)->update(['is_read' => true]);
            $rows->each(fn (Message $m) => $unreadFromPartner->contains($m->id) && $m->is_read = true);
        }

        // Judul produk hanya diambil kalau ada pesan yang melampirkan produk
        $productIds = $rows->pluck('product_id')->filter()->unique();
        $titles = $productIds->isEmpty() ? collect() : Product::whereIn('id', $productIds)->pluck('title', 'id');

        return response()->json([
            'pesan'         => $rows->map(fn (Message $m) => $this->payload($m, $me, $titles[$m->product_id] ?? null))->values(),
            'ada_lagi'      => $hasMore,
            // Pesan saya yang sudah dibaca lawan bicara (untuk centang dua pada pesan lama)
            'dibaca_sampai' => (int) Message::where('sender_id', $me)->where('receiver_id', $partner)->where('is_read', true)->max('id'),
        ])->header('Cache-Control', 'no-store');
    }

    // Lencana navbar: jumlah pesan belum dibaca (index receiver_id, is_read)
    public function unreadCount(): JsonResponse
    {
        $count = Message::where('receiver_id', Auth::id())->where('is_read', false)->count();

        return response()->json(['count' => $count])->header('Cache-Control', 'no-store');
    }

    // Daftar percakapan (HTML parsial) untuk pembaruan otomatis di halaman chat
    public function conversations(Request $request)
    {
        $active = $request->filled('active') && (int) $request->query('active') !== (int) Auth::id()
            ? User::find((int) $request->query('active'))
            : null;

        return response()->view('chat.partials.conversation-items', [
            'conversations' => $this->conversationList(Auth::user(), $active),
            'activeContact' => $active,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Percakapan terbaru di atas. Kontak aktif yang belum pernah dihubungi (mis. dari tombol Chat
     * Penjual) tetap muncul; percakapan yang sedang dibuka tidak dihitung belum dibaca.
     */
    private function conversationList(User $me, ?User $active): Collection
    {
        $conversations = Message::conversationsFor($me);

        if (!$active) {
            return $conversations;
        }

        if (!$conversations->contains(fn ($c) => $c['partner']->id === $active->id)) {
            return $conversations->prepend(['partner' => $active, 'last' => null, 'unread' => 0]);
        }

        return $conversations->map(fn ($c) => $c['partner']->id === $active->id ? [...$c, 'unread' => 0] : $c);
    }

    private function createMessage(Request $request): Message
    {
        $attributes = [
            'sender_id'   => Auth::id(),
            'receiver_id' => $request->receiver_id,
            'product_id'  => $request->product_id,
            'message'     => $request->message,
        ];
        $clientId = $request->input('client_id');

        if (!$clientId) {
            return Message::create($attributes);
        }

        // Kiriman ulang (retry) pesan yang sebenarnya sudah tersimpan: kembalikan yang lama
        $existing = Message::where('sender_id', Auth::id())->where('client_id', $clientId)->first();
        if ($existing) {
            return $existing;
        }

        try {
            return Message::create([...$attributes, 'client_id' => $clientId]);
        } catch (UniqueConstraintViolationException) {
            // Dua kiriman bersamaan dengan id yang sama: yang kalah memakai pesan yang menang
            return Message::where('sender_id', Auth::id())->where('client_id', $clientId)->firstOrFail();
        }
    }

    // Bentuk JSON ringan satu pesan; isi selalu disamarkan seperti di tampilan server
    private function payload(Message $m, int $viewerId, ?string $productTitle): array
    {
        $mine = (int) $m->sender_id === $viewerId;
        $at = $m->created_at;

        return [
            'id'           => $m->id,
            'pengirim'     => (int) $m->sender_id,
            'milik_saya'   => $mine,
            'isi'          => ContactInfo::mask($m->message),
            'waktu'        => $at->toIso8601String(),
            'jam'          => $at->format('H:i'),
            'tanggal'      => $at->toDateString(),
            'label_hari'   => $at->isToday() ? 'Hari ini' : ($at->isYesterday() ? 'Kemarin' : $at->format('d M Y')),
            'sudah_dibaca' => (bool) $m->is_read,
            'produk_id'    => $m->product_id,
            'produk'       => $productTitle,
            // Hanya untuk pengirim: mencocokkan pesan optimistik di browser dengan data server
            'client_id'    => $mine ? $m->client_id : null,
        ];
    }
}
