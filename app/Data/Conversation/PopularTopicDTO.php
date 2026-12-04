<?php

namespace App\Data\Conversation;

/**
 * Tópico na lista de populares: `score` = comentários (não removidos) feitos nele na janela.
 */
final class PopularTopicDTO {

    public function __construct(
        public TopicDTO $topic,
        public int      $score,
    ) {
    }
}
