<?php

namespace Database\Factories\Catalog;

use App\Models\Catalog\Book;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory {

    protected $model = Book::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'title' => fake()->unique()->sentence(3, false),
            'author' => fake()->name(),
            'isbn' => null,
            'description' => fake()->paragraph(),
            'published_year' => fake()->numberBetween(1850, 2026),
            'cover_url' => null,
            'created_by_user_id' => null,
        ];
    }
}
