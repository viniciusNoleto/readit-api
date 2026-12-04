<?php

namespace App\Events\Conversation;

use App\Http\Resources\Conversation\NotificationResource;
use App\Models\Conversation\Notification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Notificação nova para um usuário, no canal privado dele (`private-users.{id}`; a assinatura passa por
 * `POST /api/broadcasting/auth` com o Bearer, `routes/channels.php`).
 */
final class NotificationCreated implements ShouldBroadcast {

    use Dispatchable, SerializesModels;

    public function __construct(public readonly Notification $notification) {
    }

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array {
        return [new PrivateChannel('users.' . $this->notification->user_id)];
    }

    public function broadcastAs(): string {
        return 'notification.created';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array {
        return ['notification' => NotificationResource::make($this->notification)->resolve()];
    }
}
