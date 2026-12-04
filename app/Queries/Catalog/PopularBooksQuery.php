<?php

namespace App\Queries\Catalog;

use App\Base\Graph\Graph;
use App\Data\Catalog\PopularBookDTO;
use App\Data\Common\PopularDTO;
use App\Models\Catalog\Book;
use App\Models\Catalog\Review;

final class PopularBooksQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Livros com mais atividade na janela (`period` dias): avaliações (Postgres) + tópicos abertos sobre o
     * livro + comentários nesses tópicos (Neo4j), um ponto cada. Empate: mais avaliações, depois o id.
     * Livro sem atividade na janela não entra (a lista pode vir com menos de `limit`).
     *
     * Os dois bancos são agregados separados (um `GROUP BY book_id` em cada) e somados aqui. O custo cresce
     * com o número de livros **ativos na janela**, não com o catálogo; quando isso pesar, o próximo passo
     * é um contador por livro e dia (README › Known limitations).
     *
     * @param PopularDTO $dto
     * @return list<PopularBookDTO>
     */
    public function get(PopularDTO $dto): array {
        $since = $dto->period->since();
        $activity = [];

        $reviews = Review::query()->where('created_at', '>=', $since)
            ->groupBy('book_id')->selectRaw('book_id, COUNT(*) AS total')->pluck('total', 'book_id');

        foreach ($reviews as $book_id => $total) {
            $activity[(int)$book_id]['reviews'] = (int)$total;
        }

        $graph = $this->graph->read(<<<'CYPHER'
            CALL () {
                MATCH (t:Topic) WHERE t.book_id IS NOT NULL AND t.created_at >= $since
                RETURN t.book_id AS book_id, 'topics' AS kind, count(*) AS total
                UNION ALL
                MATCH (c:Comment) WHERE c.book_id IS NOT NULL AND c.created_at >= $since AND c.deleted_at IS NULL
                RETURN c.book_id AS book_id, 'comments' AS kind, count(*) AS total
            }
            RETURN book_id, kind, total
            CYPHER, ['since' => graph_timestamp($since)]);

        foreach ($graph as $row) {
            $activity[(int)$row['book_id']][$row['kind']] = (int)$row['total'];
        }

        $ranked = [];

        foreach ($activity as $book_id => $counts) {
            $counts += ['reviews' => 0, 'topics' => 0, 'comments' => 0];
            $ranked[$book_id] = $counts + ['score' => $counts['reviews'] + $counts['topics'] + $counts['comments']];
        }

        uksort($ranked, fn(int $a, int $b) => [$ranked[$b]['score'], $ranked[$b]['reviews'], $a] <=> [$ranked[$a]['score'], $ranked[$a]['reviews'], $b]);
        $ranked = array_slice($ranked, 0, $dto->limit, true);

        $books = Book::query()->select('books.*')->withRatings()->whereIn('books.id', array_keys($ranked))->get()->keyBy('id');
        $result = [];

        foreach ($ranked as $book_id => $counts) {
            if ($books->has($book_id)) {
                $result[] = new PopularBookDTO(
                    book: $books->get($book_id),
                    score: $counts['score'],
                    reviews: $counts['reviews'],
                    topics: $counts['topics'],
                    comments: $counts['comments'],
                );
            }
        }

        return $result;
    }
}
