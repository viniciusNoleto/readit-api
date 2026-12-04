<?php

namespace App\Data\Conversation;

use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * Quanto da árvore abaixo do nó vem na resposta: `depth` níveis de respostas (1..5, padrão 2) e no máximo
 * `limit` respostas por nó (1..50, padrão 10, as mais antigas primeiro). O resto o app pede pela listagem
 * paginada de respostas (`replies_count` de cada nó diz quantas existem). Valor inválido → padrão.
 */
class TreeDTO extends Data {

    public const DEFAULT_DEPTH = 2;

    public const MAX_DEPTH = 5;

    public const DEFAULT_LIMIT = 10;

    public const MAX_LIMIT = 50;

    public function __construct(
        public int $depth,
        public int $limit,
    ) {
    }

    /**
     * @param Request $request
     * @return TreeDTO
     */
    public static function fromRequest(Request $request): TreeDTO {
        return new self(
            depth: self::clamp($request->query('depth'), self::DEFAULT_DEPTH, self::MAX_DEPTH),
            limit: self::clamp($request->query('limit'), self::DEFAULT_LIMIT, self::MAX_LIMIT),
        );
    }

    /**
     * @param mixed $value
     * @param int $default
     * @param int $max
     * @return int
     */
    private static function clamp(mixed $value, int $default, int $max): int {
        return min($max, is_string($value) && ctype_digit($value) && (int)$value > 0 ? (int)$value : $default);
    }
}
