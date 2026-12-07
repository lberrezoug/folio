<?php

namespace App\Enums;

/**
 * Fonts the owner can choose for PDF documents (files in resources/fonts, SIL OFL).
 * Null in the settings means "as in the document theme".
 */
enum PdfFont: string
{
    case Geist = 'geist';
    case Manrope = 'manrope';
    case Onest = 'onest';
    case IbmPlexSans = 'ibm-plex-sans';
    case Inter = 'inter';
    case Spectral = 'spectral';

    /**
     * Files by style: R regular, B bold (semi-bold where available), I italic (optional).
     *
     * @return array<string, string>
     */
    public function files(): array
    {
        return match ($this) {
            self::Geist => ['R' => 'Geist-Regular.ttf', 'B' => 'Geist-SemiBold.ttf', 'I' => 'Geist-Italic.ttf'],
            self::Manrope => ['R' => 'Manrope-Regular.ttf', 'B' => 'Manrope-SemiBold.ttf'],
            self::Onest => ['R' => 'Onest-Regular.ttf', 'B' => 'Onest-SemiBold.ttf'],
            self::IbmPlexSans => ['R' => 'IBMPlexSans-Regular.ttf', 'B' => 'IBMPlexSans-SemiBold.ttf', 'I' => 'IBMPlexSans-Italic.ttf'],
            self::Inter => ['R' => 'Inter-Regular.ttf', 'B' => 'Inter-SemiBold.ttf', 'I' => 'Inter-Italic.ttf'],
            self::Spectral => ['R' => 'Spectral-Medium.ttf', 'B' => 'Spectral-SemiBold.ttf', 'I' => 'Spectral-Italic.ttf'],
        };
    }

    /** Family name declared to dompdf, prefixed so it never matches a system font. */
    public function dompdfFamily(): string
    {
        return 'folio-'.$this->value;
    }

    public function getLabel(): string
    {
        return __('pdf_fonts.fonts.'.$this->value);
    }
}
