<?php

namespace App\Queries\User;

use App\Base\Graph\Graph;
use App\Models\Catalog\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class GetUserProfileQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Perfil público: nome, desde quando, quantas avaliações (e a média das notas que deu), quantos
     * tópicos abriu e quantos comentários fez (não removidos). E-mail não sai no perfil.
     *
     * @param mixed $user_id id da rota (inválido → 404)
     * @return User com `reviews_count`, `rating_average`, `topics_count` e `comments_count`
     */
    public function get(mixed $user_id): User {
        $id = parse_id($user_id);
        $user = $id ? User::query()->select('users.*')->withCount('reviews')->selectSub(
            Review::query()->selectRaw('ROUND(AVG(rating)::numeric, 2)::text')->whereColumn('reviews.user_id', 'users.id'),
            'rating_average'
        )->find($id) : null;

        if (!$user) {
            throw new ModelNotFoundException('messages.users.not_found');
        }

        $rows = $this->graph->read(<<<'CYPHER'
            CALL () { MATCH (t:Topic {author_id: $id}) RETURN count(t) AS topics }
            CALL () { MATCH (c:Comment {author_id: $id}) WHERE c.deleted_at IS NULL RETURN count(c) AS comments }
            RETURN topics, comments
            CYPHER, ['id' => $user->id]);

        $user->setAttribute('topics_count', (int)$rows[0]['topics']);
        $user->setAttribute('comments_count', (int)$rows[0]['comments']);

        return $user;
    }
}
