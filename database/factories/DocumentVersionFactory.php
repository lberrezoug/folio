<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DocumentVersion>
 */
class DocumentVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'version' => 1,
            'blocks' => [],
            'pricing' => null,
            'pdf_path' => 'documents/'.Str::uuid().'.pdf',
            'pdf_sha256' => hash('sha256', Str::random(16)),
            'pdf_size' => 1024,
            'page_count' => 5,
            'engine' => 'mpdf',
            'finalized_at' => now(),
            'finalized_by' => null,
            'sent_at' => null,
            'sent_to' => null,
        ];
    }
}
