<?php

use App\Actions\Auth\CreateAccessTokenAction;
use App\Base\Graph\Graph;
use App\Base\Graph\GraphMigrator;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laudis\Neo4j\Exception\Neo4jException;
use Tests\Octane\OctaneWorker;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature: requisições reais contra o Postgres `${DB_DATABASE}_testing` (transação por teste) e o Neo4j de
| testes (apagado antes de cada teste: o grafo não participa da transação do `RefreshDatabase`).
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn() => resetGraph())
    // Garantia dinâmica da árvore: depois de cada teste, contadores, caminhos e ligações dos nós precisam
    // bater com a estrutura real do grafo. Escrita que pulou uma regra quebra aqui, venha de onde vier.
    ->afterEach(fn() => expect(graphTreeViolations())->toBe([]))
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

// Concorrência: processos de verdade (pcntl_fork), cada um com a própria conexão. Os dados precisam
// estar commitados para os filhos enxergarem, então aqui é truncamento, não transação.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->beforeEach(fn() => resetGraph())
    ->afterEach(fn() => expect(graphTreeViolations())->toBe([]))
    ->in('Concurrency');

// Octane: requisições de usuários diferentes passando pelo mesmo worker (tests/Octane/OctaneWorker.php). O worker é
// uma segunda aplicação com conexão própria: os dados do teste precisam estar commitados para ele enxergar.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->beforeEach(fn() => resetGraph())
    ->afterEach(function () {
        [$workers, OctaneWorker::$open] = [OctaneWorker::$open, []];

        foreach ($workers as $worker) {
            $worker->close();
        }

        expect(graphTreeViolations())->toBe([]);
    })
    ->in('Octane');

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

/**
 * Access token válido (para `withToken`) do usuário informado ou de um novo.
 *
 * @param User|null $user
 * @return string
 */
function accessToken(?User $user = null): string {
    $user ??= User::factory()->create();

    return app(CreateAccessTokenAction::class)->handle($user->id)->token;
}

/**
 * Simula falha de banco (o endpoint deve responder 500 com a mensagem `…_error`): renomeia a
 * tabela dentro da transação do teste (o `RefreshDatabase` desfaz no rollback).
 *
 * @param string $table
 * @return void
 */
function failTable(string $table): void {
    DB::statement("ALTER TABLE {$table} RENAME TO {$table}_unavailable");
}

/**
 * PNG de verdade (cinza, `$width`×`$height`) sem o GD, que a imagem do PHP não tem: cabeçalho, IHDR, IDAT com
 * zlib e IEND. Basta para o `image`/`mimes` (conteúdo) e o `dimensions` (getimagesize) da validação.
 */
function pngFile(string $name, int $width, int $height): UploadedFile {
    $chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $rows = str_repeat("\0" . str_repeat("\x80", $width), $height);
    $png = "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
        . $chunk('IDAT', gzcompress($rows))
        . $chunk('IEND', '');

    return UploadedFile::fake()->createWithContent($name, $png);
}

/**
 * Simula o Redis fora do ar (fila, cache e locks): a conexão aponta para uma porta onde nada responde.
 * Vale só para o teste atual (a aplicação, com o config e as conexões, é recriada a cada teste).
 *
 * @return void
 */
function failRedis(): void {
    config([
        'database.redis.default.port' => 1,
        'database.redis.cache.port' => 1,
        'database.redis.default.max_retries' => 0,
        'database.redis.cache.max_retries' => 0,
    ]);
    Redis::purge('default');
    Redis::purge('cache');
}

/**
 * Esvazia o Neo4j de testes (mantém o schema e o registro das migrations do grafo) e, na primeira vez do
 * processo, aplica as migrations. Só roda contra a URI de testes (`TestCase::createApplication`).
 *
 * @return void
 */
function resetGraph(): void {
    static $migrated = false;

    if (!config('graph.is_testing') || config('graph.uri') !== config('graph.testing_uri')) {
        throw new RuntimeException('resetGraph() só roda contra o Neo4j de testes.');
    }

    $graph = app(Graph::class);

    if (!$migrated) {
        $graph->statement('MATCH (m:GraphMigration) DETACH DELETE m');
        app(GraphMigrator::class)->migrate();
        $migrated = true;
    }

    $graph->statement('MATCH (n:Node) DETACH DELETE n');
}

