<?php

/*
| Configuração do Octane/RoadRunner que, se regredir, vaza algo sem quebrar nenhum teste de comportamento:
| o código-fonte de `public/` servido como arquivo, a RPC dos workers aberta na rede, um guard da casa fora da
| lista. O comportamento (requisições de usuários diferentes pelo mesmo worker) está em tests/Octane.
*/

use App\Base\Octane\FlushRequestContext;
use App\Base\Octane\RollBackLeakedTransactions;
use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\RequestReceived;

/**
 * Lista `chave: [".a", ".b"]` do bloco `http.static` do `.rr.yaml` (sem parser de YAML na aplicação).
 *
 * @return list<string>
 */
function roadRunnerStaticList(string $key): array {
    $yaml = file_get_contents(base_path('.rr.yaml'));
    preg_match('/^  static:\n((?:    .*\n)+)/m', $yaml, $block);
    preg_match('/^    ' . $key . ': \[(.*)\]$/m', $block[1] ?? '', $list);

    return array_map(fn(string $item) => trim($item, " \"'"), explode(',', $list[1] ?? ''));
}

it('never serves a PHP file of public/ as a static file (RoadRunner allow list)', function () {
    $allow = roadRunnerStaticList('allow');
    $forbid = roadRunnerStaticList('forbid');

    expect(config('octane.roadrunner.http_middleware'))->toBe('static')
        ->and($forbid)->toContain('.php', '.htaccess')
        ->and($allow)->not->toBeEmpty()->not->toContain('.php');

});

it('keeps the RoadRunner RPC on the loopback (only the HTTP port is reachable from the network)', function () {
    $dockerfile = file_get_contents(base_path('.docker/php/Dockerfile'));

    expect($dockerfile)->toMatch('/CMD \[.*"octane:start".*"--rpc-host=127\.0\.0\.1"/');
});

it('resets the request context and rolls back leaked transactions on every request', function () {
    $listeners = config('octane.listeners');

    expect($listeners[RequestReceived::class])->toContain(FlushRequestContext::class, RollBackLeakedTransactions::class)
        ->and($listeners[OperationTerminated::class])->toContain(RollBackLeakedTransactions::class);
});

it('shares no application class between requests (warm/flush lists)', function () {
    $own = fn(array $bindings) => array_values(array_filter($bindings, fn($binding) => is_string($binding) && str_starts_with($binding, 'App\\')));

    expect($own(config('octane.warm')))->toBe([]);
});
