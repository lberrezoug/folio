<?php

namespace App\Filament\Resources\DocumentLayouts;

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Enums\PdfFont;
use App\Filament\Forms\Components\FreeDesignEditor;
use App\Support\Layouts\LayoutOptions;
use App\Support\Locales;
use App\Support\PlainText;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/**
 * Editor of a document layout: choices on the left, live PDF preview on the right.
 */
final class DocumentLayoutForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'xl' => 2])->schema([
                Grid::make(1)->schema([
                    Section::make(__('layouts.sections.layout'))->columns(2)->schema([
                        TextInput::make('name')->label(__('layouts.fields.name'))->required()->maxLength(80),
                        Select::make('base_style')->label(__('layouts.fields.base_style'))
                            ->options(self::options(LayoutStyle::cases()))
                            ->live()
                            // The model casts the column: the field keeps the plain value.
                            ->formatStateUsing(fn (mixed $state): string => $state instanceof LayoutStyle ? $state->value : (string) ($state ?? LayoutStyle::Detailed->value))
                            ->default(LayoutStyle::Detailed->value)->required()->selectablePlaceholder(false)
                            ->rules([Rule::enum(LayoutStyle::class)]),
                        CheckboxList::make('default_for')->label(__('layouts.fields.default_for'))
                            ->options(LayoutDocumentType::options())->columns(2)->columnSpanFull(),
                    ]),
                    Section::make(__('layouts.sections.appearance'))->columns(2)->visible(self::notFree(...))->dehydratedWhenHidden()->schema([
                        ColorPicker::make('options.color')->label(__('layouts.fields.color'))
                            ->helperText(__('layouts.helpers.color'))->hex()
                            ->regex('/^#[0-9a-fA-F]{6}\z/'),
                        Select::make('options.logo_position')->label(__('layouts.fields.logo_position'))
                            ->options(self::translated('logo_positions', LayoutOptions::LOGO_POSITIONS))
                            ->default('left')->selectablePlaceholder(false)->in(LayoutOptions::LOGO_POSITIONS),
                        Select::make('options.logo_size')->label(__('layouts.fields.logo_size'))
                            ->options(self::translated('logo_sizes', LayoutOptions::LOGO_SIZES))
                            ->default('medium')->selectablePlaceholder(false)->in(LayoutOptions::LOGO_SIZES),
                        self::font('options.body_font', __('pdf_fonts.body')),
                        self::font('options.heading_font', __('pdf_fonts.heading')),
                        Toggle::make('options.line_numbers')->label(__('layouts.fields.line_numbers'))->default(true),
                        Toggle::make('options.signature_box')->label(__('layouts.fields.signature_box'))->default(true),
                        TextInput::make('options.footer')->label(__('layouts.fields.footer'))
                            ->maxLength(LayoutOptions::FOOTER_MAX_LENGTH)->columnSpanFull(),
                    ]),
                    Section::make(__('layouts.sections.header'))->description(__('layouts.helpers.header'))->columns(2)->visible(self::notFree(...))->dehydratedWhenHidden()->schema([
                        Toggle::make('options.show_activity')->label(__('layouts.fields.show_activity'))->default(true),
                        Toggle::make('options.show_address')->label(__('layouts.fields.show_address'))->default(true),
                        Toggle::make('options.show_phone')->label(__('layouts.fields.show_phone'))->default(true),
                        Toggle::make('options.show_email')->label(__('layouts.fields.show_email'))->default(true),
                        Toggle::make('options.show_website')->label(__('layouts.fields.show_website'))->default(true),
                        Select::make('options.identity_size')->label(__('layouts.fields.identity_size'))
                            ->options(self::translated('identity_sizes', LayoutOptions::IDENTITY_SIZES))
                            ->default('small')->selectablePlaceholder(false)->in(LayoutOptions::IDENTITY_SIZES),
                        Select::make('options.identity_spacing')->label(__('layouts.fields.identity_spacing'))
                            ->options(self::translated('identity_spacings', LayoutOptions::IDENTITY_SPACINGS))
                            ->default('tight')->selectablePlaceholder(false)->in(LayoutOptions::IDENTITY_SPACINGS),
                        self::choice('logo_vertical', 'logo_verticals', LayoutOptions::LOGO_VERTICALS),
                        self::headerLabel('label_ae_card'),
                        self::headerLabel('label_nif'),
                        self::headerLabel('label_phone'),
                        self::headerLabel('label_email'),
                        self::headerLabel('label_website'),
                    ]),
                    Section::make(__('layouts.sections.stamp'))->description(__('layouts.helpers.stamp'))->columns(2)->visible(self::notFree(...))->dehydratedWhenHidden()->schema([
                        Select::make('options.stamp_position')->label(__('layouts.fields.stamp_position'))
                            ->options(self::translated('stamp_positions', LayoutOptions::STAMP_POSITIONS))
                            ->default('none')->selectablePlaceholder(false)->in(LayoutOptions::STAMP_POSITIONS),
                        Select::make('options.stamp_size')->label(__('layouts.fields.stamp_size'))
                            ->options(self::translated('stamp_sizes', LayoutOptions::STAMP_SIZES))
                            ->default('medium')->selectablePlaceholder(false)->in(LayoutOptions::STAMP_SIZES),
                    ]),
                    Section::make(__('layouts.sections.blocks'))->columns(2)->visible(self::notFree(...))->dehydratedWhenHidden()->schema([
                        self::choice('details_align', 'alignments', LayoutOptions::ALIGNMENTS),
                        self::choice('title_align', 'alignments', LayoutOptions::ALIGNMENTS),
                        self::choice('client_position', 'alignments', LayoutOptions::CLIENT_POSITIONS),
                        self::choice('client_label', 'client_labels', LayoutOptions::CLIENT_LABELS),
                        self::choice('dates_align', 'alignments', LayoutOptions::ALIGNMENTS),
                        self::choice('words_position', 'words_positions', LayoutOptions::WORDS_POSITIONS)
                            ->helperText(__('layouts.helpers.words_position')),
                        self::choice('terms_order', 'terms_orders', LayoutOptions::TERMS_ORDERS)->columnSpanFull(),
                        Toggle::make('options.title_number')->label(__('layouts.fields.title_number'))
                            ->helperText(__('layouts.helpers.title_number'))->default(true),
                        self::choice('dates_table', 'dates_tables', LayoutOptions::DATES_TABLES),
                    ]),
                    Section::make(__('layouts.sections.page'))->columns(2)->visible(self::notFree(...))->dehydratedWhenHidden()->schema([
                        self::choice('text_size', 'text_sizes', LayoutOptions::TEXT_SIZES),
                        self::choice('margins', 'margins', LayoutOptions::MARGINS),
                        self::choice('spacing', 'spacings', LayoutOptions::SPACINGS),
                        self::choice('description_width', 'description_widths', LayoutOptions::DESCRIPTION_WIDTHS),
                    ]),
                ]),
                Grid::make(1)->schema([
                    Section::make(__('layouts.sections.preview'))->description(__('layouts.helpers.preview'))->columns(2)->schema([
                        Select::make('preview_type')->label(__('layouts.fields.preview_type'))
                            ->options(LayoutDocumentType::options())
                            ->default(LayoutDocumentType::Quote->value)->selectablePlaceholder(false)->dehydrated(false),
                        Select::make('preview_locale')->label(__('layouts.fields.preview_locale'))
                            ->options(Locales::options())
                            ->default(Locales::forClient())->selectablePlaceholder(false)->dehydrated(false),
                        View::make('filament.documents.preview')->columnSpanFull()->viewData([
                            'url' => route('filament.app.layouts.preview'),
                            'autosave' => true,
                            'assetVersion' => (string) filemtime(public_path('js/document-preview.js')),
                        ]),
                    ]),
                ]),
            ]),
            Section::make(__('layouts.sections.free_editor'))->description(__('layouts.helpers.free_editor'))
                ->visible(fn (Get $get): bool => ! self::notFree($get))->schema([
                    FreeDesignEditor::make('free_design')->hiddenLabel()->required(),
                ]),
        ]);
    }

    /**
     * Text printed before an identity value; empty keeps the standard label.
     */
    private static function headerLabel(string $option): TextInput
    {
        return TextInput::make('options.'.$option)->label(__('layouts.fields.'.$option))
            ->placeholder(__('layouts.placeholders.'.$option))
            ->maxLength(LayoutOptions::LABEL_MAX_LENGTH)->regex(PlainText::LINE);
    }

    private static function notFree(Get $get): bool
    {
        return (string) $get('base_style') !== LayoutStyle::Free->value;
    }

    /**
     * Closed list of an option; its first value is the default.
     *
     * @param  non-empty-list<string>  $values
     */
    private static function choice(string $option, string $group, array $values): Select
    {
        return Select::make('options.'.$option)->label(__('layouts.fields.'.$option))
            ->options(self::translated($group, $values))
            ->default($values[0])->selectablePlaceholder(false)->in($values);
    }

    private static function font(string $name, string $label): Select
    {
        return Select::make($name)->label($label)
            ->placeholder(__('layouts.helpers.font_default'))
            ->options(self::options(PdfFont::cases()))
            ->rules([Rule::enum(PdfFont::class)])->nullable();
    }

    /**
     * Value => label array: a Select fed by the enum would return the instance.
     *
     * @param  list<LayoutStyle>|list<PdfFont>  $cases
     * @return array<string, string>
     */
    private static function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private static function translated(string $group, array $values): array
    {
        return array_combine($values, array_map(fn (string $value): string => __("layouts.{$group}.{$value}"), $values));
    }
}
