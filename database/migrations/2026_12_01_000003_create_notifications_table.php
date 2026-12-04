<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Notificações de conversa: alguém respondeu ao seu tópico, ao seu comentário, ou comentou no mesmo
     * nível de um comentário seu. O comentário vive no Neo4j; aqui ficam os ids dele (UUID) e uma cópia
     * legível (autor, título do tópico, trecho), para a lista não depender do grafo.
     * Uma notificação por usuário e comentário (único): o job que gera pode rodar de novo sem duplicar.
     */
    public function up(): void {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 150);
            $table->uuid('topic_id');
            $table->string('topic_title', 200);
            $table->uuid('comment_id');
            $table->uuid('parent_id');
            $table->string('excerpt', 280);
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            // Prefixo `user_id`: índice da FK, da listagem (mais recentes primeiro) e da deduplicação.
            $table->unique(['user_id', 'comment_id']);
            $table->index(['user_id', 'id']);
        });

        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_type_valid CHECK (type IN ('topic_reply', 'comment_reply', 'sibling_comment'))");
        // Contador de não lidas: só as não lidas entram no índice.
        DB::statement('CREATE INDEX notifications_unread_index ON notifications (user_id) WHERE read_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('notifications');
    }
};
