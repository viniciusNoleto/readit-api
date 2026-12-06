<?php

namespace App\Queries\Conversation;

use App\Base\Graph\Graph;
use App\Data\Conversation\CommentDTO;
use App\Data\Conversation\TopicDTO;
use App\Data\Conversation\TopicNodeDTO;
use App\Data\Conversation\TreeDTO;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class GetTopicNodeQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Um nó da conversa com o contexto para desenhar a tela: o tópico, o caminho da raiz até o nó e as
     * respostas abaixo dele até `depth` níveis (no máximo `limit` por nó, as mais antigas primeiro).
     * `$comment_id` nulo abre a raiz (o próprio tópico).
     *
     * A árvore é lida um nível por consulta (`depth` consultas no máximo, cada uma com todos os nós do
     * nível), não um nó por consulta: o custo é limitado por `depth`, não pelo tamanho da conversa.
     *
     * @param string $topic_id
     * @param string|null $comment_id
     * @param TreeDTO $tree
     * @return TopicNodeDTO
     */
    public function get(string $topic_id, ?string $comment_id, TreeDTO $tree): TopicNodeDTO {
        $topic_rows = $this->graph->read('MATCH (t:Topic:Node {id: $id}) RETURN t {.*} AS topic', ['id' => $topic_id]);

        if ($topic_rows === []) {
            throw new ModelNotFoundException('messages.topics.not_found');
        }

        $topic = TopicDTO::fromGraph($topic_rows[0]['topic'])->withBookTitle(Book::titlesFor(
            isset($topic_rows[0]['topic']['book_id']) ? [(int)$topic_rows[0]['topic']['book_id']] : []
        ));
        $node = null;
        $ancestors = [];

        if ($comment_id !== null) {
            $rows = $this->graph->read(
                'MATCH (c:Comment:Node {id: $id}) WHERE c.topic_id = $topic_id RETURN c {.*} AS comment',
                ['id' => $comment_id, 'topic_id' => $topic_id]
            );

            if ($rows === []) {
                throw new ModelNotFoundException('messages.comments.not_found');
            }

            $node = CommentDTO::fromGraph($rows[0]['comment']);
            $ancestors = $this->ancestors($node);
        }

        $replies = $this->replies($node->id ?? $topic->id, $tree);
        $comments = [...($node ? [$node] : []), ...$ancestors, ...$replies];
        $urls = User::avatarUrlsFor([$topic->author_id, ...array_merge([], ...array_map(fn(CommentDTO $comment) => $comment->authorIds(), $comments))]);

        array_walk($comments, fn(CommentDTO $comment) => $comment->withAuthorAvatar($urls));

        return new TopicNodeDTO(
            topic: $topic->withAuthorAvatar($urls),
            node: $node,
            ancestors: $ancestors,
            replies: $replies,
        );
    }

    /**
     * Comentários do caminho (sem o tópico), da raiz para baixo: o `path` gravado no nó já é a ordem.
     *
     * @param CommentDTO $node
     * @return list<CommentDTO>
     */
    private function ancestors(CommentDTO $node): array {
        $ids = array_slice($node->path, 1);

        if ($ids === []) {
            return [];
        }

        $by_id = [];

        foreach ($this->graph->read('MATCH (c:Comment:Node) WHERE c.id IN $ids RETURN c {.*} AS comment', ['ids' => $ids]) as $row) {
            $by_id[$row['comment']['id']] = CommentDTO::fromGraph($row['comment']);
        }

        return array_values(array_filter(array_map(fn(string $id) => $by_id[$id] ?? null, $ids)));
    }

    /**
     * Respostas aninhadas abaixo de `$root_id`, nível a nível.
     *
     * @param string $root_id
     * @param TreeDTO $tree
     * @return list<CommentDTO>
     */
    private function replies(string $root_id, TreeDTO $tree): array {
        /** @var array<string, CommentDTO> $loaded nós cujas respostas já vieram */
        $loaded = [];
        $level = [$root_id];
        $children_of = [];

        for ($depth = 1; $depth <= $tree->depth && $level !== []; $depth++) {
            $rows = $this->graph->read(<<<'CYPHER'
                UNWIND $parent_ids AS parent_id
                MATCH (p:Node {id: parent_id})
                CALL (p) {
                    MATCH (c:Comment)-[:REPLIES_TO]->(p)
                    RETURN c ORDER BY c.created_at, c.id LIMIT $limit
                }
                RETURN parent_id, c {.*} AS comment
                CYPHER, ['parent_ids' => $level, 'limit' => $tree->limit]);

            $next = [];

            foreach ($rows as $row) {
                $comment = CommentDTO::fromGraph($row['comment']);
                $comment->replies = $depth < $tree->depth ? [] : null;
                $children_of[$row['parent_id']][] = $comment;
                $loaded[$comment->id] = $comment;
                $next[] = $comment->id;
            }

            $level = $next;
        }

        foreach ($children_of as $parent_id => $children) {
            usort($children, fn(CommentDTO $a, CommentDTO $b) => [$a->created_at, $a->id] <=> [$b->created_at, $b->id]);
            $children_of[$parent_id] = $children;

            if (isset($loaded[$parent_id])) {
                $loaded[$parent_id]->replies = $children;
            }
        }

        return $children_of[$root_id] ?? [];
    }
}
