<?php

namespace App\Actions\Auth;

use App\Data\Auth\RegisterDTO;
use App\Data\Auth\SessionDTO;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RegisterAction {

    public function __construct(
        private readonly CreateAccessTokenAction  $createAccessToken,
        private readonly CreateRefreshTokenAction $createRefreshToken
    ) {
    }

    /**
     * Cadastro público: cria a conta (usuário comum, sem confirmação de e-mail por enquanto) e já devolve
     * a sessão, como o login. Conta e tokens na mesma transação: se a emissão falhar, a conta não fica
     * criada e a nova tentativa do cliente não esbarra em "e-mail já cadastrado".
     *
     * E-mail repetido → 409 `messages.auth.email_taken`, decidido pelo índice único (sem `exists()` antes:
     * dois cadastros simultâneos com o mesmo e-mail criam uma conta só). Isso revela que o e-mail tem
     * conta; é o custo de cadastro sem e-mail transacional, contido pelo rate limit (`throttle:register`).
     *
     * @param RegisterDTO $dto
     * @return SessionDTO
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(RegisterDTO $dto): SessionDTO {
        try {
            return DB::transaction(function () use ($dto) {
                $user = User::create([
                    'name' => $dto->name,
                    'email' => $dto->email,
                    'password' => $dto->password,
                ]);

                $refresh_token = $this->createRefreshToken->handle($user->id);

                return new SessionDTO(
                    user: $user->refresh(),
                    access_token: $this->createAccessToken->handle($user->id, $refresh_token->family_id),
                    refresh_token: $refresh_token
                );
            }, attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_unique_violation($exception)) {
                throw new ApiException('messages.auth.email_taken', 409);
            }

            throw $exception;
        }
    }
}
