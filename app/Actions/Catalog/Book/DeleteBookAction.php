<?php

namespace App\Actions\Catalog\Book;

use App\Base\Graph\Graph;
use App\Exceptions\ApiException;
use App\Models\Catalog\Book;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteBookAction {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Exclusão pela moderação (rota de admin), só de livro sem conversa e sem avaliação:
     * - tópicos (no Neo4j) → 409 `messages.books.has_topics`. Não há FK entre os bancos: a linha do livro é
     *   travada com `FOR UPDATE` **antes** de contar os tópicos, e a criação de tópico segura `FOR KEY SHARE`
     *   nela enquanto grava no grafo (`CreateTopicAction`). Uma espera a outra: ou a exclusão vê o tópico,
     *   ou o tópico vê o livro excluído (422). Ver docs/consistency.md;
     * - avaliações → 409 `messages.books.has_reviews` (FK restrict, 23503).
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @return void
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $book_id): void {
        $id = parse_id($book_id) ?? throw new ModelNotFoundException('messages.books.not_found');

        try {
            DB::transaction(function () use ($id) {
                $book = Book::query()->whereKey($id)->lockForUpdate()->first()
                    ?? throw new ModelNotFoundException('messages.books.not_found');

                $topics = $this->graph->read('MATCH (t:Topic {book_id: $book_id}) RETURN count(t) AS total', ['book_id' => $id]);

                if ((int)$topics[0]['total'] > 0) {
                    throw new ApiException('messages.books.has_topics', 409);
                }

                $book->delete();
            }, attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_foreign_key_violation($exception)) {
                throw new ApiException('messages.books.has_reviews', 409);
            }

            throw $exception;
        }
    }
}
