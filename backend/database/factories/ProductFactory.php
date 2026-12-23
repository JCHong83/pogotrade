<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return [
            'company_id' => Company::factory(),
            'slug' => Str::slug($name),
            'name' => ['en' => $name],
            'description' => ['en' => fake()->sentence()],
            'translation_status' => ['en' => ['name' => 'original', 'description' => 'original']],
            'sector' => fake()->randomElement(config('taxonomy.sectors')),
        ];
    }
}
