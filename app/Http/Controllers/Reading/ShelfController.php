<?php

namespace App\Http\Controllers\Reading;

use App\Actions\Reading\Shelf\DeleteShelfItemAction;
use App\Actions\Reading\Shelf\SaveShelfItemAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Reading\ListShelfDTO;
use App\Data\Reading\SaveShelfItemDTO;
use App\Http\Requests\Shelf\SaveShelfItemRequest;
use App\Http\Resources\Reading\ShelfItemResource;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use App\Queries\Reading\ListShelfQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Estante do leitor: lendo, quero ler e lido (uma prateleira por livro). Pública no perfil.
 */
class ShelfController extends BaseController {

    /**
     * Onde o livro está na estante do usuário logado (404 se fora da estante).
     *
     * @param Request $request
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function mine(Request $request, string $book_id): JsonResponse|Response {
        try {
            $item = ShelfItem::query()->with(ShelfItem::RESPONSE_RELATIONS)
                ->where('user_id', $request->user()->id)
                ->where('book_id', parse_id($book_id) ?? 0)
                ->first() ?? throw new ModelNotFoundException('messages.shelves.not_found');

            return self::successResponse(data: ShelfItemResource::make($item));
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.shelves.fetch_error');
        }
    }

    /**
     * Põe o livro na prateleira pedida, tirando das outras.
     *
     * @param SaveShelfItemRequest $request
     * @param SaveShelfItemAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function update(SaveShelfItemRequest $request, SaveShelfItemAction $action, string $book_id): JsonResponse|Response {
        try {
            $dto = SaveShelfItemDTO::fromRequest($request);

            return self::successResponse(
                data: ShelfItemResource::make($action->handle($book_id, $dto, $request->user())),
                message: "messages.shelves.saved_{$dto->status->value}"
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.shelves.save_error');
        }
    }

    /**
     * @param Request $request
     * @param DeleteShelfItemAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function destroy(Request $request, DeleteShelfItemAction $action, string $book_id): JsonResponse|Response {
        try {
            $action->handle($book_id, $request->user());

            return self::successResponse(message: 'messages.shelves.removed');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.shelves.delete_error');
        }
    }

    /**
     * A estante de um perfil (público), `?status=` para uma prateleira.
     *
     * @param Request $request
     * @param ListShelfQuery $query
     * @param string $user_id
     * @return JsonResponse|Response
     */
    public function byUser(Request $request, ListShelfQuery $query, string $user_id): JsonResponse|Response {
        try {
            $user = User::findOrFailByKey($user_id, 'messages.users.not_found');
            $paginator = $query->get(ListShelfDTO::fromRequest($request), $user->id);

            return self::successResponse(
                data: self::paginated($paginator, ShelfItemResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.shelves.fetch_error');
        }
    }
}
