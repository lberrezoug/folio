<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Company;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => null,
            'type' => DocumentType::Proposal,
            'status' => DocumentStatus::Draft,
            'title' => fake()->sentence(4),
            'company_id' => Company::factory(),
            'contact_id' => null,
            'sales_document_id' => null,
            'template_id' => Template::factory(),
            'template_version' => 1,
            'blocks' => [
                ['type' => 'text', 'data' => ['heading' => 'Votre situation', 'body' => '<p>'.fake()->sentence().'</p>']],
            ],
        ];
    }

    /**
     * Finalized, with its version 1 (dummy file: the locking tests do not open the PDF).
     */
    public function finalized(): static
    {
        return $this->afterCreating(function (Document $document): void {
            DocumentVersion::factory()->create([
                'document_id' => $document->id,
                'version' => 1,
                'blocks' => $document->blocks,
            ]);

            $document->forceFill(['status' => DocumentStatus::Finalized])->save();
        });
    }
}
