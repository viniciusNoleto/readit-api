<?php

namespace Tests\Octane;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Testing\TestResponse;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\CurrentApplication;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\RequestContext;
use Laravel\Octane\Testing\Fakes\FakeClient;
use Laravel\Octane\Testing\Fakes\FakeWorker;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Um worker do Octane de verdade dentro do teste: o mesmo `Worker` que o RoadRunner usa (aplicação que sobe
 * uma vez, clone por requisição, listeners de `config/octane.php`), só que com o cliente falso do próprio
 * Octane no lugar do socket. Várias requisições passam pelo **mesmo** worker, em sequência, como em produção.
 *
 * A aplicação do worker é a segunda do processo (a primeira é a do teste). O Laravel guarda algumas coisas em
 * estático (aplicação das facades, `Container::getInstance()`, conexão e eventos do Eloquent): elas apontam
 * para o worker só durante a requisição e voltam para a aplicação do teste depois, para os helpers do teste
 * (`User::factory()`, `accessToken()`) e a limpeza do `DatabaseTruncation` seguirem funcionando.
 */
final class OctaneWorker {

    /** @var list<self> workers do teste atual, fechados no `afterEach` (tests/Pest.php) */
    public static array $open = [];

    private readonly FakeWorker $worker;

    private readonly FakeClient $client;

    /** @var list<array<string, mixed>> `Context` de cada requisição, lido quando ela termina */
    public array $contexts = [];

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $logs = [];

    /**
     * @param Application $test_app
     * @param Closure(Application): void|null $configure ajuste na aplicação do worker depois do boot
     */
    public function __construct(private readonly Application $test_app, ?Closure $configure = null) {
        $this->client = new FakeClient([]);
        $this->worker = new FakeWorker(new class(base_path(), $configure) extends ApplicationFactory {

            public function __construct(string $basePath, private readonly ?Closure $configure) {
                parent::__construct($basePath);
            }

            public function bootstrap(Application $app, array $initialInstances = []): Application {
                $app = parent::bootstrap($app, $initialInstances);

                TestCase::useTestingServices($app['config']);

                if ($this->configure) {
                    ($this->configure)($app);
                }

                return $app;
            }
        }, $this->client);

        $this->worker->boot();

        $events = $this->app()['events'];
        $events->listen(RequestHandled::class, function (RequestHandled $event) {
            $this->contexts[] = $event->sandbox->make(ContextRepository::class)->all();
        });
        $events->listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logs[] = ['level' => $event->level, 'message' => $event->message, 'context' => $event->context];
        });

        $this->useApplication($this->test_app);
    }

    /**
     * A aplicação base do worker (a que é clonada a cada requisição).
     *
     * @return Application
     */
    public function app(): Application {
        return $this->worker->application();
    }

    /**
     * Uma requisição pelo worker; devolve a resposta para as asserções de sempre.
     *
     * @param string $method
     * @param string $uri
     * @param array<string, mixed> $data corpo JSON
     * @param string|null $token Bearer
     * @param array<string, string> $headers
     * @return TestResponse<Response>
     */
    public function request(string $method, string $uri, array $data = [], ?string $token = null, array $headers = []): TestResponse {
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.10'];

        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = "Bearer {$token}";
        }

        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $request = Request::create($uri, $method, [], [], [], $server, $data === [] ? null : json_encode($data));
        $responses = count($this->client->responses);

        $this->useApplication($this->app());

        try {
            $this->worker->handle($request, new RequestContext(['request' => $request]));
        } finally {
            $this->useApplication($this->test_app);
        }

        if (count($this->client->responses) === $responses) {
            throw new RuntimeException('O worker não respondeu: ' . implode(PHP_EOL, $this->client->errors));
        }

        return TestResponse::fromBaseResponse(end($this->client->responses), $request);
    }

    /**
     * Rota só deste worker (sonda), registrada como as de `routes/api.php`.
     *
     * @param string $method
     * @param string $uri
     * @param Closure $action
     * @return void
     */
    public function route(string $method, string $uri, Closure $action): void {
        $router = $this->app()['router'];
        $router->addRoute($method, $uri, $action)->middleware('api');
        $router->getRoutes()->refreshNameLookups();
    }

    /**
     * Callback do próprio Octane depois de a resposta sair e antes do `terminate` (o que lança aqui simula o
     * worker falhando nesse intervalo: o Octane registra o erro e não roda o `terminate`).
     *
     * @param Closure $callback
     * @return void
     */
    public function onRequestHandled(Closure $callback): void {
        $this->worker->onRequestHandled($callback);
    }

    /**
     * Fecha as conexões do worker (o Postgres tem limite de conexões; cada teste sobe um worker).
     *
     * @return void
     */
    public function close(): void {
        $this->useApplication($this->app());

        try {
            // Conexão por conexão: o `disconnect()` sem nome leria a config pela última sandbox, já descartada.
            foreach ($this->app()['db']->getConnections() as $connection) {
                $connection->disconnect();
            }
        } finally {
            $this->useApplication($this->test_app);
        }
    }

    /**
     * @param Application $app
     * @return void
     */
    private function useApplication(Application $app): void {
        CurrentApplication::set($app);
        Model::setConnectionResolver($app['db']);
        Model::setEventDispatcher($app['events']);
    }
}
