<?php

namespace Database\Seeders;

use App\Actions\Catalog\Book\CreateBookAction;
use App\Data\Catalog\SaveBookDTO;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Catálogo de teste (`make db-seed-catalog`, e também no fim do `DemoSeeder`): clássicos brasileiros e
 * do mundo e alguns contemporâneos, para o app ter estantes cheias. Sem ISBN; a capa é uma URL da Open Library
 * pelo id da capa (o 4º item da lista, `null` quando a Open Library não tem uma). Pode rodar de novo: só cria
 * o que ainda não existe (mesmo título e autor) e preenche a capa dos que existem sem ela. Os livros ficam em
 * nome do primeiro admin (ou do primeiro usuário). Recusa rodar em produção.
 */
class CatalogSeeder extends Seeder {

    private const BOOKS = [
        // Brasil
        ['Dom Casmurro', 'Machado de Assis', 1899, 647501],
        ['Memórias Póstumas de Brás Cubas', 'Machado de Assis', 1881, 123152],
        ['Quincas Borba', 'Machado de Assis', 1891, 123420],
        ['O Alienista', 'Machado de Assis', 1882, 647504],
        ['Grande Sertão: Veredas', 'João Guimarães Rosa', 1956, 13909068],
        ['Sagarana', 'João Guimarães Rosa', 1946, 10837909],
        ['A Hora da Estrela', 'Clarice Lispector', 1977, 650866],
        ['A Paixão Segundo G.H.', 'Clarice Lispector', 1964, 4141933],
        ['Laços de Família', 'Clarice Lispector', 1960, 4493253],
        ['Perto do Coração Selvagem', 'Clarice Lispector', 1943, 13786858],
        ['Vidas Secas', 'Graciliano Ramos', 1938, 12369687],
        ['São Bernardo', 'Graciliano Ramos', 1934, 4461279],
        ['Memórias do Cárcere', 'Graciliano Ramos', 1953, 7928584],
        ['Capitães da Areia', 'Jorge Amado', 1937, 4178919],
        ['Gabriela, Cravo e Canela', 'Jorge Amado', 1958, 6980354],
        ['Dona Flor e Seus Dois Maridos', 'Jorge Amado', 1966, 900638],
        ['O Cortiço', 'Aluísio Azevedo', 1890, 8176059],
        ['Iracema', 'José de Alencar', 1865, 2664651],
        ['Senhora', 'José de Alencar', 1875, 5050225],
        ['Macunaíma', 'Mário de Andrade', 1928, 6921967],
        ['O Quinze', 'Rachel de Queiroz', 1930, 8960570],
        ['Triste Fim de Policarpo Quaresma', 'Lima Barreto', 1915, 5459319],
        ['Os Sertões', 'Euclides da Cunha', 1902, 4921189],
        ['Fogo Morto', 'José Lins do Rego', 1943, 7395508],
        ['Menino de Engenho', 'José Lins do Rego', 1932, null],
        ['Lavoura Arcaica', 'Raduan Nassar', 1975, 6820328],
        ['Incidente em Antares', 'Erico Verissimo', 1971, 9938112],
        ['O Tempo e o Vento: O Continente', 'Erico Verissimo', 1949, 9306343],
        ['Quarto de Despejo', 'Carolina Maria de Jesus', 1960, 295782],
        ['Torto Arado', 'Itamar Vieira Junior', 2019, 12369648],
        ['O Avesso da Pele', 'Jeferson Tenório', 2020, 12769862],
        ['Cidade de Deus', 'Paulo Lins', 1997, 3723960],
        ['Budapeste', 'Chico Buarque', 2003, 488270],
        ['Ensaio sobre a Cegueira', 'José Saramago', 1995, 10482411],
        ['O Evangelho Segundo Jesus Cristo', 'José Saramago', 1991, 7427765],
        ['O Alquimista', 'Paulo Coelho', 1988, 7414780],
        ['Morte e Vida Severina', 'João Cabral de Melo Neto', 1955, 12370612],
        ['Auto da Compadecida', 'Ariano Suassuna', 1955, 3908450],
        ['O Pequeno Príncipe', 'Antoine de Saint-Exupéry', 1943, 15231561],
        // Mundo
        ['Cem Anos de Solidão', 'Gabriel García Márquez', 1967, 12627383],
        ['O Amor nos Tempos do Cólera', 'Gabriel García Márquez', 1985, 10096404],
        ['Crônica de uma Morte Anunciada', 'Gabriel García Márquez', 1981, 8489859],
        ['Pedro Páramo', 'Juan Rulfo', 1955, 5419076],
        ['Ficções', 'Jorge Luis Borges', 1944, 10832290],
        ['O Jogo da Amarelinha', 'Julio Cortázar', 1963, 1047466],
        ['A Casa dos Espíritos', 'Isabel Allende', 1982, 3205226],
        ['Dom Quixote', 'Miguel de Cervantes', 1605, 4918434],
        ['Orgulho e Preconceito', 'Jane Austen', 1813, 14348537],
        ['Razão e Sensibilidade', 'Jane Austen', 1811, 9278292],
        ['O Morro dos Ventos Uivantes', 'Emily Brontë', 1847, 12818862],
        ['Jane Eyre', 'Charlotte Brontë', 1847, 8235363],
        ['Frankenstein', 'Mary Shelley', 1818, 12356249],
        ['Drácula', 'Bram Stoker', 1897, 12216503],
        ['O Retrato de Dorian Gray', 'Oscar Wilde', 1890, 14314858],
        ['Grandes Esperanças', 'Charles Dickens', 1861, 13322313],
        ['Moby Dick', 'Herman Melville', 1851, 10544254],
        ['Crime e Castigo', 'Fiódor Dostoiévski', 1866, 13947662],
        ['Os Irmãos Karamázov', 'Fiódor Dostoiévski', 1880, 8272336],
        ['O Idiota', 'Fiódor Dostoiévski', 1869, 12370540],
        ['Anna Kariênina', 'Liev Tolstói', 1877, 2560652],
        ['Guerra e Paz', 'Liev Tolstói', 1869, 12369940],
        ['A Morte de Ivan Ilitch', 'Liev Tolstói', 1886, 419697],
        ['O Mestre e Margarida', 'Mikhail Bulgákov', 1967, 12919201],
        ['Madame Bovary', 'Gustave Flaubert', 1857, 12993424],
        ['Os Miseráveis', 'Victor Hugo', 1862, 12951309],
        ['O Estrangeiro', 'Albert Camus', 1942, 13151269],
        ['A Peste', 'Albert Camus', 1947, 13151272],
        ['Em Busca do Tempo Perdido: No Caminho de Swann', 'Marcel Proust', 1913, 11967344],
        ['A Metamorfose', 'Franz Kafka', 1915, 13219431],
        ['O Processo', 'Franz Kafka', 1925, 15111337],
        ['A Montanha Mágica', 'Thomas Mann', 1924, 12370425],
        ['O Lobo da Estepe', 'Hermann Hesse', 1927, 3221083],
        ['Sidarta', 'Hermann Hesse', 1922, 14517651],
        ['Ulisses', 'James Joyce', 1922, 14552535],
        ['Mrs. Dalloway', 'Virginia Woolf', 1925, 6397580],
        ['Ao Farol', 'Virginia Woolf', 1927, 14505065],
        ['O Grande Gatsby', 'F. Scott Fitzgerald', 1925, 10590366],
        ['O Sol Também se Levanta', 'Ernest Hemingway', 1926, 14068630],
        ['O Velho e o Mar', 'Ernest Hemingway', 1952, 7893781],
        ['As Vinhas da Ira', 'John Steinbeck', 1939, 12715902],
        ['O Som e a Fúria', 'William Faulkner', 1929, 12369928],
        ['O Apanhador no Campo de Centeio', 'J. D. Salinger', 1951, 9273490],
        ['O Sol é para Todos', 'Harper Lee', 1960, 12394034],
        ['Amada', 'Toni Morrison', 1987, 8261367],
        ['1984', 'George Orwell', 1949, 9267242],
        ['A Revolução dos Bichos', 'George Orwell', 1945, 15200524],
        ['Admirável Mundo Novo', 'Aldous Huxley', 1932, 13623695],
        ['Fahrenheit 451', 'Ray Bradbury', 1953, 12993656],
        ['O Conto da Aia', 'Margaret Atwood', 1985, 8231851],
        ['Lolita', 'Vladimir Nabokov', 1955, 12984540],
        ['O Nome da Rosa', 'Umberto Eco', 1980, 8598263],
        ['Se um Viajante numa Noite de Inverno', 'Italo Calvino', 1979, 12007967],
        ['As Cidades Invisíveis', 'Italo Calvino', 1972, 12375311],
        ['A Amiga Genial', 'Elena Ferrante', 2011, 14844155],
        ['Não Me Abandone Jamais', 'Kazuo Ishiguro', 2005, 1047334],
        ['Os Vestígios do Dia', 'Kazuo Ishiguro', 1989, 95742],
        ['Norwegian Wood', 'Haruki Murakami', 1987, 2237620],
        ['Kafka à Beira-Mar', 'Haruki Murakami', 2002, 4982600],
        ['O Senhor dos Anéis: A Sociedade do Anel', 'J. R. R. Tolkien', 1954, 14627060],
        ['O Hobbit', 'J. R. R. Tolkien', 1937, 15121777],
        ['Duna', 'Frank Herbert', 1965, 11481354],
        ['Fundação', 'Isaac Asimov', 1951, 14612610],
        ['A Mão Esquerda da Escuridão', 'Ursula K. Le Guin', 1969, 15228232],
        ['Harry Potter e a Pedra Filosofal', 'J. K. Rowling', 1997, 15155833],
        ['Sapiens: Uma Breve História da Humanidade', 'Yuval Noah Harari', 2011, 8634250],
        ['O Diário de Anne Frank', 'Anne Frank', 1947, 8584021],
    ];

