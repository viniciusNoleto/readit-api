<?php

namespace App\Queries\Conversation;

use App\Base\Graph\Graph;
use App\Data\Common\PopularDTO;
use App\Data\Conversation\PopularTopicDTO;
use App\Data\Conversation\TopicDTO;
use App\Models\Catalog\Book;
use App\Models\User;

final class PopularTopicsQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Tópicos com mais comentários (não removidos) na janela (`period` dias), em qualquer profundidade da
     * árvore. Empate: atividade mais recente. Tópico sem comentário na janela não entra.
     *
     * @param PopularDTO $dto
     * @return list<PopularTopicDTO>
     */
    public function get(PopularDTO $dto): array {
        $rows = $this->graph->read(<<<'CYPHER'
            MATCH (c:Comment) WHERE c.created_at >= $since AND c.deleted_at IS NULL
            WITH c.topic_id AS topic_id, count(*) AS score
            MATCH (t:Topic:Node {id: topic_id})
            RETURN t {.*} AS topic, score
            ORDER BY score DESC, t.last_activity_at DESC, t.id DESC
            LIMIT $limit
            CYPHER, ['since' => graph_timestamp($dto->period->since()), 'limit' => $dto->limit]);

        $topics = array_map(fn(array $row) => TopicDTO::fromGraph($row['topic']), $rows);
        $titles = Book::titlesFor(array_values(array_filter(array_map(fn(TopicDTO $topic) => $topic->book_id, $topics))));
        $urls = User::avatarUrlsFor(array_map(fn(TopicDTO $topic) => $topic->author_id, $topics));

        return array_map(
            fn(TopicDTO $topic, array $row) => new PopularTopicDTO(
                topic: $topic->withBookTitle($titles)->withAuthorAvatar($urls),
                score: (int)$row['score'],
            ),
            $topics,
            $rows
        );
    }
}
