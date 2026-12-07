<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $createdAt = now()
            ->subDays(fake()->numberBetween(0, 360))
            ->subMinutes(fake()->numberBetween(0, 1439))
            ->subSeconds(fake()->numberBetween(0, 59));

        return [
            'number' => 'ORD-'.fake()->unique()->numerify('######'),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'status' => fake()->randomElement(['paid', 'paid', 'paid', 'paid', 'pending', 'refunded', 'cancelled']),
            'country' => fake()->randomElement([
                'United States',
                'United States',
                'United Kingdom',
                'Germany',
                'Canada',
                'Australia',
                'Netherlands',
                'France',
                'Japan',
                'Brazil',
                'Spain',
            ]),
            'total' => fake()->randomFloat(2, 19, 850),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }
}
