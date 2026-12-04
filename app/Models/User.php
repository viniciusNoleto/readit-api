<?php

namespace App\Models;

use App\Models\Catalog\Review;
use App\Models\Concerns\FindsOrFailsByKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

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
        if (!$this->avatar_path) {
            return null;
        }

        return route('users.avatar', ['user_id' => $this->id, 'v' => pathinfo($this->avatar_path, PATHINFO_FILENAME)]);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany {
        return $this->hasMany(Review::class, 'user_id', 'id');
    }
}
