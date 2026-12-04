<?php

namespace App\Http\Resources\Reading;

use App\Models\Reading\ReadingLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entrada do diário com o livro resumido (carregado por `ReadingLog::RESPONSE_RELATIONS`).
 *
 * @mixin ReadingLog
 */
class ReadingLogResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'read_on' => $this->read_on->toDateString(),
            'pages' => $this->pages,
            'minutes' => $this->minutes,
            'book' => [
                'id' => $this->book->id,
                'title' => $this->book->title,
                'author' => $this->book->author,
                'cover_url' => $this->book->cover_url,
            ],
            'created_at' => $this->created_at,
        ];
    }
}
