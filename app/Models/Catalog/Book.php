<?php

namespace App\Models\Catalog;

use App\Enum\Catalog\BookSortEnum;
use App\Models\Concerns\FindsOrFailsByKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int|null $published_year
 * @property-read int|null $reviews_count
 * @property-read string|null $rating_average
 */
class Book extends Model {

    use FindsOrFailsByKey, HasFactory;

    protected $table = 'books';

    protected $fillable = [
        'title',
        'author',
        'isbn',
        'description',
        'published_year',
        'cover_url',
        'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'published_year' => 'integer',
        ];
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany {
        return $this->hasMany(Review::class, 'book_id', 'id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id');
    }

    /**
     * `reviews_count` e `rating_average` (média com duas casas, em texto: `"4.50"`, nunca float; `null`
     * sem avaliações). Toda resposta de livro carrega os dois.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function withRatings(Builder $query): void {
        $query->withCount('reviews')
            ->selectSub(
                Review::query()->selectRaw('ROUND(AVG(rating)::numeric, 2)::text')->whereColumn('reviews.book_id', 'books.id'),
                'rating_average'
            );
    }

    /**
     * Busca por título, autor ou ISBN (curingas do LIKE escapados).
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $search): void {
        $query->when($search, function (Builder $query, string $search) {
            $like = '%' . escape_like($search) . '%';

            $query->where(fn(Builder $query) => $query->whereLike('title', $like)
                ->orWhereLike('author', $like)
                ->orWhere('isbn', preg_replace('/[^0-9X]/i', '', $search) ?: $search));
        });
    }

    /**
     * Ordem da listagem; o `id` desempata para a paginação ser estável.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function sortedBy(Builder $query, BookSortEnum $sort): void {
        match ($sort) {
            BookSortEnum::TITLE => $query->orderBy('title'),
            BookSortEnum::RECENT => $query->orderByDesc('created_at'),
            // Alias não vale dentro de expressão no ORDER BY do Postgres: a média é recalculada aqui.
            BookSortEnum::RATING => $query->orderByRaw('(SELECT AVG(rating) FROM reviews WHERE reviews.book_id = books.id) DESC NULLS LAST')->orderByDesc('reviews_count'),
            // Mais avaliados primeiro; empate, a maior média ("Livros populares" da Home).
            BookSortEnum::REVIEWS => $query->orderByDesc('reviews_count')->orderByRaw('(SELECT AVG(rating) FROM reviews WHERE reviews.book_id = books.id) DESC NULLS LAST'),
        };

        $query->orderBy('books.id');
    }

    /**
     * Trava o livro com `FOR KEY SHARE` até o fim da transação. Quem cria um tópico do livro segura este
     * lock enquanto grava no Neo4j; a exclusão do livro (`FOR UPDATE`) espera por ele, e vice-versa. Assim
     * a exclusão nunca confere "não há tópicos" no meio da criação de um (docs/consistency.md).
     * `FOR KEY SHARE` não conflita com outro `FOR KEY SHARE` nem com o `UPDATE` comum do livro: criar
     * tópicos em paralelo e editar o livro continuam livres.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function lockedAgainstDeletion(Builder $query): void {
        $query->lock('for key share');
    }

    /**
     * Mapa `id => título` de livros, para hidratar tópicos (o grafo guarda só o `book_id`).
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public static function titlesFor(array $ids): array {
        if ($ids === []) {
            return [];
        }

        return DB::table('books')->whereIn('id', array_values(array_unique($ids)))->pluck('title', 'id')->all();
    }
}
