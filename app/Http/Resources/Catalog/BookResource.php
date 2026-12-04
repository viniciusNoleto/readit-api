<?php

namespace App\Http\Resources\Catalog;

use App\Models\Catalog\Book;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Livro. `rating_average` é texto com duas casas (`"4.50"`) ou `null` sem avaliações; `topics_count` só
 * vem no detalhe (`GET /api/books/{id}`), nas listagens é `null`.
 *
 * @mixin Book
 */
class BookResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'isbn' => $this->isbn,
            'description' => $this->description,
            'published_year' => $this->published_year,
            'cover_url' => $this->cover_url,
            'reviews_count' => (int)$this->getAttribute('reviews_count'),
            'rating_average' => $this->getAttribute('rating_average'),
            'topics_count' => $this->getAttribute('topics_count'),
            'created_by_user_id' => $this->created_by_user_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
