<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Contas: o cadastro é público e cria o usuário direto (sem confirmação de e-mail, por ora).
     * `is_admin` modera o catálogo (só admin cria, edita e exclui livros) e os comentários. O primeiro admin
     * nasce na instalação (`AdminUserSeeder`, obrigatório); nenhum endpoint escreve esta coluna.
     *
     * `avatar_path`: a foto do perfil no disco privado (`local`), servida por `GET /api/users/{id}/avatar`.
     * Anulável (sem foto, o app mostra a inicial). O nome do arquivo é aleatório a cada envio: a URL muda
     * junto e o cache do aparelho nunca mostra a foto antiga.
     */
    public function up(): void {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 255)->unique();
            $table->string('password', 255);
            $table->boolean('is_admin')->default(false);
            $table->string('avatar_path', 255)->nullable();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('users');
    }
};
