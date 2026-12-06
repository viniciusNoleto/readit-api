<?php

namespace App\Models\Catalog;

use App\Models\Concerns\FindsOrFailsByKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avaliação de um livro por um usuário (nota de 1 a 5 e texto opcional). Não é conversa: não tem
 * comentários nem respostas.
 *
 * @property int $rating
 */
class Review extends Model {

    use FindsOrFailsByKey, HasFactory;

    /** Relações de toda resposta de avaliação (`ReviewResource`). */
    public const RESPONSE_RELATIONS = ['user:id,name,avatar_path', 'book:id,title,author,cover_url'];

    protected $table = 'reviews';

    protected $fillable = [
        'user_id',
        'book_id',
        'rating',
        'body',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'rating' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo {
        return $this->belongsTo(Book::class, 'book_id', 'id');
    }
}
