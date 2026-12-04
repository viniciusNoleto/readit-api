<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class CreateAdminUserAction {

    /**
     * Cria a conta de administração da instalação (`AdminUserSeeder`, a partir de `SEED_ADMIN_*`). É o
     * **único** lugar que escreve `users.is_admin`: a coluna está fora do `$fillable` do `User` e nenhum
     * endpoint a recebe (`ArchitectureTest` confere).
     *
     * Idempotente: o admin já existente com esse e-mail fica como está. Conta **comum** com o mesmo e-mail é
     * recusada, nunca promovida: o cadastro é público, então quem registrasse o e-mail do admin antes do seed
     * viraria admin com a senha que escolheu.
     *
     * @param string $name
     * @param string $email
     * @param string $password em texto puro (mínimo 8 caracteres, como no cadastro)
     * @return bool `true` se criou, `false` se o admin já existia
     * @throws InvalidArgumentException dados inválidos
     * @throws RuntimeException e-mail de uma conta que não é admin
     * @throws Throwable
     */
    public function handle(string $name, string $email, string $password): bool {
        $name = trim($name);
        $email = mb_strtolower(trim($email));

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => 'required|string|max:150',
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|min:8|max:255',
        ]);

        if ($validator->fails()) {
            throw new InvalidArgumentException('Conta admin inválida: ' . implode(' ', $validator->errors()->all()));
        }

        return DB::transaction(function () use ($name, $email, $password) {
            $existing = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($existing) {
                if (!$existing->is_admin) {
                    throw new RuntimeException("O e-mail {$email} já pertence a uma conta que não é admin; ela não é promovida. Use outro SEED_ADMIN_EMAIL.");
                }

                return false;
            }

            $admin = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $admin->forceFill(['is_admin' => true])->save();

            return true;
        }, attempts: config('database.transaction_attempts'));
    }
}
