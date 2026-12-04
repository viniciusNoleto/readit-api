<?php

namespace App\Http\Resources\Reading;

use App\Models\Reading\ShelfItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Livro na estante com a prateleira (carregado por `ShelfItem::RESPONSE_RELATIONS`).
 *
 * @mixin ShelfItem
 */
class ShelfItemResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'status' => $this->status->value,
            'book' => [
                'id' => $this->book->id,
                'title' => $this->book->title,
                'author' => $this->book->author,
                'cover_url' => $this->book->cover_url,
            ],
            'updated_at' => $this->updated_at,
        ];
    }
}
