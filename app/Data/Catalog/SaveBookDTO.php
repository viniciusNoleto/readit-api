<?php

namespace App\Data\Catalog;

use App\Http\Requests\Book\SaveBookRequest;
use Spatie\LaravelData\Data;

class SaveBookDTO extends Data {

    public function __construct(
        public string  $title,
        public string  $author,
        public ?string $isbn,
        public ?string $description,
        public ?int    $published_year,
        public ?string $cover_url,
    ) {
    }

    /**
     * Texto aparado, em branco → `null`, ISBN só com os dígitos (e o `X` final do ISBN-10, maiúsculo):
     * `978-85-359-0277-1` e `9788535902771` são o mesmo livro para o índice único.
     *
     * @param SaveBookRequest $request
     * @return SaveBookDTO
     */
    public static function fromRequest(SaveBookRequest $request): SaveBookDTO {
        $isbn = $request->validated('isbn');
        $year = $request->validated('published_year');

        return new self(
            title: trim($request->validated('title')),
            author: trim($request->validated('author')),
            isbn: is_string($isbn) ? strtoupper((string)preg_replace('/[^0-9Xx]/', '', $isbn)) : null,
            description: self::nullableText($request->validated('description')),
            published_year: $year === null ? null : (int)$year,
            cover_url: self::nullableText($request->validated('cover_url')),
        );
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private static function nullableText(mixed $value): ?string {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
