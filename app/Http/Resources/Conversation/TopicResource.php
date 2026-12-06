<?php

namespace App\Http\Resources\Conversation;

use App\Data\Conversation\TopicDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tópico (raiz da conversa). Ids de tópico e comentário são UUID (texto): vêm do grafo, não do Postgres.
 * `replies_count`: respostas diretas; `comments_count`: todos os comentários da árvore.
 *
 * @property TopicDTO $resource
 */
class TopicResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        $topic = $this->resource;

        return [
            'id' => $topic->id,
            'title' => $topic->title,
            'body' => $topic->body,
            'book' => $topic->book_id === null ? null : ['id' => $topic->book_id, 'title' => $topic->book_title],
            'author' => ['id' => $topic->author_id, 'name' => $topic->author_name, 'avatar_url' => $topic->author_avatar_url],
            'replies_count' => $topic->replies_count,
            'comments_count' => $topic->comments_count,
            'created_at' => $topic->created_at,
            'last_activity_at' => $topic->last_activity_at,
        ];
    }
}
