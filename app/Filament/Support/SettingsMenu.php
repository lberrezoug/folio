<?php

namespace App\Filament\Support;

use App\Filament\Pages\Security\ActiveSessions;
use App\Filament\Pages\Settings\ApiPage;
use App\Filament\Pages\Settings\BackupsPage;
use App\Filament\Pages\Settings\DataExportPage;
use App\Filament\Pages\Settings\DataPage;
use App\Filament\Pages\Settings\ManageAppearance;
use App\Filament\Pages\Settings\ManageCompliance;
use App\Filament\Pages\Settings\ManageDocuments;
use App\Filament\Pages\Settings\ManageDunning;
use App\Filament\Pages\Settings\ManageFiscal;
use App\Filament\Pages\Settings\ManageIdentity;
use App\Filament\Pages\Settings\ManageInboundMail;
use App\Filament\Pages\Settings\ManageMail;
use App\Filament\Pages\Settings\ManageMissions;
use App\Filament\Pages\Settings\ManageTax;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\DocumentLayouts\DocumentLayoutResource;
use App\Filament\Resources\PipelineStages\PipelineStageResource;
use App\Filament\Resources\ProcessingActivities\ProcessingActivityResource;
use App\Filament\Resources\UserInvitations\UserInvitationResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Pages\Page;
use Filament\Resources\Resource;

/**
 * Every settings screen, in topic columns for the Settings page. They are not in the sidebar:
 * the Settings page (user menu) is the only way in. Each entry is shown only to users
 * allowed to open it; the screens keep their own access checks.
 */
final class SettingsMenu
{
    /**
     * Blocks of the Settings page, each made of topic columns (keys of App\Filament\Support\Themes).
     *
     * @var array<string, array<string, list<class-string<Page>|class-string<resource>>>>
     */
    private const SECTIONS = [
        'general' => [
            'company' => [ManageIdentity::class, ManageAppearance::class],
            'security' => [UserResource::class, UserInvitationResource::class, ActiveSessions::class, ActivityResource::class],
            'mail' => [ManageMail::class, ManageInboundMail::class],
            'data' => [BackupsPage::class, DataExportPage::class, ApiPage::class, DataPage::class, ManageCompliance::class, ProcessingActivityResource::class],
        ],
        'modules' => [
            'prospecting' => [PipelineStageResource::class],
            'sales' => [ManageDocuments::class, DocumentLayoutResource::class, ManageTax::class, ManageFiscal::class, ManageDunning::class],
            'missions' => [ManageMissions::class],
        ],
    ];

    /**
     * @return list<class-string<Page>|class-string<resource>>
     */
    public static function classes(): array
    {
        return array_merge(...array_values(array_map(
            fn (array $columns): array => array_merge(...array_values($columns)),
            self::SECTIONS,
        )));
    }

    /**
     * Blocks and columns visible to the current user, empty ones removed.
     *
     * @return list<array{key: string, label: string, columns: list<array{key: string, label: string, icon: string, items: list<array{label: string, url: ?string}>}>}>
     */
    public static function sections(): array
    {
        $sections = [];

        foreach (self::SECTIONS as $sectionKey => $columns) {
            $visible = [];

            foreach ($columns as $theme => $classes) {
                $items = [];

                foreach ($classes as $class) {
                    if (self::allows($class)) {
                        $items[] = [
                            'label' => $class::getNavigationLabel(),
                            'url' => is_subclass_of($class, Resource::class) ? $class::getUrl('index') : $class::getUrl(),
                        ];
                    }
                }

                if ($items !== []) {
                    $visible[] = ['key' => $theme, 'label' => Themes::label($theme), 'icon' => Themes::icon($theme), 'items' => $items];
                }
            }

            if ($visible !== []) {
                $sections[] = ['key' => $sectionKey, 'label' => __('settings_menu.sections.'.$sectionKey), 'columns' => $visible];
            }
        }

        return $sections;
    }

    /**
     * @param  class-string<Page>|class-string<resource>  $class
     */
    private static function allows(string $class): bool
    {
        return is_subclass_of($class, Resource::class) ? $class::canViewAny() : $class::canAccess();
    }
}
