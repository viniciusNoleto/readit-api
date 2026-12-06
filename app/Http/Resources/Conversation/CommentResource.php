<?php

namespace App\Http\Resources\Conversation;

use App\Data\Conversation\CommentDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Nó de comentário. Removido: `body` e `author` nulos, `is_deleted` verdadeiro (as respostas a ele
 * continuam). `replies`: `null` = não carregadas (peça pela listagem de respostas); lista = carregadas.
 *
 * @property CommentDTO $resource
 */
class CommentResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        $comment = $this->resource;

        return [
            'id' => $comment->id,
            'topic_id' => $comment->topic_id,
            'parent_id' => $comment->parent_id,
            'path' => $comment->path,
            'depth' => $comment->depth,
            'body' => $comment->body,
            'author' => $comment->author_id === null ? null : [
                'id' => $comment->author_id,
                'name' => $comment->author_name,
                'avatar_url' => $comment->author_avatar_url,
            ],
            'is_deleted' => $comment->deleted_at !== null,
            'replies_count' => $comment->replies_count,
            'created_at' => $comment->created_at,
            'replies' => $comment->replies === null ? null : self::collection($comment->replies)->resolve($request),
        ];
    }
}
