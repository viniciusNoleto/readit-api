<?php

namespace App\Queries\Catalog;

use App\Data\Catalog\ListBooksDTO;
use App\Models\Catalog\Book;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListBooksQuery {

    /**
     * Catálogo paginado, com busca (título, autor, ISBN) e ordem (`title`, `recent`, `rating`, `reviews`).
     *
     * @param ListBooksDTO $dto
     * @return LengthAwarePaginator<int, Book>
     */
    public function get(ListBooksDTO $dto): LengthAwarePaginator {
        return Book::query()
            ->select('books.*')
            ->withRatings()
            ->search($dto->search)
            ->sortedBy($dto->sort)
            ->paginate(perPage: $dto->per_page, page: $dto->page);
    }
}
