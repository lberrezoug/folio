<?php

namespace App\Providers;

use App\Documents\Pdf\MpdfEngine;
use App\Documents\Pdf\PdfEngine;
use App\Policies\ActivityPolicy;
use App\Settings\InboundMailSettings;
use App\Settings\MailSettings;
use App\Support\Branding\PanelBranding;
use App\Support\FreshUploads;
use App\Support\Inbound\ImapInboundMailbox;
use App\Support\Inbound\InboundMailbox;
use App\Support\Inbound\InboundMessageParser;
use App\Support\Mail\MailSettingsApplier;
use BladeUI\Icons\Factory as IconFactory;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Files stored by upload fields during one request (see PrivateDocumentUpload::guard()).
        $this->app->scoped(FreshUploads::class);

        // Folio icon set (resources/svg/folio, stroke icons of the validated mock-ups): "folio-<name>".
        $this->callAfterResolving(IconFactory::class, function (IconFactory $icons): void {
            $icons->add('folio', ['path' => resource_path('svg/folio'), 'prefix' => 'folio']);
        });

        // Inbound requests: the mailbox is built from the settings when first used.
        $this->app->bind(InboundMailbox::class, fn (): InboundMailbox => ImapInboundMailbox::fromSettings(app(InboundMailSettings::class)));
        $this->app->bind(InboundMessageParser::class, fn (): InboundMessageParser => new InboundMessageParser(self::ownAddresses(), self::formSources()));

        $this->app->singleton(PanelBranding::class);

        // Multi-page document engine: one driver chosen by config/pdf.php.
        $this->app->bind(PdfEngine::class, fn (): PdfEngine => match (config('pdf.driver')) {
            MpdfEngine::NAME => new MpdfEngine((string) config('pdf.fonts_path'), (string) config('pdf.temp_path')),
            default => throw new InvalidArgumentException('Pilote PDF inconnu : '.config('pdf.driver')),
        });
    }

    /**
     * Addresses Folio sends from or reads: a message from them is never a request.
     *
     * @return list<string>
     */
    private static function ownAddresses(): array
    {
        $addresses = [(string) config('mail.from.address')];

        try {
            $mail = app(MailSettings::class);
            $inbound = app(InboundMailSettings::class);
            $addresses = [...$addresses, (string) $mail->from_address, (string) $mail->username, (string) ($inbound->credentials()['username'] ?? '')];
        } catch (Throwable) {
            // Settings not migrated yet: config only.
        }

        return array_values(array_unique(array_filter($addresses, fn (string $address): bool => str_contains($address, '@'))));
    }

    /**
     * Website forms set up in Settings > E-mail entrant (none before the migration).
     *
     * @return list<array{name: string, sender: string|null, subject: string|null, labels: string|null}>
     */
    private static function formSources(): array
    {
        try {
            return app(InboundMailSettings::class)->formSources();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(12)->letters()->mixedCase()->numbers());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            // Generated links never follow the Host / X-Forwarded-Host headers: the debug port
            // (127.0.0.1:8080, SSH tunnel) accepts any Host and sits in the trusted proxy range.
            URL::forceRootUrl((string) config('app.url'));
        }

        // SMTP account from Settings > E-mail, applied before the first mailer is built.
        $this->app->afterResolving('mail.manager', fn () => $this->app->make(MailSettingsApplier::class)->apply());

        // Package model: automatic policy discovery does not cover it.
        Gate::policy(Activity::class, ActivityPolicy::class);

        $this->configureFilamentFormats();
        $this->configureFilamentAppearance();
    }

    /**
     * Dates as dd/mm/yyyy and amounts in DA throughout the panel.
     */
    private function configureFilamentFormats(): void
    {
        $formats = fn (Table|Schema $component) => $component
            ->defaultDateDisplayFormat('d/m/Y')
            ->defaultDateTimeDisplayFormat('d/m/Y H:i')
            ->defaultNumberLocale('fr')
            ->defaultCurrency('DZD');

        Table::configureUsing($formats);
        Schema::configureUsing($formats);

        DatePicker::configureUsing(fn (DatePicker $picker) => $picker->native(false)->displayFormat('d/m/Y'));
        DateTimePicker::configureUsing(fn (DateTimePicker $picker) => $picker->native(false)->displayFormat('d/m/Y H:i')->seconds(false));
    }

    /**
     * Reading comfort: tables keep search, sort and filters, 25 rows per page, and
     * become stacked cards on phones. Visual styles live in the compiled theme.
     */
    private function configureFilamentAppearance(): void
    {
        Table::configureUsing(fn (Table $table) => $table
            ->persistFiltersInSession()
            ->persistSearchInSession()
            ->persistSortInSession()
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->stackedOnMobile());
    }
}
