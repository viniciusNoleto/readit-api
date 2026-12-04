<?php

namespace App\Http\Resources\Conversation;

use App\Data\Conversation\TopicNodeDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tela de um nó da conversa. `channel` é o canal público (Reverb) onde chegam as respostas novas a este nó.
 *
 * @property TopicNodeDTO $resource
 */
class TopicNodeResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        $view = $this->resource;

        return [
            'topic' => TopicResource::make($view->topic),
            'node' => $view->node === null ? null : CommentResource::make($view->node),
            'ancestors' => CommentResource::collection($view->ancestors),
            'replies' => CommentResource::collection($view->replies),
            'channel' => 'nodes.' . ($view->node->id ?? $view->topic->id),
        ];
    }
}
