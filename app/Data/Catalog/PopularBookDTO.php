<?php

namespace App\Data\Catalog;

use App\Models\Catalog\Book;

/**
 * Livro na lista de populares: `score` = avaliações + tópicos + comentários do livro na janela.
 */
final class PopularBookDTO {

    public function __construct(
        public Book $book,
        public int  $score,
        public int  $reviews,
        public int  $topics,
        public int  $comments,
    ) {
    }
}
