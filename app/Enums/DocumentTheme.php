<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Theme of multi-page documents: fonts and component style.
 * Colors, on the other hand, come from the brand guidelines.
 */
enum DocumentTheme: string implements HasLabel
{
    case Cabinet = 'cabinet';
    case Technique = 'technique';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cabinet => __('enums.document_theme.cabinet'),
            self::Technique => __('enums.document_theme.technique'),
        };
    }

    /**
     * Families declared to the PDF engine: body, display and mono (files in resources/fonts).
     *
     * @return array<string, array<string, string>>
     */
    public function fonts(): array
    {
        $mono = ['R' => 'IBMPlexMono-Regular.ttf', 'B' => 'IBMPlexMono-Medium.ttf'];

        return match ($this) {
            self::Cabinet => [
                'body' => ['R' => 'IBMPlexSans-Regular.ttf', 'B' => 'IBMPlexSans-SemiBold.ttf', 'I' => 'IBMPlexSans-Italic.ttf'],
                'display' => ['R' => 'Spectral-Medium.ttf', 'B' => 'Spectral-SemiBold.ttf', 'I' => 'Spectral-Italic.ttf'],
                'mono' => $mono,
            ],
            self::Technique => [
                'body' => ['R' => 'Inter-Regular.ttf', 'B' => 'Inter-SemiBold.ttf', 'I' => 'Inter-Italic.ttf'],
                'display' => ['R' => 'Inter-Bold.ttf', 'B' => 'Inter-Bold.ttf'],
                'mono' => $mono,
            ],
        };
    }

    public function view(): string
    {
        return 'documents.themes.'.$this->value;
    }
}
