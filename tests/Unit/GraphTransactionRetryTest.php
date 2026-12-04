<?php

use App\Base\Graph\Graph;
use App\Base\Traits\Response;
use Laudis\Neo4j\Databags\Neo4jError;
use Laudis\Neo4j\Exception\Neo4jException;

/*
| O que `Graph::transaction` repete. A transação é nossa (não a do cliente, que repete 3 vezes fixo):
| as tentativas vêm de `graph.transaction_attempts` e o retry é decidido pela classificação do erro.
*/

/**
 * Quantas vezes o callback rodou até a transação desistir, lançando sempre o mesmo erro.
 */
function graphRunsUntilGivingUp(string $code, int $attempts = 3): int {
    $runs = 0;

    try {
        app(Graph::class)->transaction(function () use (&$runs, $code) {
            $runs++;

            throw new Neo4jException([Neo4jError::fromMessageAndCode($code, 'simulated')]);
        }, $attempts);
    } catch (Neo4jException) {
    }

    return $runs;
}

it('retries transient errors (deadlock) up to the configured attempts', function () {
    expect(graphRunsUntilGivingUp('Neo.TransientError.Transaction.DeadlockDetected'))->toBe(3)
        ->and(graphRunsUntilGivingUp('Neo.TransientError.Transaction.DeadlockDetected', 1))->toBe(1);
});

it('does not retry client errors', function () {
    expect(graphRunsUntilGivingUp('Neo.ClientError.Schema.ConstraintValidationFailed'))->toBe(1);
});

it('takes the attempts from config when none is given (what withoutTransactionRetries changes)', function () {
    config(['graph.transaction_attempts' => 2]);
    $runs = 0;

    try {
        app(Graph::class)->transaction(function () use (&$runs) {
            $runs++;

            throw new Neo4jException([Neo4jError::fromMessageAndCode('Neo.TransientError.Transaction.DeadlockDetected', 'x')]);
        });
    } catch (Neo4jException) {
    }

    expect($runs)->toBe(2);
});

it('commits what the callback wrote and rolls back on error', function () {
    $graph = app(Graph::class);

    $graph->transaction(fn($tx) => $tx->run('CREATE (:RetryProbe:Node {id: "kept"})'));

    try {
        $graph->transaction(function ($tx) {
            $tx->run('CREATE (:RetryProbe:Node {id: "rolled-back"})');

            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(array_column($graph->read('MATCH (n:RetryProbe) RETURN n.id AS id'), 'id'))->toBe(['kept']);
    $graph->statement('MATCH (n:RetryProbe) DETACH DELETE n');
});

it('answers a transient graph failure that survived the retries with 409, not 500', function () {
    $response = Response::returnError(
        new Neo4jException([Neo4jError::fromMessageAndCode('Neo.TransientError.Transaction.DeadlockDetected', 'x')]),
        'messages.comments.create_error'
    );

    expect($response->getStatusCode())->toBe(409)
        ->and($response->getData(true)['message']['en-us'])->toBe('Another operation changed this data at the same time. Nothing was saved: try again.');
});
