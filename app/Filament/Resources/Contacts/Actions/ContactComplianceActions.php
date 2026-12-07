<?php

namespace App\Filament\Resources\Contacts\Actions;

use App\Actions\Compliance\AnonymizeContact;
use App\Exceptions\ComplianceException;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Support\PasswordConfirmation;
use App\Models\Contact;
use App\Models\User;
use App\Pdf\ContactDataPdf;
use App\Support\Compliance\ContactDataExport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Data subject rights (law 18-07) on a contact's page: export of their
 * data and anonymization. Password requested again; each operation is
 * logged in the "compliance" log, without any value.
 */
final class ContactComplianceActions
{
    public static function group(): ActionGroup
    {
        return ActionGroup::make([
            self::export('exportJson', __('contacts.compliance.export_json'), 'json'),
            self::export('exportPdf', __('contacts.compliance.export_pdf'), 'pdf'),
            self::anonymize(),
        ])->label(__('contacts.compliance.group'))->visible(fn (): bool => auth()->user()?->isOwner() ?? false)->icon(Heroicon::OutlinedShieldCheck)->button()->color('gray');
    }

    /**
     * Exporting or erasing personal data stays with the owner, whatever the role may edit in the CRM.
     */
    private static function ownerMayHandle(Contact $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner() && $user->can('update', $record);
    }

    private static function anonymize(): Action
    {
        return Action::make('anonymize')
            ->label(__('contacts.compliance.anonymize'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('contacts.compliance.anonymize_heading'))
            ->modalDescription(__('contacts.compliance.anonymize_description'))
            ->modalSubmitActionLabel(__('contacts.compliance.anonymize_submit'))
            ->schema([PasswordConfirmation::field()])
            ->authorize(fn (Contact $record): bool => self::ownerMayHandle($record))
            ->action(function (Contact $record, Action $action): void {
                try {
                    app(AnonymizeContact::class)->handle($record);
                } catch (ComplianceException $exception) {
                    Notification::make()->danger()->title(__('contacts.compliance.anonymize_failed'))->body($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title(__('contacts.compliance.anonymized'))->send();
                $action->redirect(ContactResource::getUrl());
            });
    }

    private static function export(string $name, string $label, string $format): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading($label)
            ->modalSubmitActionLabel(__('contacts.compliance.download'))
            ->hidden(fn (Contact $record): bool => $record->isAnonymized())
            ->authorize(fn (Contact $record): bool => self::ownerMayHandle($record))
            ->schema([PasswordConfirmation::field()])
            ->action(function (Contact $record) use ($format): StreamedResponse {
                [$content, $filename, $type] = $format === 'json'
                    ? [app(ContactDataExport::class)->json($record), app(ContactDataExport::class)->filename($record, 'json'), 'application/json']
                    : [app(ContactDataPdf::class)->render($record), app(ContactDataPdf::class)->filename($record), 'application/pdf'];

                activity('compliance')
                    ->performedOn($record)
                    ->event('exported')
                    ->withProperties(['format' => $format])
                    ->log('Export des données personnelles');

                return response()->streamDownload(function () use ($content): void {
                    echo $content;
                }, $filename, ['Content-Type' => $type]);
            });
    }
}
