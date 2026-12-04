<?php

namespace App\Data\Common;

use App\Enum\Common\PopularityPeriodEnum;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * Query string das listas de populares (`period`, `limit`). Como todo filtro de listagem, valor inválido
 * volta ao padrão em vez de 422.
 */
class PopularDTO extends Data {

    public const DEFAULT_LIMIT = 10;

    public const MAX_LIMIT = 50;

    public function __construct(
        public PopularityPeriodEnum $period,
        public int                  $limit,
    ) {
    }

    /**
     * @param Request $request
     * @return PopularDTO
     */
    public static function fromRequest(Request $request): PopularDTO {
        $period = $request->query('period');
        $limit = $request->query('limit');

        return new self(
            period: (is_string($period) && ctype_digit($period) ? PopularityPeriodEnum::tryFrom((int)$period) : null) ?? PopularityPeriodEnum::MONTH,
            limit: min(self::MAX_LIMIT, max(1, is_string($limit) && ctype_digit($limit) && (int)$limit > 0 ? (int)$limit : self::DEFAULT_LIMIT)),
        );
    }
}
