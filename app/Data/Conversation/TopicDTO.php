<?php

namespace App\Data\Conversation;

use Illuminate\Support\Carbon;

/**
 * Tópico lido do grafo: a raiz da conversa (nó `(:Topic:Node)`). `book_title` vem do Postgres (o grafo
 * guarda só o `book_id`) e é preenchido por quem lê (`withBookTitle`).
 */
final class TopicDTO {

    public function __construct(
        public string  $id,
        public string  $title,
        public string  $body,
        public ?int    $book_id,
        public ?string $book_title,
        public int     $author_id,
        public string  $author_name,
        public int     $replies_count,
        public int     $comments_count,
        public Carbon  $created_at,
        public Carbon  $last_activity_at,
    ) {
    }

    /**
     * @param array<string, mixed> $properties propriedades do nó (`t {.*}`)
     * @return TopicDTO
     */
    public static function fromGraph(array $properties): TopicDTO {
        return new self(
            id: (string)$properties['id'],
            title: (string)$properties['title'],
            body: (string)$properties['body'],
            book_id: isset($properties['book_id']) ? (int)$properties['book_id'] : null,
            book_title: null,
            author_id: (int)$properties['author_id'],
            author_name: (string)$properties['author_name'],
            replies_count: (int)($properties['replies_count'] ?? 0),
            comments_count: (int)($properties['comments_count'] ?? 0),
            created_at: Carbon::parse((string)$properties['created_at']),
            last_activity_at: Carbon::parse((string)($properties['last_activity_at'] ?? $properties['created_at'])),
        );
    }

    /**
     * @param array<int, string> $titles `book_id => título` (Book::titlesFor)
     * @return TopicDTO
     */
    public function withBookTitle(array $titles): TopicDTO {
        $this->book_title = $this->book_id !== null ? ($titles[$this->book_id] ?? null) : null;

        return $this;
    }
}
