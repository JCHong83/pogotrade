<?php

namespace Database\Factories;

use App\Enums\CompanyRole;
use App\Enums\CompanySize;
use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'source_locale' => 'en',
            'country' => fake()->randomElement(config('taxonomy.countries')),
            'sector' => fake()->randomElement(config('taxonomy.sectors')),
            'size' => fake()->randomElement(CompanySize::cases()),
            'website' => fake()->url(),
            'city' => fake()->city(),
            'status' => CompanyStatus::Draft,
        ];
    }

    /** A published profile with an English tagline and description. */
    public function published(): static
    {
        return $this->state(fn () => [
            'status' => CompanyStatus::Published,
            'published_at' => now(),
            'tagline' => ['en' => fake()->sentence(4)],
            'description' => ['en' => fake()->paragraph()],
            'translation_status' => ['en' => ['tagline' => 'original', 'description' => 'original']],
        ]);
    }

    public function ownedBy(User $user, CompanyRole $role = CompanyRole::Owner): static
    {
        return $this->afterCreating(fn (Company $company) => $company->members()->attach($user, ['role' => $role->value]));
    }
}
