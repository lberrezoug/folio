<?php

namespace App\Documents\Blocks\Types;

use App\Documents\Blocks\DocumentContext;
use Filament\Forms\Components\Builder\Block as BuilderBlock;
use Filament\Forms\Components\TextInput;

/**
 * Signatures block: the customer on the left, the provider on the right.
 */
final class SignaturesBlock extends Block
{
    public const KEY = 'signatures';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('blocks.signatures.label');
    }

    public function schema(): BuilderBlock
    {
        return BuilderBlock::make(self::KEY)
            ->label($this->label())
            ->icon('heroicon-o-pencil-square')
            ->maxItems(1)
            ->schema([
                TextInput::make('client_label')->label(__('blocks.fields.client_label'))
                    ->default('Nom, date, signature et cachet, précédés de « Bon pour accord »')->maxLength(150),
                TextInput::make('provider_label')->label(__('blocks.fields.provider_label'))
                    ->helperText(__('blocks.signatures.provider_helper'))->maxLength(150),
            ]);
    }

    public function resolve(array $data, DocumentContext $context): array
    {
        $provider = $data['provider_label'] ?? '';

        return [
            'clientLabel' => $this->plain($data['client_label'] ?? '', $context),
            'providerLabel' => filled($provider) ? $this->plain($provider, $context) : $context->brand->holderName,
        ];
    }
}
