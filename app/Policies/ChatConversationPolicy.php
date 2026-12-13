<?php

namespace App\Policies;

use App\Models\User;
use App\Support\ChatConversation;

class ChatConversationPolicy
{
    // Hanya dua peserta percakapan yang boleh membaca pesannya
    public function view(User $user, ChatConversation $conversation): bool
    {
        return $conversation->includes((int) $user->id);
    }
}
