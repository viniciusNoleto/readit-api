<?php

namespace App\Base\Octane;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Log;
use PDO;

/**
 * No Octane a conexão do Postgres é do worker, não da requisição: a próxima requisição (de outro usuário)
 * recebe o mesmo PDO. Uma transação que ficou aberta levaria junto os locks (`FOR UPDATE`, advisory lock do
 * tópico) e os dados ainda não commitados, e o commit ou rollback de outro usuário decidiria o destino deles.
 *
 * Toda transação da casa passa por `DB::transaction` (que sempre fecha), então isto é rede de segurança: roda
 * no começo e no fim de cada requisição e, se achar transação aberta (pelo contador do Laravel ou pelo estado
 * do servidor, que pega até um `BEGIN` cru), **descarta a conexão**. O Postgres desfaz a transação e solta
 * os locks quando a sessão cai, e a próxima consulta abre uma conexão limpa (sem `SET` de sessão nem lock
 * de sessão para trás). Logado como erro: é bug a corrigir, não caminho normal.
 */
final class RollBackLeakedTransactions {

    public function handle(object $event): void {
        $app = $event->sandbox;

        if (!$app->resolved('db')) {
            return;
        }

        /** @var DatabaseManager $db */
        $db = $app->make('db');

        foreach ($db->getConnections() as $name => $connection) {
            $pdo = $connection->getRawPdo();
            $level = $connection->transactionLevel();

            if ($level === 0 && !($pdo instanceof PDO && $pdo->inTransaction())) {
                continue;
            }

            Log::error('octane.leaked_transaction', ['connection' => $name, 'transaction_level' => $level]);

            $db->purge($name);
        }
    }
}
