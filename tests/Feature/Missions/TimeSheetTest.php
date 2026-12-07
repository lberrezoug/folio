<?php

use App\Actions\Missions\BuildTimeSheet;
use App\Actions\Missions\CreateTimeAndMaterialsInvoice;
use App\Actions\Missions\ValidateTimeSheet;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\TimeSheetStatus;
use App\Exceptions\LockedDocumentException;
use App\Exceptions\MissionException;
use App\Models\Mission;
use App\Models\TimeEntry;
use App\Models\TimeSheet;
use App\Settings\MissionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00', 'Africa/Algiers'));
    $this->mission = Mission::factory()->withDailyRate('25000.00')->create();
    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-11-03', 'minutes' => 480]);
    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-11-04', 'minutes' => 240]);
    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-12-01', 'minutes' => 480]);
});

function validatedNovemberSheet(Mission $mission): TimeSheet
{
    $sheet = app(BuildTimeSheet::class)->handle($mission, 2026, 11);

    return app(ValidateTimeSheet::class)->handle($sheet, 'Amine Haddad', CarbonImmutable::parse('2026-12-01'));
}

it('groups the month\'s time entries into a draft time sheet', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);

    expect($sheet->status)->toBe(TimeSheetStatus::Draft)
        ->and($sheet->label())->toBe('novembre 2026')
        ->and($sheet->entries)->toHaveCount(2)
        ->and($sheet->total_minutes)->toBe(720)
        ->and((string) $sheet->days(8))->toBe('1.50');
});

it('rebuilds the same time sheet with the entries added since', function () {
    $first = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);
    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-11-20', 'minutes' => 60]);

    $again = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);

    expect($again->id)->toBe($first->id)->and($again->total_minutes)->toBe(780);
});

it('refuses an empty time sheet', function () {
    app(BuildTimeSheet::class)->handle($this->mission, 2026, 10);
})->throws(MissionException::class, 'Aucun temps saisi pour octobre 2026 : le relevé serait vide.');

it('freezes the time entries of a validated time sheet', function () {
    $sheet = validatedNovemberSheet($this->mission);

    $sheet->entries()->first()->update(['minutes' => 60]);
})->throws(LockedDocumentException::class);

it('recomputes the total on validation after a time correction', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);
    $sheet->entries()->first()->update(['minutes' => 60]);
    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-11-20', 'minutes' => 120]);

    $validated = app(ValidateTimeSheet::class)->handle($sheet->fresh(), 'Amine Haddad', CarbonImmutable::parse('2026-12-01'));

    expect($validated->total_minutes)->toBe(60 + 240 + 120)
        ->and($validated->entries()->count())->toBe(3);
});

it('freezes the hours per day retained at validation', function () {
    $sheet = validatedNovemberSheet($this->mission);

    $settings = app(MissionSettings::class);
    $settings->hours_per_day = 6;
    $settings->save();

    expect($sheet->fresh()->hours_per_day)->toBe(8)
        ->and((string) $sheet->fresh()->days(6))->toBe('1.50');
});

it('refuses to validate a time sheet whose entries were all deleted', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);
    $sheet->entries->each->delete();

    app(ValidateTimeSheet::class)->handle($sheet->fresh(), 'Amine Haddad', CarbonImmutable::parse('2026-12-01'));
})->throws(MissionException::class, 'le relevé serait vide');

it('refuses a time entry dated in a month whose time sheet is validated', function () {
    validatedNovemberSheet($this->mission);

    TimeEntry::factory()->for($this->mission)->create(['worked_on' => '2026-11-15', 'minutes' => 60]);
})->throws(ValidationException::class);

it('detaches a time entry moved outside the month of its draft time sheet', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);
    $entry = $sheet->entries->first();

    $entry->update(['worked_on' => '2026-12-05']);

    expect($entry->fresh()->time_sheet_id)->toBeNull();
});

it('refuses the time-and-materials invoice with a zero quantity', function () {
    $mission = Mission::factory()->withDailyRate('25000.00')->create();
    TimeEntry::factory()->for($mission)->create(['worked_on' => '2026-11-03', 'minutes' => 1]);
    $sheet = app(BuildTimeSheet::class)->handle($mission, 2026, 11);
    $sheet = app(ValidateTimeSheet::class)->handle($sheet, 'Amine Haddad', CarbonImmutable::parse('2026-12-01'));

    app(CreateTimeAndMaterialsInvoice::class)->handle($sheet);
})->throws(MissionException::class, 'quantité');

it('refuses a validation dated in the future', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);

    app(ValidateTimeSheet::class)->handle($sheet, 'Amine Haddad', CarbonImmutable::parse('2026-12-10'));
})->throws(MissionException::class, 'La date de validation ne peut pas être dans le futur.');

it('creates the draft time-and-materials invoice of a validated time sheet', function () {
    $sheet = validatedNovemberSheet($this->mission);

    $invoice = app(CreateTimeAndMaterialsInvoice::class)->handle($sheet);

    expect($invoice->type)->toBe(InvoiceType::TimeAndMaterials)
        ->and($invoice->status)->toBe(InvoiceStatus::Draft)
        ->and($invoice->number)->toBeNull()
        ->and($invoice->mission_id)->toBe($this->mission->id)
        ->and($invoice->time_sheet_id)->toBe($sheet->id)
        ->and($invoice->lines)->toHaveCount(1)
        ->and((string) $invoice->lines->first()->quantity)->toBe('1.50')
        ->and((string) $invoice->total)->toBe('37500.00')
        ->and($invoice->lines->first()->description)->toBe('Prestation en régie — novembre 2026');
});

it('refuses the time-and-materials invoice of a non-validated time sheet', function () {
    $sheet = app(BuildTimeSheet::class)->handle($this->mission, 2026, 11);

    app(CreateTimeAndMaterialsInvoice::class)->handle($sheet);
})->throws(MissionException::class, 'Le relevé doit être validé par le client avant la facture de régie.');

it('refuses a second time-and-materials invoice for the same time sheet', function () {
    $sheet = validatedNovemberSheet($this->mission);
    app(CreateTimeAndMaterialsInvoice::class)->handle($sheet);

    app(CreateTimeAndMaterialsInvoice::class)->handle($sheet->fresh());
})->throws(MissionException::class, 'Le relevé de novembre 2026 a déjà sa facture de régie.');

it('refuses the time-and-materials invoice without a daily rate', function () {
    $this->mission->update(['daily_rate' => null]);
    $sheet = validatedNovemberSheet($this->mission);

    app(CreateTimeAndMaterialsInvoice::class)->handle($sheet);
})->throws(MissionException::class, 'Indiquez le taux journalier de la mission avant la facture de régie.');
