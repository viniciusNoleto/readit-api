<?php

namespace App\Actions\Reading\ReadingLog;

use App\Data\Reading\CreateReadingLogDTO;
use App\Enum\Reading\ShelfStatusEnum;
use App\Models\Catalog\Book;
use App\Models\Reading\ReadingLog;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateReadingLogAction {

    /**
     * Registra uma sessão de leitura no diário do usuário e, na mesma transação, põe o livro em "lendo" na
     * estante (`markAsReading`: livro em "lido" fica). Livro inexistente, ou excluído enquanto isso
     * (FK 23503) → 404.
     *
     * @param CreateReadingLogDTO $dto
     * @param User $user dono do diário
     * @return ReadingLog com o livro resumido
     * @throws Throwable
     */
    public function handle(CreateReadingLogDTO $dto, User $user): ReadingLog {
        $book = Book::findOrFailByKey($dto->book_id, 'messages.books.not_found');

        try {
            $log = DB::transaction(function () use ($dto, $user, $book) {
                $log = ReadingLog::create([
                    'user_id' => $user->id,
                    'book_id' => $book->id,
                    'read_on' => $dto->read_on,
                    'pages' => $dto->pages,
                    'minutes' => $dto->minutes,
                ]);
                self::markAsReading($user->id, $book->id);

                return $log;
            }, attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_foreign_key_violation($exception)) {
                throw new ModelNotFoundException('messages.books.not_found');
            }

            throw $exception;
        }

        return $log->load(ReadingLog::RESPONSE_RELATIONS);
    }

    /**
     * Quem registra leitura de um livro está lendo ele: entra em "lendo" (fora da estante ou em "quero ler").
     * Livro já em "lido" fica onde está: o registro pode ser do último dia, feito depois de concluir; para reler,
     * o leitor põe em "lendo". Roda dentro da transação do registro. `insertOrIgnore` (`ON CONFLICT DO NOTHING`)
     * e depois o `UPDATE` condicional: duas requisições simultâneas nunca duplicam a linha.
     *
     * @param int $user_id
     * @param int $book_id
     * @return void
     */
    private static function markAsReading(int $user_id, int $book_id): void {
        $owner = ['user_id' => $user_id, 'book_id' => $book_id];

        ShelfItem::query()->insertOrIgnore([[...$owner, 'status' => ShelfStatusEnum::READING->value, 'created_at' => now(), 'updated_at' => now()]]);
        ShelfItem::query()->where($owner)
            ->whereNot('status', ShelfStatusEnum::READ->value)
            ->update(['status' => ShelfStatusEnum::READING->value, 'updated_at' => now()]);
    }
}
