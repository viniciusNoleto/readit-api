<?php

namespace App\Models\Conversation;

use App\Enum\Conversation\NotificationTypeEnum;
use App\Models\Concerns\FindsOrFailsByKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property NotificationTypeEnum $type
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 */
class Notification extends Model {

    use FindsOrFailsByKey;

    public const UPDATED_AT = null;

    /** O que `NotificationResource` lê: a foto atual de quem comentou (`actor_name` é cópia; a foto não). */
    public const RESPONSE_RELATIONS = ['actor:id,avatar_path'];

    protected $table = 'notifications';

    protected $fillable = [
        'user_id',
        'type',
        'actor_id',
        'actor_name',
        'topic_id',
        'topic_title',
        'comment_id',
        'parent_id',
        'excerpt',
        'read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'type' => NotificationTypeEnum::class,
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo {
        return $this->belongsTo(User::class, 'actor_id', 'id');
    }

    /**
     * @param Builder<self> $query
     */
    #[Scope]
    protected function unread(Builder $query): void {
        $query->whereNull('read_at');
    }
}
