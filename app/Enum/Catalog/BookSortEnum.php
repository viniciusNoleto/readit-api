<?php

namespace App\Enum\Catalog;

/**
 * Ordenações da listagem de livros (`GET /api/books?sort=`). Valor inválido → padrão (`title`).
 */
enum BookSortEnum: string {
    case TITLE = 'title';
    case RECENT = 'recent';
    case RATING = 'rating';
    case REVIEWS = 'reviews';
}
