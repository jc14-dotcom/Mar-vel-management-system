<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRemark;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoucherRemark>
 */
class VoucherRemarkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'voucher_id' => Voucher::factory(),
            'text' => fake()->sentence(),
            'color' => 'black',
            'sort_order' => 0,
            'created_by' => User::factory(),
        ];
    }
}
