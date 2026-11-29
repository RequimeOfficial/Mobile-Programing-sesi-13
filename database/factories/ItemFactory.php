<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    public function definition(): array
    {
        $stock = fake()->numberBetween(2, 6);

        return [
            'category_id' => Category::factory(),
            'code' => 'BK-'.fake()->unique()->numerify('9###'),
            'isbn' => fake()->isbn13(),
            'title' => ucwords(fake()->words(3, true)),
            'author' => fake()->name(),
            'publisher' => fake()->company(),
            'publish_year' => fake()->numberBetween(2010, 2025),
            'pages' => fake()->numberBetween(120, 600),
            'description' => fake()->paragraph(),
            'stock' => $stock,
            'available_stock' => $stock,
            'shelf_location' => 'Rak '.fake()->randomLetter().'-'.fake()->numberBetween(1, 9),
            'is_active' => true,
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(fn () => ['available_stock' => 0]);
    }
}
