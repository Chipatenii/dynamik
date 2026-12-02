<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Employers\Enums\ContractExpiryRule;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fake employers only (CLAUDE.md section 3, rule 8). Names never match real partners.
 *
 * @extends Factory<Employer>
 */
class EmployerFactory extends Factory
{
    protected $model = Employer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test Employer '.fake()->unique()->numerify('###'),
            'mou_reference' => 'TEST-MOU-'.fake()->unique()->numerify('#####'),
            'mou_start_date' => '2026-01-01',
            'mou_end_date' => null,
            'payday_day' => 25,
            'repayment_method' => RepaymentMethod::PayrollDeduction,
            'max_tenure_months' => 12,
            'payroll_cutoff_days' => 7,
            'contract_expiry_rule' => ContractExpiryRule::NotApplicable,
            'status' => EmployerStatus::Active,
        ];
    }

    public function directSettlement(): static
    {
        return $this->state(fn (array $attributes) => ['repayment_method' => RepaymentMethod::DirectSettlement, 'max_tenure_months' => 1]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EmployerStatus::Inactive]);
    }
}
