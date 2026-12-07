<?php

namespace App\Models;

use App\Enums\MissionSheetKind;
use App\Enums\TemplateType;
use App\Exceptions\TemplateRenderException;
use App\Models\Concerns\LogsModelActivity;
use App\Settings\DunningSettings;
use App\Support\Locales;
use App\Templates\TemplateRenderer;
use App\Templates\TemplateSource;
use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Text template (e-mail or document) editable in the interface, rendered
 * only by sandboxed Twig. Each change of subject or body
 * creates a version (SaveTemplate); history is never rewritten.
 *
 * @property int $id
 * @property string $key
 * @property TemplateType $type
 * @property string $name
 * @property string|null $subject
 * @property string $body
 * @property list<array{type: string, data: array<string, mixed>}>|null $blocks
 * @property int $version
 * @property bool $is_active
 * @property string $locale language of the text (config/locales.php)
 * @property string|null $activity ANAE domain or activity code; null = for every activity
 * @property-read Collection<int, TemplateVersion> $versions
 */
#[Fillable(['key', 'type', 'name', 'subject', 'body', 'blocks', 'is_active', 'locale', 'activity'])]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory, LogsModelActivity;

    /**
     * Keys of the shipped templates that Folio reads by itself (sending, documents, reminders).
     * Reminder steps chosen in the settings are added to them.
     */
    private const USED_KEYS = [
        'envoi-devis', 'cgp', 'proposition-envoi', 'rdv-compte-rendu', 'avancement-hebdo',
        'pv-reception', 'rapport-intervention',
    ];

    /** @var list<string> */
    protected array $sensitiveAttributes = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'version' => 1,
        'is_active' => true,
    ];

    /**
     * The template in the requested language, else in the documents default language
     * (callers warn the owner beforehand, see existsIn()).
     *
     * @throws TemplateRenderException if the template does not exist (kit not imported)
     */
    public static function forKey(string $key, ?string $locale = null): self
    {
        $default = Locales::forClient();
        $locale = Locales::forClient($locale);

        return self::query()->where('key', $key)->where('locale', $locale)->first()
            ?? self::query()->where('key', $key)->where('locale', $default)->first()
            ?? throw TemplateRenderException::missing($key);
    }

    public static function existsIn(string $key, string $locale): bool
    {
        return self::query()->where('key', $key)->where('locale', $locale)->exists();
    }

    /**
     * Warning shown before sending when the client's language has no version of the
     * template: the default language is used instead. Null when nothing is missing.
     *
     * @param  list<string>  $keys
     */
    public static function missingLanguageWarning(array $keys, string $locale): ?string
    {
        $missing = array_values(array_filter($keys, fn (string $key): bool => ! self::existsIn($key, $locale)));

        if ($missing === []) {
            return null;
        }

        return __('templates.missing_language', [
            'language' => Locales::options()[$locale] ?? $locale,
            'default' => Locales::options()[Locales::forClient()] ?? Locales::forClient(),
            'templates' => implode(', ', $missing),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function render(array $context): string
    {
        return app(TemplateRenderer::class)->render(TemplateSource::normalize($this->body), $context);
    }

    /**
     * An e-mail subject is plain text: no HTML escaping.
     *
     * @param  array<string, mixed>  $context
     */
    public function renderSubject(array $context): string
    {
        return app(TemplateRenderer::class)->render(TemplateSource::normalize($this->subject ?? ''), $context, html: false);
    }

    /**
     * Whether a part of Folio looks this template up by its key: deleting it breaks that
     * feature until the template is generated again.
     */
    public function isUsedByFolio(): bool
    {
        return in_array($this->key, [
            ...self::USED_KEYS,
            ...array_map(fn (MissionSheetKind $kind): string => $kind->templateKey(), MissionSheetKind::cases()),
            ...array_column(app(DunningSettings::class)->sortedSteps(), 'template_key'),
        ], true);
    }

    /**
     * @return HasMany<TemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class)->orderBy('version');
    }

    /**
     * @return list<string>
     */
    public function extraLoggedAttributes(): array
    {
        return ['version'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TemplateType::class,
            'version' => 'integer',
            'is_active' => 'boolean',
            'blocks' => 'array',
        ];
    }
}
