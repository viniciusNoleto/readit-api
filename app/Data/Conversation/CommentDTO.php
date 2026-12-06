<?php

namespace App\Data\Conversation;

use Illuminate\Support\Carbon;

/**
 * Comentário lido do grafo (nó `(:Comment:Node)`). `path` são os ids da raiz (o tópico) até o pai, nessa
 * ordem; `depth` = tamanho do caminho (resposta direta ao tópico = 1). Comentário removido continua na
 * árvore (as respostas dele seguem penduradas nele), mas sem texto e sem autor.
 *
 * `replies` é `null` quando as respostas não foram carregadas (fora da profundidade pedida) e uma lista
 * (talvez vazia) quando foram. `author_avatar_url` vem do Postgres (`withAuthorAvatar`), como no `TopicDTO`.
 */
final class CommentDTO {

    public ?string $author_avatar_url = null;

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

    /**
     * Ids dos autores deste comentário e das respostas carregadas abaixo dele.
     *
     * @return list<int>
     */
    public function authorIds(): array {
        $ids = $this->author_id === null ? [] : [$this->author_id];

        foreach ($this->replies ?? [] as $reply) {
            array_push($ids, ...$reply->authorIds());
        }

        return $ids;
    }

    /**
     * Preenche a foto do autor deste comentário e das respostas carregadas abaixo dele.
     *
     * @param array<int, string|null> $urls `user_id => URL` (User::avatarUrlsFor)
     * @return CommentDTO
     */
    public function withAuthorAvatar(array $urls): CommentDTO {
        $this->author_avatar_url = $this->author_id === null ? null : ($urls[$this->author_id] ?? null);

        foreach ($this->replies ?? [] as $reply) {
            $reply->withAuthorAvatar($urls);
        }

        return $this;
    }
}
