<?php

namespace App\Http\Resources\Reading;

use App\Data\Reading\ReadingDiaryDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O diário do leitor no intervalo pedido, com os totais.
 *
 * @property ReadingDiaryDTO $resource
 */
class ReadingDiaryResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        $diary = $this->resource;

        return [
            'from' => $diary->range->from,
            'to' => $diary->range->to,
            'totals' => [
                'pages' => $diary->pages,
                'minutes' => $diary->minutes,
                'days' => $diary->days,
            ],
            'items' => ReadingLogResource::collection($diary->logs),
        ];
    }
}
