<?php

namespace App\Data\Conversation;

use Illuminate\Support\Carbon;

/**
 * Comentário lido do grafo (nó `(:Comment:Node)`). `path` são os ids da raiz (o tópico) até o pai, nessa
 * ordem; `depth` = tamanho do caminho (resposta direta ao tópico = 1). Comentário removido continua na
 * árvore (as respostas dele seguem penduradas nele), mas sem texto e sem autor.
 *
 * `replies` é `null` quando as respostas não foram carregadas (fora da profundidade pedida) e uma lista
 * (talvez vazia) quando foram.
 */
final class CommentDTO {

    /**
     * @param list<string> $path
     * @param list<CommentDTO>|null $replies
     */
    public function __construct(
        public string  $id,
        public string  $topic_id,
        public string  $parent_id,
        public array   $path,
        public int     $depth,
        public ?string $body,
        public ?int    $author_id,
        public ?string $author_name,
        public int     $replies_count,
        public Carbon  $created_at,
        public ?Carbon $deleted_at,
        public ?array  $replies = null,
    ) {
    }

    /**
     * @param array<string, mixed> $properties propriedades do nó (`c {.*}`)
     * @return CommentDTO
     */
    public static function fromGraph(array $properties): CommentDTO {
        $deleted_at = isset($properties['deleted_at']) ? Carbon::parse((string)$properties['deleted_at']) : null;

        return new self(
            id: (string)$properties['id'],
            topic_id: (string)$properties['topic_id'],
            parent_id: (string)$properties['parent_id'],
            path: array_values(array_map('strval', (array)($properties['path'] ?? []))),
            depth: (int)$properties['depth'],
            body: $deleted_at ? null : (string)$properties['body'],
            author_id: $deleted_at ? null : (int)$properties['author_id'],
            author_name: $deleted_at ? null : (string)$properties['author_name'],
            replies_count: (int)($properties['replies_count'] ?? 0),
            created_at: Carbon::parse((string)$properties['created_at']),
            deleted_at: $deleted_at,
        );
    }
}
