<?php

namespace App\Http\Controllers\Reading;

use App\Actions\Reading\ReadingGoal\DeleteReadingGoalAction;
use App\Actions\Reading\ReadingGoal\SaveReadingGoalAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Reading\DeleteReadingGoalDTO;
use App\Data\Reading\SaveReadingGoalDTO;
use App\Http\Requests\ReadingGoal\DeleteReadingGoalRequest;
use App\Http\Requests\ReadingGoal\SaveReadingGoalRequest;
use App\Http\Resources\Reading\ReadingGoalResource;
use App\Models\Reading\ReadingGoal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Meta de leitura do usuário logado: diária, semanal ou mensal, em versões que valem de um dia em diante.
 */
class ReadingGoalController extends BaseController {

    /**
     * A meta do usuário logado: `current` (a versão em vigor, ou `null`) e `history`, todas as versões em ordem
     * de início, para o app conferir cada período passado com a meta que valia nele.
     *
     * @param Request $request
     * @return JsonResponse|Response
     */
    public function show(Request $request): JsonResponse|Response {
        try {
            $history = ReadingGoal::query()
                ->where('user_id', $request->user()->id)
                ->orderBy('starts_on')
                ->get();

            $current = $history->first(fn(ReadingGoal $goal) => $goal->ends_on === null);

            return self::successResponse(data: [
                'current' => $current ? ReadingGoalResource::make($current) : null,
                'history' => ReadingGoalResource::collection($history),
            ]);
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_goals.fetch_error');
        }
    }

    /**
     * Nova versão da meta, valendo de `starts_on` em diante.
     *
     * @param SaveReadingGoalRequest $request
     * @param SaveReadingGoalAction $action
     * @return JsonResponse|Response
     */
    public function update(SaveReadingGoalRequest $request, SaveReadingGoalAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ReadingGoalResource::make($action->handle(SaveReadingGoalDTO::fromRequest($request), $request->user())),
                message: 'messages.reading_goals.saved'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_goals.save_error');
        }
    }

    /**
     * A meta deixa de valer em `ends_on` (404 sem meta em vigor).
     *
     * @param DeleteReadingGoalRequest $request
     * @param DeleteReadingGoalAction $action
     * @return JsonResponse|Response
     */
    public function destroy(DeleteReadingGoalRequest $request, DeleteReadingGoalAction $action): JsonResponse|Response {
        try {
            $action->handle(DeleteReadingGoalDTO::fromRequest($request), $request->user());

            return self::successResponse(message: 'messages.reading_goals.deleted');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_goals.delete_error');
        }
    }
}
