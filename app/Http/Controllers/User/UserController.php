<?php

namespace App\Http\Controllers\User;

use App\Base\Http\Controllers\BaseController;
use App\Data\Common\ListPageDTO;
use App\Http\Resources\Catalog\ReviewResource;
use App\Http\Resources\User\UserProfileResource;
use App\Models\User;
use App\Queries\Catalog\ListReviewsQuery;
use App\Queries\User\GetUserProfileQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Perfil público de um usuário e as avaliações que ele fez.
 */
class UserController extends BaseController {

    /**
     * Perfil público: nome, contagens de avaliações, tópicos e comentários (sem e-mail).
     *
     * @param GetUserProfileQuery $query
     * @param string $user_id
     * @return JsonResponse|Response
     */
    public function show(GetUserProfileQuery $query, string $user_id): JsonResponse|Response {
        try {
            return self::successResponse(data: UserProfileResource::make($query->get($user_id)));
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.users.fetch_error');
        }
    }

    /**
     * Tudo o que o usuário avaliou, paginado.
     *
     * @param Request $request
     * @param ListReviewsQuery $query
     * @param string $user_id
     * @return JsonResponse|Response
     */
    public function reviews(Request $request, ListReviewsQuery $query, string $user_id): JsonResponse|Response {
        try {
            $user = User::findOrFailByKey($user_id, 'messages.users.not_found');
            $paginator = $query->get(ListPageDTO::fromRequest($request), user_id: $user->id);

            return self::successResponse(
                data: self::paginated($paginator, ReviewResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.fetch_error');
        }
    }

    /**
     * A foto do perfil, pública como o perfil. A URL leva a versão (`?v=`, o nome do arquivo): a resposta pode ficar
     * em cache por um ano. Sem foto (ou arquivo sumido) → 404.
     *
     * @param string $user_id
     * @return Response
     */
    public function avatar(string $user_id): Response {
        try {
            $user = User::findOrFailByKey($user_id, 'messages.users.not_found');
            $disk = Storage::disk('local');

            if (!$user->avatar_path || !$disk->exists($user->avatar_path)) {
                return self::errorResponse('messages.users.avatar_not_found', 404);
            }

            return $disk->response($user->avatar_path, headers: ['Cache-Control' => 'public, max-age=31536000, immutable']);
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.users.fetch_error');
        }
    }
}
