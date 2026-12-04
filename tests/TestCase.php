<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase {

    /**
     * Os testes nunca tocam os bancos de desenvolvimento:
     * - Postgres: `${DB_DATABASE}_testing` (criado pelo init do Postgres e por `make recreate-testing-database`);
     * - Neo4j: o servidor `NEO4J_TESTING_URI` (o community não tem um segundo banco). O grafo dele é apagado
     *   a cada teste, então a URI de teste não pode ser a mesma da aplicação: aqui isso derruba a suíte.
     *
     * @return Application
     */
    public function createApplication() {
        $app = parent::createApplication();

        self::useTestingServices($app['config']);

        return $app;
    }

    /**
     * Troca o Postgres e o Neo4j da aplicação pelos de teste. Também usado pelo worker do Octane dos testes
     * (tests/Octane), que sobe uma segunda aplicação no mesmo processo.
     *
     * @param Repository $config
     * @return void
     */
    public static function useTestingServices(Repository $config): void {
        $connection = $config->get('database.default');
        $database = (string)$config->get("database.connections.{$connection}.database");

        if (!str_ends_with($database, '_testing')) {
            $config->set("database.connections.{$connection}.database", $database . '_testing');
        }

        $graph_uri = (string)$config->get('graph.uri');
        $testing_uri = (string)$config->get('graph.testing_uri');

        if ($testing_uri === '' || $testing_uri === $graph_uri) {
            throw new RuntimeException('NEO4J_TESTING_URI precisa apontar para um Neo4j só de testes (diferente de NEO4J_URI).');
        }

        $config->set('graph.uri', $testing_uri);
        $config->set('graph.is_testing', true);
    }
}
