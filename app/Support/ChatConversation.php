<?php

namespace App\Support;

use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * Percakapan chat = pasangan dua pengguna (tidak ada tabel percakapan). Di URL ditulis sebagai
 * kunci "{id kecil}-{id besar}", mis. /chat/3-17/messages, supaya satu percakapan punya satu
 * alamat dan bukan-peserta bisa ditolak (ChatConversationPolicy).
 */
final class ChatConversation
{
    private function __construct(public readonly int $lowId, public readonly int $highId)
    {
    }

    public static function between(int $a, int $b): self
    {
        return new self(min($a, $b), max($a, $b));
    }

    // Kunci yang tidak kanonik (urutan terbalik, id sama, bukan angka) dianggap tidak ada
    public static function fromKey(string $key): ?self
    {
        if (!preg_match('/^([1-9]\d{0,18})-([1-9]\d{0,18})$/', $key, $m)) {
            return null;
        }

        [$low, $high] = [(int) $m[1], (int) $m[2]];

        return $low < $high ? new self($low, $high) : null;
    }

    public function key(): string
    {
        return $this->lowId . '-' . $this->highId;
    }

    public function includes(int $userId): bool
    {
        return $userId === $this->lowId || $userId === $this->highId;
    }

    public function partnerOf(int $userId): int
    {
        return $userId === $this->lowId ? $this->highId : $this->lowId;
    }

    // Pesan dua arah dalam percakapan; tiap cabang OR memakai index (sender_id, receiver_id, id)
    public function messages(): Builder
    {
        return Message::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('sender_id', $this->lowId)->where('receiver_id', $this->highId))
            ->orWhere(fn (Builder $q) => $q->where('sender_id', $this->highId)->where('receiver_id', $this->lowId)));
    }
}
