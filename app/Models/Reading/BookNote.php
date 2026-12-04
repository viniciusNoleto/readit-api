<?php

namespace App\Models\Reading;

use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bloco de notas privado de um leitor sobre um livro (um por leitor e livro). Não é tópico: ninguém mais vê.
 *
 * @property int $id
 * @property int $user_id
 * @property int $book_id
 * @property string $body
 * @property Carbon $updated_at
 */
class BookNote extends Model {

    protected $table = 'book_notes';

    protected $fillable = [
        'user_id',
        'book_id',
        'body',
    ];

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
