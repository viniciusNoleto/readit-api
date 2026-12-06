<?php

namespace App\Models;

use App\Models\Catalog\Review;
use App\Models\Concerns\FindsOrFailsByKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * @property bool $is_admin
 * @property string|null $avatar_path
 * @property-read int|null $reviews_count
 * @property-read string|null $rating_average
 */
class User extends Authenticatable {

    use FindsOrFailsByKey, HasFactory;

    protected $table = 'users';

    /**
     * `is_admin` fica de fora de propósito: nenhum `create()`/`update()`/`fill()` com dados de fora consegue
     * promover alguém. Só `CreateAdminUserAction` escreve a coluna (`forceFill`); `ArchitectureTest` confere.
     * `avatar_path` também (só `SetUserAvatarAction`, com `forceFill`).
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'avatar_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * URL pública da foto (`null` sem foto). O nome do arquivo entra como versão: trocar a foto muda a URL.
     */
    public function avatarUrl(): ?string {
        return self::avatarUrlOf($this->id, $this->avatar_path);
    }

    /**
     * @param int $id
     * @param string|null $avatar_path
     * @return string|null
     */
    public static function avatarUrlOf(int $id, ?string $avatar_path): ?string {
        if (!$avatar_path) {
            return null;
        }

        return route('users.avatar', ['user_id' => $id, 'v' => pathinfo($avatar_path, PATHINFO_FILENAME)]);
    }

    /**
     * URLs das fotos de vários usuários numa consulta, para quem lê autores do grafo (que guarda só id e nome):
     * `user_id => URL`. Quem não tem foto (ou não existe mais) fica de fora; leia com `?? null`.
     *
     * @param array<int|null> $ids
     * @return array<int, string>
     */
    public static function avatarUrlsFor(array $ids): array {
        $ids = array_values(array_unique(array_filter($ids, fn($id) => $id !== null)));

        if ($ids === []) {
            return [];
        }

        $urls = [];

        foreach (DB::table('users')->whereIn('id', $ids)->whereNotNull('avatar_path')->pluck('avatar_path', 'id') as $id => $path) {
            $urls[(int)$id] = (string)self::avatarUrlOf((int)$id, (string)$path);
        }

        return $urls;
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany {
        return $this->hasMany(Review::class, 'user_id', 'id');
    }
}
