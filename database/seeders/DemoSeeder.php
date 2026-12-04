<?php

namespace Database\Seeders;

use App\Actions\Catalog\Book\CreateBookAction;
use App\Actions\Catalog\Review\CreateReviewAction;
use App\Actions\Conversation\Comment\CreateCommentAction;
use App\Actions\Conversation\Topic\CreateTopicAction;
use App\Actions\Reading\Shelf\SaveShelfItemAction;
use App\Data\Catalog\SaveBookDTO;
use App\Data\Catalog\SaveReviewDTO;
use App\Data\Conversation\CreateCommentDTO;
use App\Data\Conversation\CreateTopicDTO;
use App\Data\Reading\SaveShelfItemDTO;
use App\Enum\Reading\ShelfStatusEnum;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dados de demonstração (`make db-seed-demo`): leitores, livros lidos e avaliados e uma conversa com alguns
 * níveis. Passa pelas Actions, como o app: o grafo sai com os contadores e caminhos certos e as
 * notificações são geradas. Recusa rodar em produção e não roda duas vezes.
 * Senha de todos os leitores de demonstração: `secret123`.
 */
class DemoSeeder extends Seeder {

    private const BOOKS = [
        ['Dom Casmurro', 'Machado de Assis', '9788535902771', 1899],
        ['Memórias Póstumas de Brás Cubas', 'Machado de Assis', null, 1881],
        ['Grande Sertão: Veredas', 'João Guimarães Rosa', null, 1956],
        ['A Hora da Estrela', 'Clarice Lispector', null, 1977],
        ['Vidas Secas', 'Graciliano Ramos', null, 1938],
    ];

    public function run(): void {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder não roda em produção.');
        }

        if (User::query()->where('email', 'ana@readit.test')->exists()) {
            $this->command?->info('Dados de demonstração já existem.');

            return;
        }

        $readers = collect(['Ana', 'Bia', 'Caio', 'Duda'])->map(fn(string $name) => User::create([
            'name' => $name,
            'email' => mb_strtolower($name) . '@readit.test',
            'password' => 'secret123',
        ]));

        // Só admin adiciona livros ao catálogo; a instalação garante um (`AdminUserSeeder`).
        $admin = User::query()->where('is_admin', true)->orderBy('id')->firstOrFail();

        $books = collect(self::BOOKS)->map(fn(array $book) => app(CreateBookAction::class)->handle(
            new SaveBookDTO(title: $book[0], author: $book[1], isbn: $book[2], description: null, published_year: $book[3], cover_url: CatalogSeeder::coverUrlFor($book[0], $book[1])),
            $admin
        ));

        foreach ($books as $index => $book) {
            foreach ($readers->slice(0, 4 - $index % 3) as $reader) {
                // Só avalia quem marcou como lido.
                app(SaveShelfItemAction::class)->handle($book->id, new SaveShelfItemDTO(ShelfStatusEnum::READ), $reader);
                app(CreateReviewAction::class)->handle($book->id, new SaveReviewDTO(rating: 3 + ($reader->id + $index) % 3, body: null), $reader);
            }
        }

        /** @var Book $dom_casmurro */
        $dom_casmurro = $books[0];
        $topic = app(CreateTopicAction::class)->handle(
            new CreateTopicDTO(title: 'Capitu traiu Bentinho?', body: 'A pergunta de sempre. O que vocês acham?', book_id: $dom_casmurro->id),
            $readers[0]
        );

        $comment = fn(User $who, ?string $parent, string $body) => app(CreateCommentAction::class)->handle($topic->id, new CreateCommentDTO($parent, $body), $who)->id;

        $bia = $comment($readers[1], null, 'Traiu. Os olhos de ressaca não mentem.');
        $caio = $comment($readers[2], $bia, 'Bentinho é um narrador suspeito, não dá para confiar.');
        $duda = $comment($readers[3], $caio, 'Mas e a semelhança do Ezequiel com o Escobar?');
        $comment($readers[1], $duda, 'Semelhança vista pelos olhos ciumentos do próprio Bentinho!');
        $comment($readers[2], null, 'Para mim o livro é sobre ciúme, não sobre traição.');

        $this->call(CatalogSeeder::class);

        $this->command?->info("Demonstração: 4 leitores (senha secret123), {$books->count()} livros e o tópico {$topic->id}.");
    }
}
