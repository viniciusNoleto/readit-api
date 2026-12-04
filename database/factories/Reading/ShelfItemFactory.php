<?php

namespace Database\Factories\Reading;

use App\Enum\Reading\ShelfStatusEnum;
use App\Models\Catalog\Book;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShelfItem>
 */
class ShelfItemFactory extends Factory {

    protected $model = ShelfItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'status' => ShelfStatusEnum::READING,
        ];
    }

    /**
     * Livro marcado como lido (o que libera a avaliação).
     *
     * @return static
     */
    public function read(): static {
        return $this->state(['status' => ShelfStatusEnum::READ]);
    }
}
