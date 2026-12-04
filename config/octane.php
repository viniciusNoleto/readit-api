<?php

use App\Base\Octane\FlushRequestContext;
use App\Base\Octane\RollBackLeakedTransactions;
use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\TaskReceived;
use Laravel\Octane\Events\TaskTerminated;
use Laravel\Octane\Events\TickReceived;
use Laravel\Octane\Events\TickTerminated;
use Laravel\Octane\Events\WorkerErrorOccurred;
use Laravel\Octane\Events\WorkerStarting;
use Laravel\Octane\Events\WorkerStopping;
use Laravel\Octane\Listeners\CloseMonologHandlers;
use Laravel\Octane\Listeners\EnsureUploadedFilesAreValid;
use Laravel\Octane\Listeners\EnsureUploadedFilesCanBeMoved;
use Laravel\Octane\Listeners\FlushOnce;
use Laravel\Octane\Listeners\FlushTemporaryContainerInstances;
use Laravel\Octane\Listeners\FlushUploadedFiles;
use Laravel\Octane\Listeners\ReportException;
use Laravel\Octane\Listeners\StopWorkerIfNecessary;
use Laravel\Octane\Octane;

/*
|--------------------------------------------------------------------------
| Laravel Octane (RoadRunner)
|--------------------------------------------------------------------------
|
| A API roda em workers de vida longa: o framework sobe uma vez por worker e cada requisição é atendida
| num clone da aplicação (sandbox), descartado no fim. O que sobrevive de uma requisição para a outra é
| estado estático, objeto resolvido no boot e conexão (Postgres, Bolt do Neo4j, Redis). As regras para
| não vazar dado de um usuário para o próximo estão no README (Octane) e são provadas por
| tests/Octane/WorkerIsolationTest.php, que passa várias requisições de usuários diferentes pelo mesmo worker.
|
*/

return [

    'server' => env('OCTANE_SERVER', 'roadrunner'),

    // HTTPS fica no proxy reverso; a API não gera URLs absolutas.
    'https' => env('OCTANE_HTTPS', false),

    /*
    | Listeners: os do Octane zeram o estado do framework (auth, sessão, config, log, cache em memória,
    | tradutor…) a cada requisição. Os dois da casa (`App\Base\Octane`) cobrem o que o Octane não cobre:
    | - `FlushRequestContext`: `request_id`/`user_id` do `Context` zerados no **começo** de cada requisição
    |   (o Octane só os apaga no `terminate`, que não roda se o worker falhar no meio);
    | - `RollBackLeakedTransactions`: a conexão do Postgres é reaproveitada entre requisições; transação que
    |   ficou aberta (com locks e dados não commitados) é desfeita e logada antes de o próximo usuário usá-la.
    */
    'listeners' => [
        WorkerStarting::class => [
            EnsureUploadedFilesAreValid::class,
            EnsureUploadedFilesCanBeMoved::class,
        ],

        RequestReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
            ...Octane::prepareApplicationForNextRequest(),
            FlushRequestContext::class,
            RollBackLeakedTransactions::class,
        ],

        RequestHandled::class => [
            //
        ],

        // A foto do perfil chega como arquivo temporário: apagado no fim da requisição, não no fim do worker.
        RequestTerminated::class => [
            FlushUploadedFiles::class,
        ],

        TaskReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
        ],

        TaskTerminated::class => [
            //
        ],

        TickReceived::class => [
            ...Octane::prepareApplicationForNextOperation(),
        ],

        TickTerminated::class => [
            //
        ],

        OperationTerminated::class => [
            FlushOnce::class,
            FlushTemporaryContainerInstances::class,
            RollBackLeakedTransactions::class,
        ],

        OperationReleased::class => [
            //
        ],

        WorkerErrorOccurred::class => [
            ReportException::class,
            StopWorkerIfNecessary::class,
        ],

        WorkerStopping::class => [
            CloseMonologHandlers::class,
        ],
    ],

    /*
    | `warm`: resolvidos no boot do worker e compartilhados por todas as requisições dele. Só serviços sem
    | estado de usuário (os padrões do Octane). Nada da casa entra aqui: o `Graph` é resolvido por requisição
    | (o pool de conexões Bolt já é por processo, no próprio cliente do Neo4j).
    |
    | `flush`: bindings esquecidos depois de cada requisição. Singleton novo que guarde algo do usuário ou da
    | requisição precisa ser `scoped` (preferível) ou entrar aqui.
    */
    'warm' => [
        ...Octane::defaultServicesToWarm(),
    ],

    'flush' => [
        //
    ],

    // Só Swoole; a API roda no RoadRunner.
    'tables' => [],

    'cache' => [
        'rows' => 1000,
        'bytes' => 10000,
    ],

    // `--watch` precisa do chokidar (Node), que a imagem não tem: no local, `make reload` depois de editar.
    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'routes',
        'composer.lock',
        '.env',
    ],

    // MB: acima disso o worker força a coleta de lixo depois da requisição.
    'garbage' => 50,

    /*
    | Teto de uma requisição (segundos; `exec_ttl` do RoadRunner). Estourou, o RoadRunner **mata o worker**:
    | a conexão do Postgres cai com ele (transação desfeita pelo servidor) e nada da requisição interrompida
    | chega à próxima. O mesmo valor do `max_execution_time` do php.ini, acima do `statement_timeout` (30 s).
    */
    'max_execution_time' => (int)env('OCTANE_MAX_EXECUTION_TIME', 60),

    'state_file' => env('OCTANE_STATE_FILE', storage_path('logs/octane-server-state.json')),

    'roadrunner' => [
        'command' => env('OCTANE_ROADRUNNER_COMMAND', 'vendor/bin/roadrunner-worker'),
        // O `static` do RoadRunner serve arquivos de `public/` antes do PHP: restrito por lista de permissão no
        // `.rr.yaml` (sem ela, `GET /index.php` entregava o código-fonte). Fixo, sem env: não é ajuste de operação.
        'http_middleware' => 'static',
    ],

];
