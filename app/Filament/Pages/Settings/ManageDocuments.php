<?php

namespace App\Filament\Pages\Settings;

use App\Enums\PdfFont;
use App\Filament\Resources\Templates\TemplateResource;
use App\Filament\Support\PrivateDocumentUpload;
use App\Models\Template;
use App\Settings\DocumentSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;

class ManageDocuments extends OwnerSettingsPage
{
    protected static string $settings = DocumentSettings::class;

    protected static string|BackedEnum|null $navigationIcon = 'folio-doc';

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('settings.documents.navigation');
    }

    public function getTitle(): string
    {
        return __('settings.documents.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('settings.documents.prefixes'))
                    ->description(__('settings.documents.prefixes_help'))
                    ->columns(5)
                    ->schema([
                        self::prefix('quote_prefix', __('settings.documents.quote')),
                        self::prefix('proforma_prefix', __('settings.documents.proforma')),
                        self::prefix('invoice_prefix', __('settings.documents.invoice')),
                        self::prefix('credit_note_prefix', __('settings.documents.credit_note')),
                        self::prefix('contract_prefix', __('settings.documents.contract')),
                    ]),
                Section::make(__('settings.documents.terms'))
                    ->columns(3)
                    ->schema([
                        TextInput::make('quote_validity_days')->label(__('settings.documents.quote_validity'))
                            ->integer()->required()->minValue(1)->maxValue(365)->suffix(__('common.days')),
                        TextInput::make('payment_term_days')->label(__('settings.documents.payment_term'))
                            ->integer()->required()->minValue(0)->maxValue(365)->suffix(__('common.days')),
                        TextInput::make('deposit_percent')->label(__('settings.documents.deposit'))
                            ->integer()->required()->minValue(0)->maxValue(100)->suffix('%'),
                    ]),
                Section::make(__('settings.documents.own_terms'))
                    ->description(__('settings.documents.own_terms_help'))
                    ->schema([
                        PrivateDocumentUpload::make('terms_file_path', 'terms', fn (): ?string => app(DocumentSettings::class)->terms_file_path)->hiddenLabel()
                            ->acceptedFileTypes(['application/pdf']),
                    ]),
                Section::make(__('pdf_fonts.section'))
                    ->description(__('pdf_fonts.section_description'))
                    ->columns(2)
                    ->schema([
                        self::pdfFont('pdf_body_font', __('pdf_fonts.body')),
                        self::pdfFont('pdf_heading_font', __('pdf_fonts.heading')),
                    ]),
                Section::make(__('settings.documents.email_section'))
                    ->description(__('settings.documents.email_help'))
                    ->schema([
                        Actions::make([
                            Action::make('editSalesEmailTemplate')
                                ->label(__('settings.documents.edit_template'))
                                ->icon(Heroicon::OutlinedPencilSquare)
                                ->color('gray')
                                ->url(fn (): string => self::salesEmailTemplateUrl()),
                        ]),
                    ]),
            ]);
    }

    private static function salesEmailTemplateUrl(): string
    {
        $template = Template::query()->where('key', 'envoi-devis')->first();

        return $template === null
            ? TemplateResource::getUrl('index')
            : TemplateResource::getUrl('edit', ['record' => $template]);
    }

    private static function pdfFont(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->placeholder(__('pdf_fonts.theme_default'))
            // Value => label array: a Select fed by the enum would return the instance.
            ->options(array_combine(
                array_map(fn (PdfFont $font): string => $font->value, PdfFont::cases()),
                array_map(fn (PdfFont $font): string => $font->getLabel(), PdfFont::cases()),
            ))
            ->rules([Rule::enum(PdfFont::class)])
            ->nullable();
    }

    private static function prefix(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->required()
            ->regex('/^[A-Z]{1,5}$/')
            ->validationMessages(['regex' => __('settings.documents.prefix_format')]);
    }
}
