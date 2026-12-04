<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Neo4j (tópicos e árvore de comentários)
    |--------------------------------------------------------------------------
    |
    | O grafo guarda só as conversas: (:Topic:Node) é a raiz e cada comentário
    | é um (:Comment:Node) ligado ao pai por [:REPLIES_TO]. O resto (usuários,
    | livros, avaliações, notificações) fica no Postgres. Acesso sempre por
    | `App\Base\Graph\Graph`.
    |
    */

    'uri' => env('NEO4J_URI', 'bolt://neo4j:7687'),

    'username' => env('NEO4J_USERNAME', 'neo4j'),

    'password' => env('NEO4J_PASSWORD', ''),

    // Servidor dos testes (tests/TestCase.php troca `uri` por este e o grafo dele é apagado a cada teste).
    'testing_uri' => env('NEO4J_TESTING_URI', 'bolt://neo4j-testing:7687'),

    // Quantas vezes uma transação é repetida em erro transitório (deadlock no grafo) antes do 409.
    'transaction_attempts' => (int)env('NEO4J_TRANSACTION_ATTEMPTS', 3),

    // Tempo máximo de uma transação (segundos), o equivalente ao `statement_timeout` do Postgres.
    'timeout_seconds' => (float)env('NEO4J_TIMEOUT_SECONDS', 30),

    // A conexão Bolt fica no pool do processo (worker do Octane, fila) entre requisições. Parada há mais que
    // isto (segundos), é testada (RESET) antes de ser reaproveitada: não usa um socket que o Neo4j já fechou.
    'liveness_check_seconds' => (float)env('NEO4J_LIVENESS_CHECK_SECONDS', 60),

];
