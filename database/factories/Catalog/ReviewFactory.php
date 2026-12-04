<?php

namespace Database\Factories\Catalog;

use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory {

    protected $model = Review::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'rating' => fake()->numberBetween(1, 5),
            'body' => fake()->sentence(),
        ];
    }
}
