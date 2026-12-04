<?php

namespace App\Http\Resources\Reading;

use App\Models\Reading\BookNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Anotações do leitor sobre um livro.
 *
 * @mixin BookNote
 */
class BookNoteResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'book_id' => $this->book_id,
            'body' => $this->body,
            'updated_at' => $this->updated_at,
        ];
    }
}
