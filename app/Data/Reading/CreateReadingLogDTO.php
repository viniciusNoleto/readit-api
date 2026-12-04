<?php

namespace App\Data\Reading;

use App\Http\Requests\ReadingLog\CreateReadingLogRequest;
use Spatie\LaravelData\Data;

class CreateReadingLogDTO extends Data {

    public function __construct(
        public int    $book_id,
        public string $read_on,
        public ?int   $pages,
        public ?int   $minutes,
    ) {
    }

    /**
     * @param CreateReadingLogRequest $request
     * @return CreateReadingLogDTO
     */
    public static function fromRequest(CreateReadingLogRequest $request): CreateReadingLogDTO {
        $pages = $request->validated('pages');
        $minutes = $request->validated('minutes');

        return new self(
            book_id: (int)$request->validated('book_id'),
            read_on: (string)$request->validated('read_on'),
            pages: $pages === null ? null : (int)$pages,
            minutes: $minutes === null ? null : (int)$minutes,
        );
    }
}
