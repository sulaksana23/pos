<?php

namespace Database\Factories;

use App\Models\ModifierGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModifierGroup>
 */
class ModifierGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()),
            'is_multiple' => false,
            'is_required' => false,
            'is_active' => true,
        ];
    }

    public function required(): static
    {
        return $this->state(fn (array $attributes) => ['is_required' => true]);
    }

    public function multiple(): static
    {
        return $this->state(fn (array $attributes) => ['is_multiple' => true]);
    }

    /**
     * Tambahkan opsi ke grup: [['Large', 5000], ...].
     *
     * @param  array<int, array{0: string, 1: int}>  $options
     */
    public function withOptions(array $options): static
    {
        return $this->afterCreating(function (ModifierGroup $group) use ($options): void {
            foreach ($options as $index => [$name, $price]) {
                $group->modifiers()->create(['name' => $name, 'price' => $price, 'sort_order' => $index]);
            }
        });
    }
}
