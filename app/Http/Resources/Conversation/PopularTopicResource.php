<?php

namespace App\Http\Resources\Conversation;

use App\Data\Conversation\PopularTopicDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property PopularTopicDTO $resource
 */
class PopularTopicResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'topic' => TopicResource::make($this->resource->topic),
            'score' => $this->resource->score,
        ];
    }
}
