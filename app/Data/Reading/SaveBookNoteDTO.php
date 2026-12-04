<?php

namespace App\Data\Reading;

use App\Http\Requests\BookNote\SaveBookNoteRequest;
use Spatie\LaravelData\Data;

/**
 * O texto inteiro das anotações do leitor sobre o livro; `null` (vazio ou só espaços no corpo) apaga.
 */
class SaveBookNoteDTO extends Data {

    public function __construct(
        public ?string $body,
    ) {
    }

    /**
     * @param SaveBookNoteRequest $request
     * @return SaveBookNoteDTO
     */
    public static function fromRequest(SaveBookNoteRequest $request): SaveBookNoteDTO {
        $body = $request->validated('body');

        return new self(body: is_string($body) ? $body : null);
    }
}
