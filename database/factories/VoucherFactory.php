<?php

namespace Database\Factories;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PROMO##??')),
            'name' => 'Promo '.fake()->word(),
            'type' => Voucher::TYPE_NOMINAL,
            'value' => 10000,
            'min_spend' => 0,
            'max_discount' => null,
            'starts_at' => null,
            'ends_at' => null,
            'usage_limit' => null,
            'used_count' => 0,
            'is_active' => true,
        ];
    }

    public function percent(int $value, ?int $maxDiscount = null): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => Voucher::TYPE_PERCENT,
            'value' => $value,
            'max_discount' => $maxDiscount,
        ]);
    }
}
