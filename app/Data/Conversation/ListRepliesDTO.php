<?php

namespace App\Data\Conversation;

use App\Data\Common\ListPageDTO;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * Query string das respostas diretas de um nó: `parent_id` (ausente, ou o próprio tópico = respostas ao tópico),
 * `page`, `per_page`.
 */
class ListRepliesDTO extends Data {

    public function __construct(
        public ?string $parent_id,
        public int     $page,
        public int     $per_page,
    ) {
    }

    /**
     * `parent_id` que não é UUID → 404 (como um id de rota inválido).
     *
     * @param Request $request
     * @param string $topic_id já validado
     * @return ListRepliesDTO
     * @throws ModelNotFoundException
     */
    public static function fromRequest(Request $request, string $topic_id): ListRepliesDTO {
        $page = ListPageDTO::fromRequest($request);
        $parent = $request->query('parent_id');

        return new self(
            parent_id: $parent === null || $parent === $topic_id ? null : uuid_or_not_found($parent, 'messages.comments.not_found'),
            page: $page->page,
            per_page: $page->per_page,
        );
    }
}
