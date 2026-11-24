<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fake data only (CLAUDE.md section 3, rule 8). Phone numbers use the +260 9700 range
 * for tests and seeders.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * A borrower with a confirmed mobile number.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => UserType::Borrower,
            'name' => fake()->name(),
            'email' => null,
            'phone' => '+2609700'.fake()->unique()->numerify('#####'),
            'phone_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => UserType::Staff,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
        ]);
    }
}
