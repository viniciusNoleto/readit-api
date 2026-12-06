<?php

namespace App\Queries\Conversation;

use App\Base\Graph\Graph;
use App\Data\Conversation\CommentDTO;
use App\Data\Conversation\ListRepliesDTO;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;

final class ListRepliesQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Respostas diretas de um nó (a raiz do tópico, ou um comentário dele), paginadas, as mais antigas
     * primeiro: é o "carregar mais" da árvore quando `replies_count` passa do que veio aninhado.
     *
     * @param string $topic_id
     * @param ListRepliesDTO $dto `parent_id` `null` = respostas diretas ao tópico
     * @return LengthAwarePaginator<int, CommentDTO>
     */
    public function get(string $topic_id, ListRepliesDTO $dto): LengthAwarePaginator {
        $parent_id = $dto->parent_id;

        $parent = $this->graph->read(
            'MATCH (p:Node {id: $id}) WHERE p.id = $topic_id OR p.topic_id = $topic_id RETURN p.replies_count AS total',
            ['id' => $parent_id ?? $topic_id, 'topic_id' => $topic_id]
        );

        if ($parent === []) {
            throw new ModelNotFoundException($parent_id === null ? 'messages.topics.not_found' : 'messages.comments.not_found');
        }

        $rows = $this->graph->read(<<<'CYPHER'
            MATCH (c:Comment)-[:REPLIES_TO]->(p:Node {id: $id})
            RETURN c {.*} AS comment
            ORDER BY c.created_at, c.id
            SKIP $skip LIMIT $limit
            CYPHER, ['id' => $parent_id ?? $topic_id, 'skip' => ($dto->page - 1) * $dto->per_page, 'limit' => $dto->per_page]);

        $comments = array_map(fn(array $row) => CommentDTO::fromGraph($row['comment']), $rows);
        $urls = User::avatarUrlsFor(array_map(fn(CommentDTO $comment) => $comment->author_id, $comments));

        return new LengthAwarePaginator(
            items: array_map(fn(CommentDTO $comment) => $comment->withAuthorAvatar($urls), $comments),
            total: (int)$parent[0]['total'],
            perPage: $dto->per_page,
            currentPage: $dto->page,
        );
    }
}
