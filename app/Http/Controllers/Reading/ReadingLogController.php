<?php

namespace App\Http\Controllers\Reading;

use App\Actions\Reading\ReadingLog\CreateReadingLogAction;
use App\Actions\Reading\ReadingLog\DeleteReadingLogAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Reading\CreateReadingLogDTO;
use App\Data\Reading\ReadingRangeDTO;
use App\Http\Requests\ReadingLog\CreateReadingLogRequest;
use App\Http\Resources\Reading\ReadingDiaryResource;
use App\Http\Resources\Reading\ReadingLogResource;
use App\Queries\Reading\ListReadingLogsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Diário de leitura: pessoal, só o próprio leitor vê e apaga.
 */
class ReadingLogController extends BaseController {

    /**
     * O diário do usuário logado num intervalo de dias (`from`, `to`; padrão: o mês corrente), com os
     * totais do intervalo.
     *
     * @param Request $request
     * @param ListReadingLogsQuery $query
     * @return JsonResponse|Response
     */
    public function index(Request $request, ListReadingLogsQuery $query): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ReadingDiaryResource::make($query->get(ReadingRangeDTO::fromRequest($request), $request->user()))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_logs.fetch_error');
        }
    }

    /**
     * Registra uma leitura; o livro vai para "lendo" na estante, exceto se já está em "lido".
     *
     * @param CreateReadingLogRequest $request
     * @param CreateReadingLogAction $action
     * @return JsonResponse|Response
     */
    public function store(CreateReadingLogRequest $request, CreateReadingLogAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ReadingLogResource::make($action->handle(CreateReadingLogDTO::fromRequest($request), $request->user())),
                message: 'messages.reading_logs.created',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_logs.create_error');
        }
    }

    /**
     * @param Request $request
     * @param DeleteReadingLogAction $action
     * @param string $reading_log_id
     * @return JsonResponse|Response
     */
    public function destroy(Request $request, DeleteReadingLogAction $action, string $reading_log_id): JsonResponse|Response {
        try {
            $action->handle($reading_log_id, $request->user());

            return self::successResponse(message: 'messages.reading_logs.deleted');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reading_logs.delete_error');
        }
    }
}
