<?php

namespace App\Models\Reading;

use App\Enum\Reading\ReadingGoalPeriodEnum;
use App\Enum\Reading\ReadingGoalUnitEnum;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma versão da meta de leitura do leitor: diária, semanal ou mensal, em páginas ou minutos, valendo de
 * `starts_on` (inclusive) até `ends_on` (exclusive; `null` = a meta em vigor). Uma meta por leitor: trocar
 * fecha a versão aberta no dia da troca e abre outra dali em diante.
 *
 * @property int $id
 * @property int $user_id
 * @property ReadingGoalPeriodEnum $period
 * @property ReadingGoalUnitEnum $unit
 * @property int $target
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 */
class ReadingGoal extends Model {

    use HasFactory;

    protected $table = 'reading_goal_versions';

    protected $fillable = [
        'user_id',
        'period',
        'unit',
        'target',
        'starts_on',
        'ends_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'period' => ReadingGoalPeriodEnum::class,
            'unit' => ReadingGoalUnitEnum::class,
            'target' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
