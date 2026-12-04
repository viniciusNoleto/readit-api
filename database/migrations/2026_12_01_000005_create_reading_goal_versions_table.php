<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    /** Invariantes de valor no banco (rule 04). Valores escritos aqui, não lidos de enum. */
    private const CHECKS = [
        'reading_goal_versions_period_valid' => "period IN ('day', 'week', 'month')",
        'reading_goal_versions_unit_valid' => "unit IN ('pages', 'minutes')",
        'reading_goal_versions_target_range' => "target >= 1 AND target <= CASE period WHEN 'day' THEN 1 WHEN 'week' THEN 7 ELSE 31 END * CASE unit WHEN 'pages' THEN 2000 ELSE 1440 END",
        'reading_goal_versions_span_valid' => 'ends_on IS NULL OR ends_on > starts_on',
    ];

    /**
     * Meta de leitura: uma por leitor (diária, semanal ou mensal, em páginas ou minutos), guardada como
     * versões: cada linha vale de `starts_on` (inclusive) até `ends_on` (exclusive; `null` = em vigor). Trocar
     * a meta fecha a versão aberta e abre outra no dia da troca; assim cada período passado é conferido com a
     * meta que valia nele. O progresso não é guardado: o app soma o diário (`reading_logs`).
     */
    public function up(): void {
        Schema::create('reading_goal_versions', function (Blueprint $table) {
            $table->id();
            // Prefixo do índice único: serve à FK.
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('period', 10);
            $table->string('unit', 10);
            $table->integer('target');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'starts_on']);
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE reading_goal_versions ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        // Uma versão em vigor por leitor.
        DB::statement('CREATE UNIQUE INDEX reading_goal_versions_one_open ON reading_goal_versions (user_id) WHERE ends_on IS NULL');
    }

    public function down(): void {
        Schema::dropIfExists('reading_goal_versions');
    }
};
