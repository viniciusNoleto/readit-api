<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    /** Invariantes de valor no banco (rule 04). Valores escritos aqui, não lidos de enum. */
    private const CHECKS = [
        'reading_logs_amount_present' => 'pages IS NOT NULL OR minutes IS NOT NULL',
        'reading_logs_pages_range' => 'pages IS NULL OR pages BETWEEN 1 AND 2000',
        'reading_logs_minutes_range' => 'minutes IS NULL OR minutes BETWEEN 1 AND 1440',
    ];

    /**
     * Diário de leitura: quanto um leitor leu de um livro num dia, em páginas (livro físico, e-book) e/ou
     * minutos (audiobook, ou quem conta tempo). Várias entradas no mesmo dia e livro são permitidas (uma
     * sessão de manhã e outra à noite); o calendário soma. O dia é a data local do leitor (`read_on`, sem
     * fuso), enviada pelo app. Livro excluído pela moderação leva as entradas junto (cascade).
     */
    public function up(): void {
        Schema::create('reading_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->index()->constrained('books')->cascadeOnDelete();
            $table->date('read_on');
            $table->smallInteger('pages')->nullable();
            $table->smallInteger('minutes')->nullable();
            $table->timestampsTz();

            // Calendário: as entradas de um leitor num intervalo de dias. Prefixo `user_id` serve à FK.
            $table->index(['user_id', 'read_on', 'id']);
        });

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE reading_logs ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    public function down(): void {
        Schema::dropIfExists('reading_logs');
    }
};
