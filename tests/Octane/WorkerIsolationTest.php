<?php

/*
| No Octane o worker atende muitos usuários, um depois do outro, sem reiniciar o PHP. Estes testes passam
| requisições de usuários diferentes (e anônimas) pelo **mesmo** worker, com os listeners de `config/octane.php`,
| e conferem que nada da anterior chega à seguinte: usuário autenticado, dado privado, contexto de log,
| assinatura de canal privado e transação aberta na conexão do Postgres.
|
| Com o servidor de verdade (RoadRunner, ~20 workers, requisições em paralelo) a mesma verificação de ponta a ponta
| está no README (Octane › Como foi verificado).
*/

use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// A garantia aqui é do próprio Octane (o `Worker` esquece os guards no fim de toda requisição, mesmo sem os
// listeners, e cada requisição é um `Request` novo): estes testes são de regressão, para uma atualização do Octane
// ou um singleton novo que guarde o usuário. Vistos passando também sem `prepareApplicationForNextRequest()`.
describe('authenticated user', function () {
    it('answers each request as its own user, and an anonymous one as nobody', function () {
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        [$ana_token, $bia_token] = [accessToken($ana), accessToken($bia)];
        $octane = octaneWorker();

        $octane->request('GET', '/api/auth/me', token: $ana_token)->assertOk()->assertJsonPath('data.user.email', $ana->email);
        $octane->request('GET', '/api/auth/me')->assertUnauthorized()->assertJsonPath('data', null);
        $octane->request('GET', '/api/auth/me', token: $bia_token)->assertOk()->assertJsonPath('data.user.email', $bia->email);
        $octane->request('GET', '/api/auth/me', token: $ana_token)->assertOk()->assertJsonPath('data.user.email', $ana->email);
    });

    it('does not keep the user of the previous request in the guard (a public route sees no one)', function () {
        // Nenhuma rota pública personaliza a resposta hoje; a sonda é a rota pública que um dia fizer isso
        // (`$request->user()` sem o middleware `auth`). O guard do Octane precisa estar vazio nela.
        $octane = octaneWorker();
        $octane->route('GET', '/api/__probe/user', fn(Request $request) => response()->json([
            'request_user' => $request->user()?->id,
            'auth_user' => Auth::id(),
        ]));
        $ana = User::factory()->create();

        $octane->request('GET', '/api/auth/me', token: accessToken($ana))->assertOk();

        $octane->request('GET', '/api/__probe/user')->assertExactJson(['request_user' => null, 'auth_user' => null]);
    });
});

describe('private data', function () {
    it('never shows the note of the previous reader to the next one', function () {
        $book = Book::factory()->create();
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        $octane = octaneWorker();

        $octane->request('PUT', "/api/books/{$book->id}/note", ['body' => 'Segredo da Ana'], accessToken($ana))->assertOk();
        $octane->request('GET', "/api/books/{$book->id}/note", token: accessToken($ana))->assertJsonPath('data.body', 'Segredo da Ana');

        $octane->request('GET', "/api/books/{$book->id}/note", token: accessToken($bia))->assertNotFound()->assertJsonPath('data', null);
        $octane->request('GET', "/api/books/{$book->id}/note")->assertUnauthorized();
    });

    it('signs only the own private channel, whoever was signed before', function () {
        $octane = octaneWorker(function ($app) {
            $app['config']->set([
                'broadcasting.default' => 'reverb',
                'broadcasting.connections.reverb.key' => 'test-key',
                'broadcasting.connections.reverb.secret' => 'test-secret',
                'broadcasting.connections.reverb.app_id' => 'test',
            ]);
            require base_path('routes/channels.php');
        });
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        $auth = fn(User $user) => ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$user->id}"];

        $octane->request('POST', '/api/broadcasting/auth', $auth($ana), accessToken($ana))->assertOk();
        $octane->request('POST', '/api/broadcasting/auth', $auth($ana), accessToken($bia))->assertForbidden();
        $octane->request('POST', '/api/broadcasting/auth', $auth($ana))->assertUnauthorized();
        $octane->request('POST', '/api/broadcasting/auth', $auth($bia), accessToken($bia))->assertOk();
    });
});