/**
 * Nós da árvore que não batem com a estrutura real do grafo. Para cada comentário: exatamente um pai
 * (`REPLIES_TO`), o `parent_id` é esse pai, `path` = caminho do pai + o pai, `depth` = tamanho do caminho,
 * `topic_id`/`book_id` iguais aos do tópico. Para cada nó: `replies_count` = filhos de verdade. Para cada
 * tópico: `comments_count` = comentários com o `topic_id` dele. O teste "detects a counter changed outside
 * the actions" (CommentTest) prova que a conferência detecta.
 * Neo4j fora do ar de propósito (teste de falha) → nada a conferir.
 *
 * @return list<array{id: string, problem: string}>
 */
function graphTreeViolations(): array {
    try {
        return app(Graph::class)->read(<<<'CYPHER'
            CALL () {
                MATCH (c:Comment) WHERE COUNT { (c)-[:REPLIES_TO]->(:Node) } <> 1
                RETURN c.id AS id, 'parent_count' AS problem
                UNION ALL
                MATCH (c:Comment)-[:REPLIES_TO]->(p:Node) WHERE p.id <> c.parent_id
                RETURN c.id AS id, 'parent_id' AS problem
                UNION ALL
                MATCH (c:Comment)-[:REPLIES_TO]->(p:Node)
                WHERE c.path <> coalesce(p.path, []) + p.id OR c.depth <> size(c.path)
                RETURN c.id AS id, 'path' AS problem
                UNION ALL
                MATCH (c:Comment) WHERE NOT EXISTS { MATCH (t:Topic:Node {id: c.topic_id}) WHERE coalesce(t.book_id, -1) = coalesce(c.book_id, -1) }
                RETURN c.id AS id, 'topic' AS problem
                UNION ALL
                MATCH (n:Node) WHERE n.replies_count <> COUNT { (:Comment)-[:REPLIES_TO]->(n) }
                RETURN n.id AS id, 'replies_count' AS problem
                UNION ALL
                MATCH (t:Topic) WHERE t.comments_count <> COUNT { (c:Comment) WHERE c.topic_id = t.id }
                RETURN t.id AS id, 'comments_count' AS problem
            }
            RETURN id, problem ORDER BY problem, id
            CYPHER);
    } catch (Throwable) {
        return [];
    }
}

/**
 * Roda `$work($worker)` em `$workers` processos paralelos (fork), todos largando no mesmo instante (marcado
 * só depois do último fork: barreira), e
 * devolve o resultado de cada um: `['ok' => true, 'value' => …]` ou
 * `['ok' => false, 'error' => classe, 'key' => chave da ApiException|null, 'sqlstate' => …]`.
 * O pai fecha as conexões (Postgres e Neo4j) antes do fork: cada filho abre as suas (um socket não pode
 * ser compartilhado entre processos). Filho que não termina em `$timeout_seconds` é morto com SIGKILL e
 * volta como `['ok' => false, 'error' => 'timeout']`: o teste falha em vez de pendurar a suíte e o CI.
 *
 * @param int $workers
 * @param Closure(int): mixed $work
 * @param int $timeout_seconds
 * @return array<int, array<string, mixed>>
 */
