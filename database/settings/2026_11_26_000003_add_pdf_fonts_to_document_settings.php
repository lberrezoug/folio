<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Null: fonts of the document theme (mPDF) and DejaVu Sans (dompdf), as before.
        $this->migrator->add('documents.pdf_body_font', null);
        $this->migrator->add('documents.pdf_heading_font', null);
    }
};
