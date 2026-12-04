<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    /** Invariantes de valor no banco (rule 04). Valores escritos aqui, não lidos de enum. */
    private const CHECKS = [
        'books_published_year_valid' => ['books', 'published_year IS NULL OR published_year BETWEEN 1 AND 2100'],
        'books_isbn_digits' => ['books', "isbn IS NULL OR isbn ~ '^([0-9]{9}[0-9X]|[0-9]{13})$'"],
        'reviews_rating_range' => ['reviews', 'rating BETWEEN 1 AND 5'],
    ];

    /**
     * Catálogo de livros e avaliações. Uma avaliação por usuário e livro (índice único: duas requisições
     * simultâneas não criam duas). Avaliação não é conversa: não tem comentários (esses ficam nos tópicos,
     * no Neo4j). Livro com avaliações não é excluído (FK restrict → 409).
     */
    public function up(): void {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('author', 255);
            $table->string('isbn', 13)->nullable()->unique();
            $table->text('description')->nullable();
            $table->smallInteger('published_year')->nullable();
            $table->string('cover_url', 2048)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['title', 'id']);
            $table->index(['created_at', 'id']);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->restrictOnDelete();
            $table->smallInteger('rating');
            $table->text('body')->nullable();
            $table->timestampsTz();

            // Prefixo `user_id`: também serve de índice da FK e do perfil (avaliações do usuário).
            $table->unique(['user_id', 'book_id']);
            $table->index(['book_id', 'created_at']);
            // Livros populares: avaliações dentro de uma janela de tempo.
            $table->index('created_at');
        });

        foreach (self::CHECKS as $name => [$table, $expression]) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('books');
    }
};
