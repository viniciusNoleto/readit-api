<?php

namespace App\Actions\Conversation\Notification;

use App\Models\Conversation\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MarkAllNotificationsReadAction {

    /**
     * Marca todas as não lidas do usuário como lidas.
     *
     * @param User $user
     * @return int quantas foram marcadas
     * @throws Throwable
     */
    public function handle(User $user): int {
        return DB::transaction(
            fn() => Notification::query()->where('user_id', $user->id)->unread()->update(['read_at' => now()]),
            attempts: config('database.transaction_attempts')
        );
    }
}
