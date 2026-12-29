<?php

namespace App\Support\Compliance;

use App\Models\AcceptanceReport;
use App\Models\ActiveSession;
use App\Models\ApiReference;
use App\Models\ApiRemoval;
use App\Models\ApiTaskReference;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Document;
use App\Models\DocumentLayout;
use App\Models\DocumentVersion;
use App\Models\DunningDraft;
use App\Models\InboundRequest;
use App\Models\Interaction;
use App\Models\InterventionReport;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Mission;
use App\Models\MissionChecklistItem;
use App\Models\MissionSheet;
use App\Models\MissionTask;
use App\Models\Opportunity;
use App\Models\Payment;
use App\Models\PipelineStage;
use App\Models\PreparedMission;
use App\Models\ProcessingActivity;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;
use App\Models\Service;
use App\Models\Template;
use App\Models\TemplateVersion;
use App\Models\TimeEntry;
use App\Models\TimeSheet;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserInvitation;
use App\Settings\ComplianceSettings;
use App\Settings\DocumentSettings;
use App\Settings\DunningSettings;
use App\Settings\FiscalSettings;
use App\Settings\IdentitySettings;
use App\Settings\MissionSettings;
use App\Settings\TaxSettings;
use App\Support\CsvCell;
use BackedEnum;
use DateTimeInterface;
use Generator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelSettings\Settings;
use Stringable;
use ZipArchive;

/**
 * Full export of Folio data: one JSON file and one
 * CSV file per dataset, the settings and the attached files, in a
 * zip archive placed on the private disk (exports/<uuid>.zip). Encrypted fields
 * are decrypted: the archive contains personal data in clear. It is
 * downloaded once through a signed link reserved for the owner, then deleted;
 * a forgotten archive is purged after one hour. Account secrets
 * (password, MFA, "remember me" token) never leave.
 */
final class FullDataExport
{
    public const DIRECTORY = 'exports';

    /** Lifetime of an undownloaded archive and of its link. */
    public const TTL_MINUTES = 60;

    /** Working files of build(), under storage/ (outside the private disk and the backup). */
    public const TEMP_DIRECTORY = 'app/export-temp';

    /** @var array<string, class-string<Model>> */
    public const DATASETS = [
        'entreprises' => Company::class,
        'contacts' => Contact::class,
        'adresses_secondaires_contacts' => ContactEmail::class,
        'echanges' => Interaction::class,
        'demandes_entrantes' => InboundRequest::class,
        'etapes_pipeline' => PipelineStage::class,
        'opportunites' => Opportunity::class,
        'prestations' => Service::class,
        'devis_proformas' => SalesDocument::class,
        'lignes_devis_proformas' => SalesDocumentLine::class,
        'factures' => Invoice::class,
        'lignes_factures' => InvoiceLine::class,
        'avoirs' => CreditNote::class,
        'paiements' => Payment::class,
        'brouillons_relance' => DunningDraft::class,
        'contrats' => Contract::class,
        'documents' => Document::class,
        'versions_documents' => DocumentVersion::class,
        'missions_preparees' => PreparedMission::class,
        'missions' => Mission::class,
        'taches_mission' => MissionTask::class,
        'checklist_mission' => MissionChecklistItem::class,
        'releves_temps' => TimeSheet::class,
        'temps_passes' => TimeEntry::class,
        'pv_reception' => AcceptanceReport::class,
        'rapports_intervention' => InterventionReport::class,
        'fiches_mission' => MissionSheet::class,
        'modeles' => Template::class,
        'versions_modeles' => TemplateVersion::class,
        'modeles_mise_en_page' => DocumentLayout::class,
        'registre_traitements' => ProcessingActivity::class,
        'utilisateurs' => User::class,
        'invitations_utilisateurs' => UserInvitation::class,
    ];

    /** Technical security data (sessions, recognized devices): excluded from the export. */
    public const EXCLUDED_MODELS = [
        ActiveSession::class,
        // Access tokens and their bookkeeping: no use outside this installation.
        ApiReference::class,
        ApiRemoval::class,
        ApiTaskReference::class,
        ApiToken::class,
        UserDevice::class,
    ];

    /** @var list<class-string<Settings>> */
    public const SETTINGS = [
        ComplianceSettings::class,
        DocumentSettings::class,
        DunningSettings::class,
        FiscalSettings::class,
        IdentitySettings::class,
        MissionSettings::class,
        TaxSettings::class,
    ];

    /** Columns never exported, whatever the model. */
    private const SECRET_COLUMNS = [
        'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes',
        'token_hash',
        // Blind indexes and fingerprints derive from APP_KEY: no use outside Folio.
        'email_hash', 'from_email_hash', 'message_hash',
    ];

    /**
     * Exported datasets, activity log included.
     *
     * @return array<string, class-string<Model>>
     */
    public function datasets(): array
    {
        /** @var class-string<Model> $activity */
        $activity = config('activitylog.activity_model');

        return [...self::DATASETS, 'journal_activite' => $activity];
    }

