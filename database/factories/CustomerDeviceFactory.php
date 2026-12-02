<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerDevice>
 */
class CustomerDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'company_id' => fn (array $a) => Customer::findOrFail($a['customer_id'])->company_id,
            'device_type' => 'Laptop', 'brand' => 'Customer device brand', 'model' => fake()->word(), 'serial' => fake()->bothify('DEVICE-####????'),
        ];
    }
}
