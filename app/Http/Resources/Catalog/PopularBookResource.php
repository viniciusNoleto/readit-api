<?php

namespace App\Http\Resources\Catalog;

use App\Data\Catalog\PopularBookDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property PopularBookDTO $resource
 */
class PopularBookResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'book' => BookResource::make($this->resource->book),
            'score' => $this->resource->score,
            'activity' => [
                'reviews' => $this->resource->reviews,
                'topics' => $this->resource->topics,
                'comments' => $this->resource->comments,
            ],
        ];
    }
}
