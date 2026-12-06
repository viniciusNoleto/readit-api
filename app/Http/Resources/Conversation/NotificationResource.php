<?php

namespace App\Http\Resources\Conversation;

use App\Models\Conversation\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Notificação com o que o app precisa para abrir o ponto da conversa: o tópico e o nó pai (onde o
 * comentário novo apareceu: `GET /api/topics/{topic_id}/comments/{parent_id}`, ou a raiz quando
 * `parent_id` é o próprio tópico). A foto do autor vem de `Notification::RESPONSE_RELATIONS` (a atual, não uma cópia).
 *
 * @mixin Notification
 */
class NotificationResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'actor' => ['id' => $this->actor_id, 'name' => $this->actor_name, 'avatar_url' => $this->actor?->avatarUrl()],
            'topic' => ['id' => $this->topic_id, 'title' => $this->topic_title],
            'comment_id' => $this->comment_id,
            'parent_id' => $this->parent_id,
            'excerpt' => $this->excerpt,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