function runConcurrently(int $workers, Closure $work, int $timeout_seconds = 30): array {
    DB::disconnect();
    app(Graph::class)->disconnect();

    $dir = sys_get_temp_dir() . '/readit-concurrency-' . bin2hex(random_bytes(6));
    mkdir($dir);
    $go = "{$dir}/go";
    $pids = [];

    foreach (range(0, $workers - 1) as $worker) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                // Barreira: o horário da largada só existe depois do último fork. Antes ele era fixado em
                // "agora + 0,5 s" antes de criar os filhos; com a máquina sob pressão de memória (swap) um
                // fork chegou a levar ~2 s, os filhos nasciam depois do horário e `time_sleep_until()` com
                // horário no passado lançava erro (falha intermitente sem relação com o código testado).
                while (!is_file($go)) {
                    usleep(1_000);
                }

                // Filho que chega depois da largada (ainda atrasado pelo sistema) larga na hora, sem erro.
                $start_at = (float)file_get_contents($go);

                if ($start_at > microtime(true)) {
                    time_sleep_until($start_at);
                }

                $result = ['ok' => true, 'value' => $work($worker)];
            } catch (Throwable $exception) {
                $result = [
                    'ok' => false,
                    'error' => $exception::class,
                    'key' => $exception instanceof ApiException ? $exception->message_key : null,
                    'sqlstate' => $exception instanceof Neo4jException ? $exception->getNeo4jCode() : (string)$exception->getCode(),
                    'message' => $exception->getMessage(),
                ];
            }

            file_put_contents("{$dir}/{$worker}", serialize($result));
            DB::disconnect();
            // Sai sem rodar shutdown do PHPUnit/Laravel do processo pai.
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[$worker] = $pid;
    }

    // Todos os filhos existem: marca a largada um pouco à frente (tempo de todos lerem o arquivo) e publica
    // de uma vez (`rename` é atômico: nenhum filho lê o arquivo pela metade).
    $start_at = microtime(true) + 0.2;
    file_put_contents("{$go}.tmp", sprintf('%.6F', $start_at));
    rename("{$go}.tmp", $go);

    $deadline = $start_at + $timeout_seconds;
    $timed_out = [];

    while ($pids !== []) {
        foreach ($pids as $worker => $pid) {
            if (pcntl_waitpid($pid, $status, WNOHANG) !== 0) {
                unset($pids[$worker]);
            }
        }

        if ($pids !== [] && microtime(true) > $deadline) {
            foreach ($pids as $worker => $pid) {
                posix_kill($pid, SIGKILL);
                pcntl_waitpid($pid, $status);
                $timed_out[] = $worker;
            }

            $pids = [];
        }

        usleep(10_000);
    }

    $results = [];

    foreach (range(0, $workers - 1) as $worker) {
        $results[$worker] = in_array($worker, $timed_out, true)
            ? ['ok' => false, 'error' => 'timeout']
            : (unserialize((string)@file_get_contents("{$dir}/{$worker}")) ?: ['ok' => false, 'error' => 'no result']);
        @unlink("{$dir}/{$worker}");
    }

    @unlink($go);
    @rmdir($dir);

    return $results;
}

/**
 * Roda `$callback` com uma tentativa só por transação, no Postgres e no Neo4j: um deadlock deixa de ser
 * absorvido pelo retry e aparece no resultado do processo. É assim que os testes de concorrência provam
 * "não há ciclo de locks".
 *
 * @template T
 * @param Closure(): T $callback
 * @return T
 */
function withoutTransactionRetries(Closure $callback): mixed {
    $attempts = [config('database.transaction_attempts'), config('graph.transaction_attempts')];
    config(['database.transaction_attempts' => 1, 'graph.transaction_attempts' => 1]);

    try {
        return $callback();
    } finally {
        config(['database.transaction_attempts' => $attempts[0], 'graph.transaction_attempts' => $attempts[1]]);
    }
}

/**
 * Cria um tópico pelo endpoint (o caminho real, com as regras e o lock do livro) e devolve o `data`.
 *
 * @param User $author
 * @param array<string, mixed> $payload
 * @return array<string, mixed>
 */
function createTopic(User $author, array $payload = []): array {
    $data = test()->withToken(accessToken($author))
        ->postJson('/api/topics', [...['title' => 'Vale a pena reler?', 'body' => 'O que vocês acharam do final?'], ...$payload])
        ->assertCreated()
        ->json('data');
    test()->withoutToken();

    return $data;
}

/**
 * Responde um nó do tópico pelo endpoint (`$parent_id` nulo = a raiz) e devolve o `data` do comentário.
 *
 * @param User $author
 * @param string $topic_id
 * @param string|null $parent_id
 * @param string $body
 * @return array<string, mixed>
 */
function reply(User $author, string $topic_id, ?string $parent_id = null, string $body = 'Concordo!'): array {
    $data = test()->withToken(accessToken($author))
        ->postJson("/api/topics/{$topic_id}/comments", ['parent_id' => $parent_id, 'body' => $body])
        ->assertCreated()
        ->json('data');
    test()->withoutToken();

    return $data;
}

/**
 * Um worker do Octane (o mesmo loop do RoadRunner) para passar várias requisições em sequência. Fechado no fim
 * do teste.
 *
 * @param Closure(Application): void|null $configure ajuste na aplicação do worker depois do boot
 * @return OctaneWorker
 */
function octaneWorker(?Closure $configure = null): OctaneWorker {
    return OctaneWorker::$open[] = new OctaneWorker(app(), $configure);
}
