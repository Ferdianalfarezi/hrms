<?php

namespace Database\Factories;

use App\Modules\Hrms\Models\HariLibur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HariLibur>
 */
class HariLiburFactory extends Factory
{
    protected $model = HariLibur::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tanggal' => fake()->unique()->dateTimeBetween('-1 year', '+1 year')->format('Y-m-d'),
        ];
    }
}
