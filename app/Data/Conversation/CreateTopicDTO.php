<?php

namespace App\Data\Conversation;

use App\Http\Requests\Topic\CreateTopicRequest;
use Spatie\LaravelData\Data;

class CreateTopicDTO extends Data {

    public function __construct(
        public string $title,
        public string $body,
        public ?int   $book_id,
    ) {
    }

    /**
     * @param CreateTopicRequest $request
     * @return CreateTopicDTO
     */
    public static function fromRequest(CreateTopicRequest $request): CreateTopicDTO {
        $book_id = $request->validated('book_id');

        return new self(
            title: trim($request->validated('title')),
            body: trim($request->validated('body')),
            book_id: $book_id === null ? null : (int)$book_id,
        );
    }
}
