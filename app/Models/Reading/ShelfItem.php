<?php

namespace App\Models\Reading;

use App\Enum\Reading\ShelfStatusEnum;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Um livro na estante do leitor, numa prateleira só (lendo, quero ler ou lido). Sem linha = fora da estante.
 *
 * @property int $id
 * @property int $user_id
 * @property int $book_id
 * @property ShelfStatusEnum $status
 * @property Carbon $updated_at
 */
class ShelfItem extends Model {

    use HasFactory;

    /** Relações de toda resposta de item da estante (`ShelfItemResource`). */
    public const RESPONSE_RELATIONS = ['book:id,title,author,cover_url'];

    protected $table = 'shelf_items';

    protected $fillable = [
        'user_id',
        'book_id',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'status' => ShelfStatusEnum::class,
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
