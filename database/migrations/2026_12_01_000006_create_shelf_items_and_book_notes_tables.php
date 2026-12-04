<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    /**
     * Estante do leitor: cada livro numa prateleira só por vez (lendo, quero ler ou lido; índice único por
     * leitor e livro), mostrada no perfil. Anotações: um bloco de notas privado por leitor e livro. Livro
     * excluído pela moderação leva os dois junto (cascade), como o diário.
     */
    public function up(): void {
        Schema::create('shelf_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->index()->constrained('books')->cascadeOnDelete();
            $table->string('status', 20);
            $table->timestampsTz();

            $table->unique(['user_id', 'book_id']);
            // Perfil: uma prateleira de um leitor, mexida por último primeiro.
            $table->index(['user_id', 'status', 'updated_at']);
        });

        // Valores escritos aqui, não lidos do enum (rule 04).
        DB::statement("ALTER TABLE shelf_items ADD CONSTRAINT shelf_items_status_valid CHECK (status IN ('reading', 'want_to_read', 'read'))");

        Schema::create('book_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->index()->constrained('books')->cascadeOnDelete();
            $table->text('body');
            $table->timestampsTz();

            $table->unique(['user_id', 'book_id']);
        });

        DB::statement('ALTER TABLE book_notes ADD CONSTRAINT book_notes_body_length CHECK (char_length(body) BETWEEN 1 AND 20000)');
    }

    public function down(): void {
        Schema::dropIfExists('book_notes');
        Schema::dropIfExists('shelf_items');
    }
};
