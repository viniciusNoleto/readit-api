<?php

namespace App\Base\Graph;

use Laudis\Neo4j\Contracts\TransactionInterface;
use Laudis\Neo4j\Types\CypherList;
use Laudis\Neo4j\Types\CypherMap;
use Laudis\Neo4j\Types\Node;

/**
 * Transação aberta por `Graph::transaction`. Devolve as linhas como arrays PHP (mapas e listas do Cypher
 * viram arrays; nós viram o array das propriedades), para quem consome não depender dos tipos do cliente.
 */
final class GraphTransaction {

    public function __construct(private readonly TransactionInterface $transaction) {
    }

    /**
     * @param string $cypher
     * @param array<string, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    public function run(string $cypher, array $parameters = []): array {
        return self::rows($this->transaction->run($cypher, $parameters));
    }

    /**
     * @param iterable<mixed> $result
     * @return list<array<string, mixed>>
     */
    public static function rows(iterable $result): array {
        $rows = [];

        foreach ($result as $row) {
            $rows[] = (array)self::normalize($row);
        }

        return $rows;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function normalize(mixed $value): mixed {
        if ($value instanceof Node) {
            return self::normalize($value->getProperties());
        }

        if ($value instanceof CypherMap) {
            $map = [];

            foreach ($value as $key => $item) {
                $map[$key] = self::normalize($item);
            }

            return $map;
        }

        if ($value instanceof CypherList) {
            $list = [];

            foreach ($value as $item) {
                $list[] = self::normalize($item);
            }

            return $list;
        }

        return $value;
    }
}
