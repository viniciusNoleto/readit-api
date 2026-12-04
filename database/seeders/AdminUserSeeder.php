<?php

namespace Database\Seeders;

use App\Actions\User\CreateAdminUserAction;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Conta de administração obrigatória da instalação (modera o catálogo de livros e os comentários), a partir
 * de `SEED_ADMIN_*` no .env. Sem as três variáveis a instalação para aqui: a API não fica sem admin.
 * Idempotente (rodar de novo não muda nada); nunca promove uma conta comum (`CreateAdminUserAction`).
 */
class AdminUserSeeder extends Seeder {

    public function run(CreateAdminUserAction $action): void {
        $admin = config('seed.admin');

        if (!$admin['name'] || !$admin['email'] || !$admin['password']) {
            throw new RuntimeException('Defina SEED_ADMIN_NAME, SEED_ADMIN_EMAIL e SEED_ADMIN_PASSWORD no .env: a instalação cria a conta admin.');
        }

        $email = mb_strtolower(trim((string)$admin['email']));
        $created = $action->handle((string)$admin['name'], $email, (string)$admin['password']);

        $this->command?->info($created ? "Admin \"{$email}\" criado." : "Admin \"{$email}\" já existe.");
    }
}
