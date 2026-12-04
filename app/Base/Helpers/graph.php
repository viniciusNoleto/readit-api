<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Laudis\Neo4j\Exception\Neo4jException;

if (!function_exists('parse_uuid')) {
    /**
     * Id de nó do grafo (tópico ou comentário) vindo da rota/payload: UUID em minúsculas, ou `null`
     * quando não é um UUID. Id inválido na rota vira 404, como o `parse_id` dos ids do Postgres.
     *
     * @param mixed $value
     * @return string|null
     */
    function parse_uuid(mixed $value): ?string {
        if (!is_string($value) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value)) {
            return null;
        }

        return strtolower($value);
    }
}

if (!function_exists('graph_timestamp')) {
    /**
     * Instante gravado no grafo: ISO 8601 em UTC com microssegundos (`2026-12-01T10:00:00.000000Z`), o
     * mesmo formato que o Laravel usa no JSON. Tamanho fixo, então a ordem alfabética é a cronológica:
     * `created_at >= $since` e `ORDER BY created_at` funcionam com o índice de texto.
     *
     * @param Carbon|null $moment
     * @return string
     */
    function graph_timestamp(?Carbon $moment = null): string {
        return ($moment ?? now())->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}

if (!function_exists('is_graph_transient_failure')) {
    /**
     * Erro transitório do Neo4j (classificação `TransientError`: deadlock entre transações, lock que não
     * saiu a tempo, líder indisponível). A transação já foi repetida (`Graph::transaction`, tentativas em
     * `graph.transaction_attempts`); o que chegar aqui é contenção, respondida como 409 "tente de novo".
     *
     * @param Throwable $exception
     * @return bool
     */
    function is_graph_transient_failure(Throwable $exception): bool {
        return $exception instanceof Neo4jException && $exception->getClassification() === 'TransientError';
    }
}

if (!function_exists('uuid_or_not_found')) {
    /**
     * Id de nó da rota já validado, ou 404 com a mensagem do recurso (`abc` não chega ao Cypher).
     *
     * @param mixed $value
     * @param string $message_key
     * @return string
     */
    function uuid_or_not_found(mixed $value, string $message_key): string {
        return parse_uuid($value) ?? throw new ModelNotFoundException($message_key);
    }
}
