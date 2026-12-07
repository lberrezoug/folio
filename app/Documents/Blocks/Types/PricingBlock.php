<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use App\Support\AmountInWords;
use App\Support\LegalMentions;
use App\Templates\VariableCatalog;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Investment: lines, total and total in words of the linked quote. Amounts are not
 * entered here: they come from the quote, then are frozen at finalization.
 */
final class PricingBlock extends Block
{
    public const KEY = 'pricing';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.pricing.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-banknotes')
            ->maxItems(1)
            ->schema([
                TextInput::make('heading')->label(__('blocks.fields.section_title'))->default('Investissement')->maxLength(150),
                Textarea::make('intro')->label(__('blocks.fields.intro'))->rows(2)->maxLength(500),
                Textarea::make('note')->label(__('blocks.fields.note'))
                    ->helperText(__('blocks.pricing.note_helper'))
                    ->rows(2)->maxLength(500),
                $this->newPageToggle(),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $pricing = $context->pricing;
        $note = $data['note'] ?? '';

        return [
            'heading' => $this->plain($data['heading'] ?? '', $context),
            'intro' => $this->plain($data['intro'] ?? '', $context),
            'note' => filled($note) ? $this->plain($note, $context) : ($pricing->paymentTerms ?? ''),
            'pricing' => $pricing,
            'vatMention' => VariableCatalog::VAT_MENTION.'.',
            // Proposal in another language: the French legal text is followed by its translation.
            'translatedVat' => LegalMentions::line('vat')['translation'],
            'translatedWords' => $pricing !== null && app()->getLocale() !== 'fr' && is_numeric($pricing->totalRaw)
                ? AmountInWords::in(app()->getLocale(), $pricing->totalRaw) : null,
        ];
    }
}