    public function run(): void {
        if (app()->isProduction()) {
            throw new RuntimeException('CatalogSeeder não roda em produção.');
        }

        $owner = User::query()->where('is_admin', true)->orderBy('id')->first() ?? User::query()->orderBy('id')->first();

        if ($owner === null) {
            $this->command?->warn('Catálogo: nenhum usuário para assinar os livros. Rode o db-seed (admin) ou o db-seed-demo antes.');

            return;
        }

        $created = 0;
        $covered = 0;

        foreach (self::BOOKS as [$title, $author, $year, $cover_id]) {
            $cover_url = self::coverUrl($cover_id);
            $existing = Book::query()->where('title', $title)->where('author', $author);

            if ($existing->exists()) {
                if ($cover_url !== null) {
                    $covered += $existing->whereNull('cover_url')->update(['cover_url' => $cover_url]);
                }

                continue;
            }

            app(CreateBookAction::class)->handle(
                new SaveBookDTO(title: $title, author: $author, isbn: null, description: null, published_year: $year, cover_url: $cover_url),
                $owner
            );

            $created++;
        }

        $this->command?->info("Catálogo: {$created} livros novos, {$covered} capas preenchidas (" . count(self::BOOKS) . ' na lista).');
    }

    /**
     * URL da capa de um livro da lista (pelo título e autor), para o `DemoSeeder` criar os seus com capa.
     */
    public static function coverUrlFor(string $title, string $author): ?string {
        foreach (self::BOOKS as [$book_title, $book_author, , $cover_id]) {
            if ($book_title === $title && $book_author === $author) {
                return self::coverUrl($cover_id);
            }
        }

        return null;
    }

    private static function coverUrl(?int $cover_id): ?string {
        return $cover_id === null ? null : "https://covers.openlibrary.org/b/id/{$cover_id}-L.jpg";
    }
}
