<?php

namespace App\Base\Graph;

use Illuminate\Support\Facades\File;

/**
 * Migrations do grafo: arquivos `database/graph/*.cypher`, aplicados em ordem de nome e registrados em
 * nós `(:GraphMigration {name})`. Como as migrations do Postgres, podem mudar qualquer coisa (constraint, índice,
 * propriedade nova com default na leitura) e nunca são editadas depois de aplicadas.
 *
 * Cada instrução (separadas por `;` no fim da linha) roda sozinha, fora de transação explícita: o Neo4j
 * não mistura schema e dados numa transação. Por isso toda instrução precisa ser idempotente
 * (`IF NOT EXISTS`): se o arquivo falhar no meio, rodar de novo termina o que faltou.
 */
final class GraphMigrator {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Aplica os arquivos que ainda não rodaram e devolve os nomes aplicados.
     *
     * @return list<string>
     */
    public function migrate(): array {
        $applied = array_column($this->graph->read('MATCH (m:GraphMigration) RETURN m.name AS name'), 'name');
        $ran = [];

        foreach (File::glob(database_path('graph/*.cypher')) as $path) {
            $name = basename($path, '.cypher');

            if (in_array($name, $applied, true)) {
                continue;
            }

            foreach (self::statements((string)file_get_contents($path)) as $statement) {
                $this->graph->statement($statement);
            }

            $this->graph->statement(
                'MERGE (m:GraphMigration {name: $name}) ON CREATE SET m.applied_at = $now',
                ['name' => $name, 'now' => graph_timestamp()]
            );
            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * Instruções do arquivo, sem as linhas de comentário (`//`).
     *
     * @param string $source
     * @return list<string>
     */
    public static function statements(string $source): array {
        $lines = array_filter(
            preg_split('/\R/', $source) ?: [],
            fn(string $line) => !str_starts_with(ltrim($line), '//')
        );

        return array_values(array_filter(
            array_map('trim', preg_split('/;\s*$/m', implode("\n", $lines)) ?: []),
            fn(string $statement) => $statement !== ''
        ));
    }
}
