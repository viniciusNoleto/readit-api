<?php

namespace App\Actions\Conversation\Notification;

use App\Models\Conversation\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MarkNotificationReadAction {

    /**
     * Marca uma notificação do próprio usuário como lida (idempotente: a já lida mantém o `read_at`).
     * Notificação de outro usuário responde 404, como se não existisse.
     *
     * @param mixed $notification_id id da rota (inválido → 404)
     * @param User $user
     * @return Notification
     * @throws Throwable
     */
    public function handle(mixed $notification_id, User $user): Notification {
        $id = parse_id($notification_id);
        $notification = $id ? Notification::query()->with(Notification::RESPONSE_RELATIONS)->where('user_id', $user->id)->find($id) : null;

        if (!$notification) {
            throw new ModelNotFoundException('messages.notifications.not_found');
        }

        if ($notification->read_at === null) {
            DB::transaction(fn() => $notification->update(['read_at' => now()]), attempts: config('database.transaction_attempts'));
        }

        return $notification;
    }
}
