<?php

namespace Database\Factories\Reading;

use App\Models\Catalog\Book;
use App\Models\Reading\ReadingLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReadingLog>
 */
class ReadingLogFactory extends Factory {

    protected $model = ReadingLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'read_on' => now()->toDateString(),
            'pages' => fake()->numberBetween(5, 80),
            'minutes' => null,
        ];
    }
}
