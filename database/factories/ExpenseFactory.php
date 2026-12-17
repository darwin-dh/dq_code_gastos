<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount_cents' => fake()->numberBetween(100, 20000),
            'spent_on' => fake()->dateTimeBetween('-2 months'),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'payment_method' => fake()->randomElement(PaymentMethod::cases()),
            'description' => fake()->words(2, true),
        ];
    }
}
