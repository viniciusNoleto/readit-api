<?php

namespace App\Actions\Conversation\Topic;

use App\Base\Graph\Graph;
use App\Base\Graph\GraphTransaction;
use App\Data\Conversation\CreateTopicDTO;
use App\Data\Conversation\TopicDTO;
use App\Exceptions\ApiException;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class CreateTopicAction {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Cria a raiz de uma conversa no grafo (`(:Topic:Node)`). Todo tópico é público.
     *
     * Com `book_id`, o livro (Postgres) é travado com `FOR KEY SHARE` numa transação que só termina depois
     * do commit no Neo4j: a exclusão do livro (`FOR UPDATE`) espera, e quando conta os tópicos já enxerga
     * este. Livro inexistente (ou excluído antes) → 422 `messages.topics.book_not_found`. A transação do
     * Postgres não grava nada, então não há escrita a desfazer se o commit dela falhar depois do grafo.
     * Ver docs/consistency.md.
     *
     * @param CreateTopicDTO $dto
     * @param User $author
     * @return TopicDTO
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(CreateTopicDTO $dto, User $author): TopicDTO {
        if ($dto->book_id === null) {
            return $this->create($dto, $author);
        }

        return DB::transaction(function () use ($dto, $author) {
            $book = Book::query()->whereKey($dto->book_id)->lockedAgainstDeletion()->first(['id', 'title'])
                ?? throw new ApiException('messages.topics.book_not_found');

            return $this->create($dto, $author)->withBookTitle([$book->id => $book->title]);
        }, attempts: config('database.transaction_attempts'));
    }

    /**
     * @param CreateTopicDTO $dto
     * @param User $author
     * @return TopicDTO
     * @throws Throwable
     */
    private function create(CreateTopicDTO $dto, User $author): TopicDTO {
        $now = graph_timestamp();

        $rows = $this->graph->transaction(fn(GraphTransaction $tx) => $tx->run(<<<'CYPHER'
            CREATE (t:Topic:Node {
                id: $id, title: $title, body: $body, book_id: $book_id,
                author_id: $author_id, author_name: $author_name,
                created_at: $now, last_activity_at: $now, replies_count: 0, comments_count: 0
            })
            RETURN t {.*} AS topic
            CYPHER, [
            'id' => (string)Str::uuid7(),
            'title' => $dto->title,
            'body' => $dto->body,
            'book_id' => $dto->book_id,
            'author_id' => $author->id,
            'author_name' => $author->name,
            'now' => $now,
        ]));

        return TopicDTO::fromGraph($rows[0]['topic'])->withAuthorAvatar([$author->id => $author->avatarUrl()]);
    }
}