    /**
     * Rows of a dataset, casts applied (encrypted fields in clear),
     * soft-deleted items included.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $dataset): array
    {
        return iterator_to_array($this->cursor($dataset), false);
    }

    /**
     * Same rows as rows(), one by one, in chunks of 200: memory does not depend
     * on the size of the dataset.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function cursor(string $dataset): Generator
    {
        $class = $this->datasets()[$dataset] ?? throw new InvalidArgumentException("Jeu de données inconnu : {$dataset}.");
        $model = new $class;
        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        foreach ($query->orderBy($model->getKeyName())->lazy(200) as $record) {
            yield $record->makeHidden(self::SECRET_COLUMNS)->attributesToArray();
        }
    }

    /**
     * Application settings, indexed by group (encrypted fields in clear).
     *
     * @return array<string, array<string, mixed>>
     */
    public function settings(): array
    {
        $settings = [];

        foreach (self::SETTINGS as $class) {
            $settings[$class::group()] = app($class)->toArray();
        }

        return $settings;
    }

    /**
     * Builds the archive on the private disk and returns its relative path.
     */
    public function build(): string
    {
        $disk = Storage::disk('local');
        $this->pruneExpired();
        $disk->makeDirectory(self::DIRECTORY);

        $path = self::DIRECTORY.'/'.Str::uuid()->toString().'.zip';
        $zip = new ZipArchive;

        if ($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Impossible de créer l'archive d'export.");
        }

        // ZipArchive only reads added files at close(): each dataset
        // is written line by line to a temporary file, deleted after close().
        $workDir = storage_path(self::TEMP_DIRECTORY.'/'.Str::uuid()->toString());
        File::ensureDirectoryExists($workDir);

        try {
            $zip->addFromString('LISEZMOI.txt', $this->readme());

            foreach (array_keys($this->datasets()) as $dataset) {
                $json = "{$workDir}/{$dataset}.json";
                $csv = "{$workDir}/{$dataset}.csv";
                $this->writeDataset($dataset, $json, $csv);
                $zip->addFile($json, "json/{$dataset}.json");
                $zip->addFile($csv, "csv/{$dataset}.csv");
            }

            $zip->addFromString('json/parametres.json', $this->json($this->settings()));

            foreach ($disk->allFiles() as $file) {
                if (str_starts_with($file, self::DIRECTORY.'/') || basename($file) === '.gitignore') {
                    continue;
                }

                $zip->addFile($disk->path($file), 'fichiers/'.$file);
            }
        } finally {
            try {
                $zip->close();
            } finally {
                File::deleteDirectory($workDir);
            }
        }

        return $path;
    }

    /**
     * Signed download link, valid for one hour, tied to the account that requested it.
     */
    public function downloadUrl(string $path, User $user): string
    {
        return URL::temporarySignedRoute('exports.download', now()->addMinutes(self::TTL_MINUTES), [
            'export' => basename($path, '.zip'),
            'user' => $user->id,
        ]);
    }

    /**
     * Deletes archives older than their lifetime (forgotten download).
     */
    public function pruneExpired(): int
    {
        $disk = Storage::disk('local');
        $limit = now()->subMinutes(self::TTL_MINUTES)->getTimestamp();
        $deleted = 0;

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $limit && $disk->delete($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function filename(): string
    {
        return 'folio-export-'.now()->format('Y-m-d-His').'.zip';
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Writes a dataset line by line: an indented JSON array and a CSV in the
     * revenue book format (UTF-8 with BOM, ";" separator, formulas
     * neutralized, structured values as JSON). The CSV columns are those of
     * the first row: all rows of a model have the same attributes.
     */
    private function writeDataset(string $dataset, string $jsonPath, string $csvPath): void
    {
        $json = fopen($jsonPath, 'wb');
        $csv = fopen($csvPath, 'wb');

        if ($json === false || $csv === false) {
            throw new RuntimeException("Impossible d'écrire le jeu de données {$dataset}.");
        }

        try {
            fwrite($csv, "\xEF\xBB\xBF");
            $columns = null;

            foreach ($this->cursor($dataset) as $row) {
                if ($columns === null) {
                    $columns = array_keys($row);
                    fputcsv($csv, $columns, ';', '"', '');
                    fwrite($json, "[\n    ");
                } else {
                    fwrite($json, ",\n    ");
                }

                // A JSON string never contains a raw line break: it is safe to indent.
                fwrite($json, str_replace("\n", "\n    ", $this->json($row)));
                fputcsv($csv, array_map(fn (string $column): string => $this->cell($row[$column] ?? null), $columns), ';', '"', '');
            }

            fwrite($json, $columns === null ? '[]' : "\n]");

            if ($columns === null) {
                fwrite($csv, "\n");
            }
        } finally {
            fclose($json);
            fclose($csv);
        }
    }

    private function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            is_string($value) => CsvCell::safe($value),
            $value instanceof Stringable => CsvCell::safe((string) $value),
            default => CsvCell::safe(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        };
    }

    private function readme(): string
    {
        return implode("\n", [
            'Export complet des données de Folio',
            'Généré le '.now()->format('d/m/Y à H:i').' ('.config('app.timezone').').',
            '',
            'json/      un fichier par jeu de données, champs chiffrés en clair ; parametres.json pour les réglages',
            'csv/       les mêmes données pour un tableur (UTF-8, séparateur « ; »)',
            'fichiers/  pièces jointes : justificatifs de paiement, devis signés, documents',
            '',
            'Cette archive contient des données personnelles et fiscales en clair.',
            'La conserver chiffrée, hors ligne, et la détruire quand elle ne sert plus.',
            '',
        ]);
    }
}
