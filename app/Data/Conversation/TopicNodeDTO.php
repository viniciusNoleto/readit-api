<?php

namespace App\Data\Conversation;

/**
 * "Onde estou" numa conversa: o tópico, o nó aberto (`null` quando é a própria raiz), o caminho da raiz até
 * ele (`ancestors`, só comentários, do mais alto ao pai) e as respostas abaixo dele, aninhadas.
 * O app assina o canal `nodes.{id do nó}` (ou do tópico, na raiz) para ver respostas novas em tempo real.
 */
final class TopicNodeDTO {

    /**
     * @param TopicDTO $topic
     * @param CommentDTO|null $node
     * @param list<CommentDTO> $ancestors
     * @param list<CommentDTO> $replies
     */
    public function __construct(
        public TopicDTO    $topic,
        public ?CommentDTO $node,
        public array       $ancestors,
        public array       $replies,
    ) {
    }
}
