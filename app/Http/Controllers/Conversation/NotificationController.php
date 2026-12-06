<?php

namespace App\Http\Controllers\Conversation;

use App\Actions\Conversation\Notification\MarkAllNotificationsReadAction;
use App\Actions\Conversation\Notification\MarkNotificationReadAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Conversation\ListNotificationsDTO;
use App\Http\Resources\Conversation\NotificationResource;
use App\Models\Conversation\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Notificações do usuário logado. Em tempo real chegam pelo canal privado `users.{id}`.
 */
class NotificationController extends BaseController {

    /**
     * Mais recentes primeiro; `?unread=1` só as não lidas.
     *
     * @param Request $request
     * @return JsonResponse|Response
     */
    public function index(Request $request): JsonResponse|Response {
        try {
            $dto = ListNotificationsDTO::fromRequest($request);
            $paginator = Notification::query()
                ->with(Notification::RESPONSE_RELATIONS)
                ->where('user_id', $request->user()->id)
                ->when($dto->unread, fn($query) => $query->unread())
                ->orderByDesc('id')
                ->paginate(perPage: $dto->per_page, page: $dto->page);

            return self::successResponse(
                data: self::paginated($paginator, NotificationResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.notifications.fetch_error');
        }
    }

    /**
     * @param Request $request
     * @return JsonResponse|Response
     */
    public function unreadCount(Request $request): JsonResponse|Response {
        try {
            return self::successResponse(data: [
                'unread' => Notification::query()->where('user_id', $request->user()->id)->unread()->count(),
            ]);
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.notifications.fetch_error');
        }
    }

    /**
     * Só o destinatário marca (outra pessoa → 404).
     *
     * @param Request $request
     * @param MarkNotificationReadAction $action
     * @param string $notification_id
     * @return JsonResponse|Response
     */
    public function read(Request $request, MarkNotificationReadAction $action, string $notification_id): JsonResponse|Response {
        try {
            return self::successResponse(
                data: NotificationResource::make($action->handle($notification_id, $request->user())),
                message: 'messages.notifications.read'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.notifications.update_error');
        }
    }

    /**
     * @param Request $request
     * @param MarkAllNotificationsReadAction $action
     * @return JsonResponse|Response
     */
    public function readAll(Request $request, MarkAllNotificationsReadAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ['updated' => $action->handle($request->user())],
                message: 'messages.notifications.read_all'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.notifications.update_error');
        }
    }
}