describe('log context', function () {
    it('starts every request with its own request id and without the user of the previous one', function () {
        $ana = User::factory()->create();
        $octane = octaneWorker();

        $octane->request('GET', '/api/auth/me', token: accessToken($ana), headers: ['X-Request-Id' => 'ana-request-0001'])
            ->assertHeader('X-Request-Id', 'ana-request-0001');
        $anonymous = $octane->request('GET', '/api/books');

        expect($octane->contexts[0])->toBe(['request_id' => 'ana-request-0001', 'user_id' => $ana->id])
            ->and($octane->contexts[1])->toBe(['request_id' => $anonymous->headers->get('X-Request-Id')])
            ->and($anonymous->headers->get('X-Request-Id'))->not->toBe('ana-request-0001');
    });

    it('does not carry the context over when the worker fails before terminating the request', function () {
        // O `Context` é `scoped`: resolvido dentro da requisição, morre com a sandbox. Mas um log durante o boot
        // do worker (aviso de provider, deprecação) o resolve na aplicação **base**, e aí todas as sandboxes
        // compartilham o mesmo objeto; o Octane só o apaga no `terminate`. Aqui o worker falha depois de
        // responder e antes do `terminate`: sem o `FlushRequestContext`, a próxima requisição (anônima)
        // herdava o `user_id` da Ana.
        $ana = User::factory()->create();
        $octane = octaneWorker(fn($app) => $app['log']->info('worker.booted'));
        $octane->route('GET', '/api/__probe/context', fn() => response()->json(['user_id' => context('user_id')]));
        $fail = true;
        $octane->onRequestHandled(function () use (&$fail) {
            if ($fail) {
                $fail = false;
                throw new RuntimeException('worker falhou depois de responder');
            }
        });

        $octane->request('GET', '/api/auth/me', token: accessToken($ana))->assertOk();

        $octane->request('GET', '/api/__probe/context')->assertExactJson(['user_id' => null]);
    });
});

describe('database connection', function () {
    it('rolls back a transaction left open by a request before the next one uses the connection', function () {
        $octane = octaneWorker();
        $octane->route('POST', '/api/__probe/leak', function () {
            DB::beginTransaction();
            DB::table('books')->insert(['title' => 'Nunca commitado', 'author' => 'Ninguém', 'isbn' => '9780000000001', 'created_at' => now(), 'updated_at' => now()]);
            DB::select('SELECT pg_advisory_xact_lock(42, 1)');

            return response()->json(['level' => DB::transactionLevel()]);
        });
        $octane->route('GET', '/api/__probe/transaction', fn() => response()->json([
            'level' => DB::transactionLevel(),
            'books' => DB::table('books')->where('isbn', '9780000000001')->count(),
            'lock_free' => DB::selectOne('SELECT pg_try_advisory_xact_lock(42, 1) AS free')->free,
        ]));

        $octane->request('POST', '/api/__probe/leak')->assertExactJson(['level' => 1]);

        $octane->request('GET', '/api/__probe/transaction')->assertExactJson(['level' => 0, 'books' => 0, 'lock_free' => true]);
        expect(Book::query()->where('isbn', '9780000000001')->exists())->toBeFalse()
            ->and(collect($octane->logs)->firstWhere('message', 'octane.leaked_transaction'))
            ->toMatchArray(['level' => 'error', 'context' => ['connection' => 'pgsql', 'transaction_level' => 1]]);
    });

    it('also catches a transaction opened with a raw BEGIN (outside the Laravel counter)', function () {
        $octane = octaneWorker();
        $octane->route('POST', '/api/__probe/raw-begin', function () {
            DB::unprepared('BEGIN');
            DB::table('books')->insert(['title' => 'Nunca commitado', 'author' => 'Ninguém', 'isbn' => '9780000000002', 'created_at' => now(), 'updated_at' => now()]);

            return response()->json(['level' => DB::transactionLevel()]);
        });

        // A sonda lê pela conexão do worker: se a transação tivesse vazado, ela enxergaria a própria linha.
        $octane->route('GET', '/api/__probe/raw-book', fn() => response()->json([
            'books' => DB::table('books')->where('isbn', '9780000000002')->count(),
        ]));

        $octane->request('POST', '/api/__probe/raw-begin')->assertExactJson(['level' => 0]);

        $octane->request('GET', '/api/__probe/raw-book')->assertExactJson(['books' => 0]);
        expect(collect($octane->logs)->pluck('message'))->toContain('octane.leaked_transaction');
    });

    it('keeps the same connection between requests when nothing was left open', function () {
        $octane = octaneWorker();
        $octane->route('GET', '/api/__probe/backend', fn() => response()->json(['pid' => DB::selectOne('SELECT pg_backend_pid() AS pid')->pid]));

        $first = $octane->request('GET', '/api/__probe/backend')->json('pid');
        $octane->request('GET', '/api/books')->assertOk();

        expect($octane->request('GET', '/api/__probe/backend')->json('pid'))->toBe($first)
            ->and(collect($octane->logs)->pluck('message'))->not->toContain('octane.leaked_transaction');
    });
});
