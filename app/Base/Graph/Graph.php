<?php

namespace App\Base\Graph;

use Laudis\Neo4j\Authentication\Authenticate;
use Laudis\Neo4j\ClientBuilder;
use Laudis\Neo4j\Contracts\ClientInterface;
use Laudis\Neo4j\Databags\DriverConfiguration;
use Laudis\Neo4j\Databags\TransactionConfiguration;
use Throwable;

/**
 * Único ponto de acesso ao Neo4j, o equivalente ao `DB` do Laravel para o grafo dos tópicos. As Actions e
 * Queries escrevem o Cypher delas (nada de Repository: a consulta e o lock ficam visíveis no caso de uso)
 * e recebem as linhas como arrays PHP comuns (`GraphTransaction::run`).
 *
 * Por que a transação é nossa e não o `writeTransaction` do cliente: o cliente repete erro transitório
 * 3 vezes, fixo, sem como desligar. Aqui as tentativas vêm de `graph.transaction_attempts` (os testes de
 * concorrência rodam com 1, para um deadlock aparecer em vez de ser absorvido) e o retry é decidido pela
 * classificação do erro (`TransientError`), não pelo texto. O que sobra vira 409 no `Response`.
 *
 * A conexão é aberta na primeira consulta. `disconnect()` descarta o cliente: os testes de concorrência
 * chamam antes do `fork`, para cada processo abrir o próprio socket.
 *
 * No Octane o `Graph` é resolvido por requisição, mas o pool de sockets do cliente é estático (um por
 * processo, por URI e credencial): a conexão é reaproveitada entre requisições. Ela não carrega nada do
 * usuário porque toda transação começa e termina dentro de `transaction()` (commit ou rollback, sempre) e a
 * credencial é a da aplicação, a mesma para todos.
 */
final class Graph {

    private ?ClientInterface $client = null;

    /**
     * Transação de escrita: `$callback` recebe a transação, o commit é feito no fim e qualquer exceção
     * desfaz tudo. Em erro transitório (deadlock entre transações do grafo) a transação inteira é
     * repetida, até `$attempts` vezes. Como no `DB::transaction`, o callback não pode ter efeito externo
     * (fila, broadcast, HTTP): ele pode rodar mais de uma vez.
     *
     * @template T
     * @param callable(GraphTransaction): T $callback
     * @param int|null $attempts padrão: `graph.transaction_attempts`
     * @return T
     * @throws Throwable
     */
    public function transaction(callable $callback, ?int $attempts = null): mixed {
        $attempts = max(1, $attempts ?? (int)config('graph.transaction_attempts'));

        for ($attempt = 1; ; $attempt++) {
            $transaction = $this->client()->beginTransaction(
                config: TransactionConfiguration::create(timeout: (float)config('graph.timeout_seconds'))
            );

            try {
                $result = $callback(new GraphTransaction($transaction));
                $transaction->commit();

                return $result;
            } catch (Throwable $exception) {
                if (!$transaction->isFinished()) {
                    try {
                        $transaction->rollback();
                    } catch (Throwable) {
                        // A transação já foi encerrada pelo servidor (deadlock, timeout): nada a desfazer.
                    }
                }

                if ($attempt >= $attempts || !is_graph_transient_failure($exception)) {
                    throw $exception;
                }

                usleep(random_int(20_000, 100_000) * $attempt);
            }
        }
    }

    /**
     * Leitura numa transação própria (auto-commit).
     *
     * @param string $cypher
     * @param array<string, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    public function read(string $cypher, array $parameters = []): array {
        return GraphTransaction::rows($this->client()->run($cypher, $parameters));
    }

    /**
     * Comando de schema (constraint, índice) ou manutenção, fora de transação explícita: o Neo4j não
     * aceita schema e dados na mesma transação.
     *
     * @param string $cypher
     * @param array<string, mixed> $parameters
     * @return void
     */
    public function statement(string $cypher, array $parameters = []): void {
        $this->client()->run($cypher, $parameters);
    }

    /**
     * Fecha o cliente atual; a próxima consulta abre outro.
     *
     * @return void
     */
    public function disconnect(): void {
        $this->client = null;
    }

    /**
     * @return ClientInterface
     */
    private function client(): ClientInterface {
        return $this->client ??= ClientBuilder::create()
            ->withDriver(
                'default',
                (string)config('graph.uri'),
                Authenticate::basic((string)config('graph.username'), (string)config('graph.password'))
            )
            ->withDefaultDriver('default')
            ->withDefaultDriverConfiguration(
                DriverConfiguration::default()->withConnectionLivenessCheckTimeout((float)config('graph.liveness_check_seconds'))
            )
            ->build();
    }
}
