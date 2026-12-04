<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ChangePasswordAction;
use App\Actions\Auth\LoginAction;
use App\Actions\Auth\LogoutAction;
use App\Actions\Auth\RefreshSessionAction;
use App\Actions\Auth\RegisterAction;
use App\Actions\User\SetUserAvatarAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Auth\ChangePasswordDTO;
use App\Data\Auth\LoginDTO;
use App\Data\Auth\RegisterDTO;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\LogoutRequest;
use App\Http\Requests\Auth\RefreshTokenRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateAvatarRequest;
use App\Http\Resources\Auth\AuthUserResource;
use App\Http\Resources\Auth\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Login e refresh devolvem os tokens no corpo (`SessionResource`); as rotas protegidas
 * recebem o access token no header `Authorization: Bearer`.
 */
class AuthController extends BaseController {

    /**
     * @param LoginRequest $request
     * @param LoginAction $action
     * @return JsonResponse|Response
     */
    public function login(LoginRequest $request, LoginAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: SessionResource::make($action->handle(LoginDTO::fromRequest($request))),
                message: 'messages.auth.logged_in'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception);
        }
    }

    /**
     * Cadastro público: cria a conta e já devolve a sessão (mesmo corpo do login).
     *
     * @param RegisterRequest $request
     * @param RegisterAction $action
     * @return JsonResponse|Response
     */
    public function register(RegisterRequest $request, RegisterAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: SessionResource::make($action->handle(RegisterDTO::fromRequest($request))),
                message: 'messages.auth.registered',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.auth.register_error');
        }
    }

    /**
     * Fora do middleware `auth`: com o access já expirado, ainda revoga o refresh_token.
     *
     * @param LogoutRequest $request
     * @param LogoutAction $action
     * @return JsonResponse|Response
     */
    public function logout(LogoutRequest $request, LogoutAction $action): JsonResponse|Response {
        try {
            $action->handle(
                access_token: $request->bearerToken(),
                refresh_token: $request->validated('refresh_token')
            );

            return self::successResponse(message: 'messages.auth.logged_out');
        } catch (Throwable $exception) {
            return self::returnError($exception);
        }
    }

    /**
     * Rota protegida: sem access token válido o middleware responde 401 (o app renova e repete).
     *
     * @param Request $request
     * @return JsonResponse|Response
     */
    public function me(Request $request): JsonResponse|Response {
        try {
            return self::successResponse(data: ['user' => AuthUserResource::make($request->user())]);
        } catch (Throwable $exception) {
            return self::returnError($exception);
        }
    }

    /**
     * Rotaciona o refresh_token e emite um access token novo.
     *
     * @param RefreshTokenRequest $request
     * @param RefreshSessionAction $action
     * @return JsonResponse|Response
     */
    public function refreshToken(RefreshTokenRequest $request, RefreshSessionAction $action): JsonResponse|Response {
        try {
            $session = $action->handle($request->validated('refresh_token'));

            if (!$session) {
                return self::errorResponse('messages.unauthorized', 401);
            }

            return self::successResponse(data: SessionResource::make($session));
        } catch (Throwable $exception) {
            return self::returnError($exception);
        }
    }

    /**
     * Troca a própria senha: encerra todas as sessões e devolve uma nova (mesmo formato do login).
     *
     * @param ChangePasswordRequest $request
     * @param ChangePasswordAction $action
     * @return JsonResponse|Response
     */
    public function changePassword(ChangePasswordRequest $request, ChangePasswordAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: SessionResource::make($action->handle($request->user(), ChangePasswordDTO::fromRequest($request))),
                message: 'messages.auth.password_changed'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.auth.password_change_error');
        }
    }

    /**
     * Foto do perfil (multipart, campo `avatar`). Devolve o usuário com o `avatar_url` novo.
     *
     * @param UpdateAvatarRequest $request
     * @param SetUserAvatarAction $action
     * @return JsonResponse|Response
     */
    public function updateAvatar(UpdateAvatarRequest $request, SetUserAvatarAction $action): JsonResponse|Response {
        try {
            $user = $action->handle($request->user(), $request->file('avatar'));

            return self::successResponse(data: ['user' => AuthUserResource::make($user)], message: 'messages.auth.avatar_updated');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.auth.avatar_error');
        }
    }

    /**
     * Remove a foto (sem foto, o app mostra a inicial). Sem foto, responde 200 do mesmo jeito.
     *
     * @param Request $request
     * @param SetUserAvatarAction $action
     * @return JsonResponse|Response
     */
    public function deleteAvatar(Request $request, SetUserAvatarAction $action): JsonResponse|Response {
        try {
            $user = $action->handle($request->user(), null);

            return self::successResponse(data: ['user' => AuthUserResource::make($user)], message: 'messages.auth.avatar_removed');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.auth.avatar_error');
        }
    }
}
