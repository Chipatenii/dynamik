<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\NrcHasher;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Local test data only, with an obviously fake name, NRC and phone number
     * (CLAUDE.md section 3, rule 8).
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test Borrower',
            'phone' => '+260970000001',
            'password' => Hash::make('test-password'),
        ]);

        Borrower::factory()->for($user)->create([
            'nrc' => '000000/00/0',
            'nrc_hash' => app(NrcHasher::class)->hash('000000/00/0'),
        ]);
    }
}
