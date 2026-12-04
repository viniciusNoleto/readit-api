<?php

namespace App\Http\Resources\User;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Perfil público (sem e-mail). As avaliações vêm paginadas em `GET /api/users/{id}/reviews`.
 *
 * @mixin User
 */
class UserProfileResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => $this->avatarUrl(),
            'reviews_count' => (int)$this->getAttribute('reviews_count'),
            'rating_average' => $this->getAttribute('rating_average'),
            'topics_count' => (int)$this->getAttribute('topics_count'),
            'comments_count' => (int)$this->getAttribute('comments_count'),
            'created_at' => $this->created_at,
        ];
    }
}
