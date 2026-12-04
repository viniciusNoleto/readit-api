<?php

namespace App\Data\Catalog;

use App\Data\Common\ListPageDTO;
use App\Enum\Catalog\BookSortEnum;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * `GET /api/books?search=&sort=&page=&per_page=`. Filtro inválido é ignorado (volta ao padrão).
 */
class ListBooksDTO extends Data {

    public function __construct(
        public ?string      $search,
        public BookSortEnum $sort,
        public int          $page,
        public int          $per_page,
    ) {
    }

    /**
     * @param Request $request
     * @return ListBooksDTO
     */
    public static function fromRequest(Request $request): ListBooksDTO {
        $page = ListPageDTO::fromRequest($request);
        $sort = $request->query('sort');

        return new self(
            search: $page->search,
            sort: (is_string($sort) ? BookSortEnum::tryFrom($sort) : null) ?? BookSortEnum::TITLE,
            page: $page->page,
            per_page: $page->per_page,
        );
    }
}
