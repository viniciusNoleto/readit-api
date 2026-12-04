<?php

namespace App\Models\Reading;

use App\Models\Catalog\Book;
use App\Models\Concerns\FindsOrFailsByKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Uma entrada do diário de leitura: páginas e/ou minutos de um livro num dia (data local do leitor).
 *
 * @property int $user_id
 * @property Carbon $read_on
 * @property int|null $pages
 * @property int|null $minutes
 */
class ReadingLog extends Model {

    use FindsOrFailsByKey, HasFactory;

    /** Relações de toda resposta de entrada (`ReadingLogResource`). */
    public const RESPONSE_RELATIONS = ['book:id,title,author,cover_url'];

    protected $table = 'reading_logs';

    protected $fillable = [
        'user_id',
        'book_id',
        'read_on',
        'pages',
        'minutes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'read_on' => 'date',
            'pages' => 'integer',
            'minutes' => 'integer',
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
