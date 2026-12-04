<?php

namespace App\Data\Conversation;

use App\Data\Common\ListPageDTO;
use App\Enum\Conversation\TopicSortEnum;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * `GET /api/topics?sort=&page=&per_page=` (e `GET /api/books/{id}/topics`, que fixa o livro).
 */
class ListTopicsDTO extends Data {

    public function __construct(
        public ?int          $book_id,
        public TopicSortEnum $sort,
        public int           $page,
        public int           $per_page,
    ) {
    }

    /**
     * @param Request $request
     * @param int|null $book_id
     * @return ListTopicsDTO
     */
    public static function fromRequest(Request $request, ?int $book_id = null): ListTopicsDTO {
        $page = ListPageDTO::fromRequest($request);
        $sort = $request->query('sort');

        return new self(
            book_id: $book_id,
            sort: (is_string($sort) ? TopicSortEnum::tryFrom($sort) : null) ?? TopicSortEnum::ACTIVITY,
            page: $page->page,
            per_page: $page->per_page,
        );
    }
}
