<?php

namespace Tests\Feature;

use App\Http\Controllers\ChatController;
use App\Models\Message;
use App\Models\User;
use App\Support\ChatConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Chat real-time lewat polling: pesan baru, kirim AJAX, lencana belum dibaca, throttle
class ChatPollingTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;
    private User $seller;
    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = User::factory()->create(['name' => 'Budi', 'role' => 'pembeli']);
        $this->seller = User::factory()->create(['name' => 'Rina', 'role' => 'penjual', 'seller_status' => 'verified', 'nama_toko' => 'Batam Vintage Hub']);
        $this->stranger = User::factory()->create(['name' => 'Orang Lain', 'role' => 'pembeli']);
    }

    private function message(User $from, User $to, string $text, bool $read = false): Message
    {
        return Message::create(['sender_id' => $from->id, 'receiver_id' => $to->id, 'message' => $text, 'is_read' => $read]);
    }

    private function key(): string
    {
        return ChatConversation::between($this->buyer->id, $this->seller->id)->key();
    }

    private function poll(User $as, int $after = 0, ?string $key = null)
    {
        return $this->actingAs($as)->getJson(route('chat.messages', $key ?? $this->key()) . '?after=' . $after);
    }

    // --- GET /chat/{conversation}/messages ---

    public function test_participant_gets_only_messages_after_given_id_in_ascending_order(): void
    {
        $first = $this->message($this->buyer, $this->seller, 'Halo, masih ada?');
        $second = $this->message($this->seller, $this->buyer, 'Masih, kak');
        $third = $this->message($this->buyer, $this->seller, 'Bisa COD di Mega Mall?');
        $this->message($this->stranger, $this->seller, 'Pesan percakapan lain'); // tidak boleh ikut

        $res = $this->poll($this->buyer, $first->id)->assertOk();

        $this->assertSame([$second->id, $third->id], array_column($res->json('pesan'), 'id'));
        $res->assertJsonPath('ada_lagi', false)
            ->assertJsonPath('pesan.0.pengirim', $this->seller->id)
            ->assertJsonPath('pesan.0.milik_saya', false)
            ->assertJsonPath('pesan.0.isi', 'Masih, kak')
            ->assertJsonPath('pesan.1.milik_saya', true)
            ->assertJsonStructure(['pesan' => [['id', 'pengirim', 'isi', 'waktu', 'sudah_dibaca']], 'ada_lagi', 'dibaca_sampai']);

        // Kedua peserta boleh membaca percakapan yang sama
        $this->poll($this->seller, 0)->assertOk()->assertJsonCount(3, 'pesan');
    }

    public function test_non_participant_gets_403(): void
    {
        $this->message($this->buyer, $this->seller, 'Rahasia');

        $this->poll($this->stranger)->assertForbidden();
    }

    public function test_malformed_or_non_canonical_conversation_key_is_404(): void
    {
        $reversed = $this->seller->id . '-' . $this->buyer->id; // seller dibuat setelah buyer: id lebih besar

        $this->poll($this->buyer, 0, $reversed)->assertNotFound();
        $this->poll($this->buyer, 0, 'abc')->assertNotFound();
        $this->poll($this->buyer, 0, $this->buyer->id . '-' . $this->buyer->id)->assertNotFound();
    }

    public function test_guest_cannot_poll(): void
    {
        $this->getJson(route('chat.messages', $this->key()))->assertUnauthorized();
        $this->getJson(route('chat.unreadCount'))->assertUnauthorized();
    }

    public function test_partner_messages_are_marked_read_when_returned_but_own_messages_are_not(): void
    {
        $incoming = $this->message($this->seller, $this->buyer, 'Masih ada kak');
        $outgoing = $this->message($this->buyer, $this->seller, 'Oke saya ambil');

        $this->poll($this->buyer)->assertOk()
            ->assertJsonPath('pesan.0.sudah_dibaca', true);

        $this->assertTrue((bool) $incoming->fresh()->is_read);
        $this->assertFalse((bool) $outgoing->fresh()->is_read); // baru dibaca saat penjual mengambilnya

        // Penjual mengambil -> pesan pembeli dibaca; pembeli melihat centang dua lewat dibaca_sampai
        $this->poll($this->seller)->assertOk();
        $this->assertTrue((bool) $outgoing->fresh()->is_read);
        $this->poll($this->buyer, $outgoing->id)->assertOk()
            ->assertJsonCount(0, 'pesan')
            ->assertJsonPath('dibaca_sampai', $outgoing->id);
    }

    public function test_poll_without_new_partner_messages_does_not_write_to_database(): void
    {
        $this->message($this->seller, $this->buyer, 'Sudah dibaca', read: true);
        $last = $this->message($this->buyer, $this->seller, 'Pesan saya');

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(update|insert|delete)\s+(into\s+)?["`]?messages/i', $query->sql)) {
                $writes++;
            }
        });

        $this->poll($this->buyer, 0)->assertOk()->assertJsonCount(2, 'pesan');
        $this->poll($this->buyer, $last->id)->assertOk()->assertJsonCount(0, 'pesan');

        $this->assertSame(0, $writes);
    }

    public function test_response_is_limited_to_fifty_and_reports_more(): void
    {
        foreach (range(1, ChatController::POLL_LIMIT + 5) as $i) {
            $this->message($this->seller, $this->buyer, "Pesan {$i}");
        }

        $page = $this->poll($this->buyer)->assertOk()
            ->assertJsonCount(ChatController::POLL_LIMIT, 'pesan')
            ->assertJsonPath('ada_lagi', true);

        $lastId = collect($page->json('pesan'))->max('id');
        $this->poll($this->buyer, $lastId)->assertOk()
            ->assertJsonCount(5, 'pesan')
            ->assertJsonPath('ada_lagi', false)
            ->assertJsonPath('pesan.0.isi', 'Pesan ' . (ChatController::POLL_LIMIT + 1));
    }

    public function test_polling_repeatedly_never_returns_the_same_message_twice(): void
    {
        $this->message($this->seller, $this->buyer, 'Satu');
        $this->message($this->seller, $this->buyer, 'Dua');

        $seen = [];
        $after = 0;
        foreach (range(1, 3) as $round) {
            $batch = $this->poll($this->buyer, $after)->assertOk()->json('pesan');
            $seen = [...$seen, ...array_column($batch, 'id')];
            $after = max([$after, ...array_column($batch, 'id')]);
            if ($round === 1) {
                $this->message($this->seller, $this->buyer, 'Tiga');
            }
        }

        $this->assertCount(3, $seen);
        $this->assertSame($seen, array_values(array_unique($seen)));
    }

    public function test_masked_contact_info_in_polled_messages(): void
    {
        // Pesan lama (sebelum filter) yang berisi nomor tetap disamarkan, sama seperti tampilan server
        $this->message($this->seller, $this->buyer, 'WA aku 081234567890 ya');

        $isi = $this->poll($this->buyer)->assertOk()->json('pesan.0.isi');

        $this->assertStringNotContainsString('081234567890', $isi);
    }

    // --- POST /chat/send lewat AJAX ---

    public function test_ajax_send_returns_json_and_resend_with_same_client_id_is_not_duplicated(): void
    {
        $payload = ['receiver_id' => $this->seller->id, 'message' => 'Masih ada kak?', 'client_id' => 'c-123e4567-e89b'];

        $first = $this->actingAs($this->buyer)->postJson(route('chat.send'), $payload)->assertCreated()
            ->assertJsonPath('pesan.isi', 'Masih ada kak?')
            ->assertJsonPath('pesan.milik_saya', true)
            ->assertJsonPath('pesan.client_id', 'c-123e4567-e89b');

        // Coba lagi setelah jaringan putus: pesan yang sama dikembalikan, tidak dibuat ulang
        $this->actingAs($this->buyer)->postJson(route('chat.send'), $payload)->assertOk()
            ->assertJsonPath('pesan.id', $first->json('pesan.id'));

        $this->assertSame(1, Message::count());

        // client_id hanya terlihat oleh pengirim
        $this->poll($this->seller)->assertJsonPath('pesan.0.client_id', null);
    }

    public function test_ajax_send_with_phone_number_returns_422_json(): void
    {
        $this->actingAs($this->buyer)->postJson(route('chat.send'), [
            'receiver_id' => $this->seller->id,
            'message' => 'WA aku 081234567890',
        ])->assertUnprocessable()->assertJsonValidationErrors('message');

        $this->assertSame(0, Message::count());
    }

    public function test_regular_form_send_still_redirects(): void
    {
        $this->actingAs($this->buyer)->post(route('chat.send'), ['receiver_id' => $this->seller->id, 'message' => 'Halo'])
            ->assertRedirect(route('chat.index', ['user_id' => $this->seller->id]));
    }

    // --- Lencana dan daftar percakapan ---

    public function test_unread_count_counts_only_unread_messages_to_me(): void
    {
        $this->message($this->seller, $this->buyer, 'Belum dibaca 1');
        $this->message($this->stranger, $this->buyer, 'Belum dibaca 2');
        $this->message($this->seller, $this->buyer, 'Sudah dibaca', read: true);
        $this->message($this->buyer, $this->seller, 'Pesan keluar');

        $this->actingAs($this->buyer)->getJson(route('chat.unreadCount'))->assertOk()->assertExactJson(['count' => 2]);
        $this->actingAs($this->seller)->getJson(route('chat.unreadCount'))->assertOk()->assertExactJson(['count' => 1]);

        // Setelah percakapan dengan penjual di-poll, sisa satu (dari orang lain)
        $this->poll($this->buyer);
        $this->actingAs($this->buyer)->getJson(route('chat.unreadCount'))->assertExactJson(['count' => 1]);
    }

    public function test_navbar_exposes_unread_endpoint_and_initial_count(): void
    {
        $this->message($this->seller, $this->buyer, 'Halo');

        $this->actingAs($this->buyer)->get(route('home'))->assertOk()
            ->assertSee('name="chat-unread-url"', false)
            ->assertSee('data-count="1"', false)
            ->assertSee('$store.chatUnread.count', false);
    }

    public function test_conversation_list_partial_is_latest_first(): void
    {
        $this->message($this->stranger, $this->buyer, 'Pesan lama');
        $this->travel(1)->minutes();
        $this->message($this->seller, $this->buyer, 'Pesan terbaru');

        $this->actingAs($this->buyer)->get(route('chat.conversations'))->assertOk()
            ->assertSeeInOrder(['Batam Vintage Hub', 'Orang Lain'])
            ->assertDontSee('<html', false);
    }

    public function test_chat_page_boots_polling_for_the_open_conversation(): void
    {
        $last = $this->message($this->seller, $this->buyer, 'Halo');

        $this->actingAs($this->buyer)->get(route('chat.index', ['user_id' => $this->seller->id]))->assertOk()
            ->assertSee('chatRoom(', false)
            // @js menulis JSON.parse('...'): tanda kutip di-escape jadi unicode, garis miring jadi backslash-escaped
            ->assertSee('chat\\\\\\/' . $this->key() . '\\\\\\/messages', false)
            ->assertSee('\u0022lastId\u0022:' . $last->id, false);
    }

    // --- Throttle ---

    public function test_polling_is_throttled_per_user_per_endpoint(): void
    {
        foreach (range(1, 60) as $i) {
            $this->actingAs($this->buyer)->getJson(route('chat.unreadCount'))->assertOk();
        }
        $this->actingAs($this->buyer)->getJson(route('chat.unreadCount'))->assertStatus(429);

        // Endpoint lain dan pengguna lain punya kuota sendiri
        $this->poll($this->buyer)->assertOk();
        $this->actingAs($this->seller)->getJson(route('chat.unreadCount'))->assertOk();
    }
}
