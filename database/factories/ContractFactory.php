<?php

namespace Database\Factories;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\Company;
use App\Models\Contract;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => null,
            'type' => ContractType::Contract,
            'status' => ContractStatus::Draft,
            'number' => null,
            'parent_id' => null,
            'company_id' => Company::factory(),
            'contact_id' => null,
            'sales_document_id' => null,
            'title' => fake()->sentence(3),
            'file_path' => 'contracts/'.Str::uuid().'.pdf',
            'starts_on' => null,
            'ends_on' => null,
            'amount' => null,
            'issued_on' => null,
            'signed_on' => null,
            'signed_file_path' => null,
            'cancellation_reason' => null,
        ];
    }

    public function nda(): static
    {
        return $this->state(fn (array $attributes) => ['type' => ContractType::Nda]);
    }

    public function addendumOf(Contract $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => ContractType::Addendum,
            'parent_id' => $parent->id,
            'company_id' => $parent->company_id,
        ]);
    }

    /**
     * Issued with a dummy number outside the real sequence.
     */
    public function issued(): static
    {
        return $this->afterCreating(function (Contract $contract): void {
            $contract->forceFill([
                'number' => 'TEST-'.Str::upper(Str::random(10)),
                'status' => ContractStatus::Issued,
                'issued_on' => now()->toDateString(),
            ])->save();
        });
    }

    public function signed(): static
    {
        return $this->issued()->afterCreating(function (Contract $contract): void {
            $contract->forceFill([
                'status' => ContractStatus::Signed,
                'signed_on' => now()->toDateString(),
                'signed_file_path' => 'contracts/'.Str::uuid().'.pdf',
            ])->save();
        });
    }
}
