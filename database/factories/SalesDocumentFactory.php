<?php

namespace Database\Factories;

use App\Enums\SalesDocumentStatus;
use App\Enums\SalesDocumentType;
use App\Models\Company;
use App\Models\SalesDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SalesDocument>
 */
class SalesDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => null,
            'type' => SalesDocumentType::Quote,
            'number' => null,
            'status' => SalesDocumentStatus::Draft,
            'company_id' => Company::factory(),
            'contact_id' => null,
            'opportunity_id' => null,
            'source_quote_id' => null,
            'subject' => fake()->sentence(4),
            'payment_terms' => null,
            'validity_days' => 30,
            'issued_on' => null,
            'valid_until' => null,
            'total' => '0.00',
            'sent_at' => null,
            'accepted_at' => null,
            'signed_file_path' => null,
        ];
    }

    public function draft(): static
    {
        return $this;
    }

    public function proforma(): static
    {
        return $this->state(fn (array $attributes) => ['type' => SalesDocumentType::Proforma]);
    }

    /**
     * Issued (sent) with a dummy number outside the real sequence.
     */
    public function issued(): static
    {
        return $this->state(fn (array $attributes) => [
            'number' => 'TEST-'.Str::upper(Str::random(10)),
            'status' => SalesDocumentStatus::Sent,
            'issued_on' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
        ]);
    }

    /**
     * Accepted after the lines are created (hasLines), which would otherwise be rejected.
     */
    public function accepted(): static
    {
        return $this->issued()->afterCreating(function (SalesDocument $document): void {
            $document->forceFill([
                'status' => SalesDocumentStatus::Accepted,
                'accepted_at' => now(),
                'signed_file_path' => 'signed/'.Str::uuid().'.pdf',
            ])->save();
        });
    }
}
