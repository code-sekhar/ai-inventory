<?php

namespace Database\Factories;

use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformAuditLog>
 */
class PlatformAuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'target_user_id' => User::factory(),
            'target_name' => fake()->name(),
            'target_email' => fake()->safeEmail(),
            'event' => 'platform_admin.granted',
            'operator' => 'Test operator',
            'reason' => 'Test fixture',
            'source' => 'artisan',
            'before_access' => false,
            'after_access' => true,
        ];
    }
}
