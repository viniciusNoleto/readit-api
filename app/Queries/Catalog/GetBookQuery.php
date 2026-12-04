<?php

namespace App\Queries\Catalog;

use App\Base\Graph\Graph;
use App\Models\Catalog\Book;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class GetBookQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Livro com `reviews_count`, `rating_average` (Postgres) e `topics_count` (Neo4j).
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @return Book
     */
    public function get(mixed $book_id): Book {
        $id = parse_id($book_id);
        $book = $id ? Book::query()->select('books.*')->withRatings()->find($id) : null;

        if (!$book) {
            throw new ModelNotFoundException('messages.books.not_found');
        }

        $rows = $this->graph->read('MATCH (t:Topic {book_id: $id}) RETURN count(t) AS total', ['id' => $book->id]);
        $book->setAttribute('topics_count', (int)$rows[0]['total']);

        return $book;
    }
}
