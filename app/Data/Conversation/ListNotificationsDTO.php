<?php

namespace App\Data\Conversation;

use App\Data\Common\ListPageDTO;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * Query string das notificações: `unread` (`1` = só as não lidas), `page`, `per_page`.
 */
class ListNotificationsDTO extends Data {

    public function __construct(
        public bool $unread,
        public int  $page,
        public int  $per_page,
    ) {
    }

    /**
     * @param Request $request
     * @return ListNotificationsDTO
     */
    public static function fromRequest(Request $request): ListNotificationsDTO {
        $page = ListPageDTO::fromRequest($request);

        return new self(
            unread: $request->boolean('unread'),
            page: $page->page,
            per_page: $page->per_page,
        );
    }
}
