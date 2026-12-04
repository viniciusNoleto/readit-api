<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class SetUserAvatarAction {

    /** Pasta das fotos no disco privado (`local`); servidas só por `GET /api/users/{id}/avatar`. */
    public const DIRECTORY = 'avatars';

    /**
     * Troca (ou remove, com `null`) a foto do usuário. O arquivo novo é gravado antes da transação; a coluna muda
     * dentro dela (com o usuário travado: dois envios ao mesmo tempo não deixam arquivo órfão apontado) e o
     * arquivo anterior só é apagado depois do commit. Se a transação falhar, o arquivo novo é apagado.
     *
     * @param User $user
     * @param UploadedFile|null $file
     * @return User o usuário com o `avatar_path` atual
     * @throws Throwable
     */
    public function handle(User $user, ?UploadedFile $file): User {
        $path = null;

        if ($file) {
            $path = $file->storeAs(self::DIRECTORY . '/' . $user->id, Str::random(32) . '.' . ($file->extension() ?: 'jpg'), 'local');

            if ($path === false) {
                throw new RuntimeException('Não foi possível gravar a foto do perfil.');
            }
        }

        try {
            $previous = DB::transaction(function () use ($user, $path) {
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                $previous = $locked->avatar_path;

                $locked->forceFill(['avatar_path' => $path])->save();

                return $previous;
            }, attempts: config('database.transaction_attempts'));
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if ($previous && $previous !== $path) {
            Storage::disk('local')->delete($previous);
        }

        return $user->forceFill(['avatar_path' => $path]);
    }
}
