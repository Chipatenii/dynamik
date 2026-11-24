<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\NrcHasher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fake NRCs only, all starting 000 (CLAUDE.md section 3, rule 8).
 *
 * @extends Factory<Borrower>
 */
class BorrowerFactory extends Factory
{
    protected $model = Borrower::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nrc' => fake()->unique()->numerify('000###/##/#'),
            'nrc_hash' => fn (array $attributes): string => app(NrcHasher::class)->hash((string) $attributes['nrc']),
        ];
    }
}
