<?php

namespace App\Support\Layouts;

use App\Enums\LayoutDocumentType;
use App\Enums\LayoutStyle;
use App\Models\DocumentLayout;
use App\Support\Layouts\Free\FreeDesign;
use App\Support\Locales;
use Illuminate\Support\Facades\Cache;

/**
 * Unsaved choices of the layout editor, kept for the preview route. One entry per user,
 * cleaned when read: nothing from the browser reaches the PDF unchecked.
 */
final class LayoutPreview
{
    private const CACHE_SECONDS = 3600;

    /**
     * @param  array<array-key, mixed>  $state  raw state of the editor form
     */
    public function remember(int $userId, array $state): void
    {
        // Only a valid design is kept: the cache never holds an arbitrary client payload.
        $state['free_design'] = FreeDesign::tryFrom($state['free_design'] ?? null)?->toArray();

        Cache::put(self::key($userId), $state, self::CACHE_SECONDS);
    }

    /**
     * @return array{layout: DocumentLayout, type: LayoutDocumentType, locale: string}
     */
    public function recall(int $userId): array
    {
        $state = Cache::get(self::key($userId));
        $state = is_array($state) ? $state : [];
        $options = is_array($state['options'] ?? null) ? $state['options'] : [];
        $style = $state['base_style'] ?? null;
        $type = $state['preview_type'] ?? null;
        $locale = $state['preview_locale'] ?? null;

        return [
            'layout' => new DocumentLayout([
                'base_style' => $style instanceof LayoutStyle ? $style : (is_string($style) ? LayoutStyle::tryFrom($style) : null) ?? LayoutStyle::Classic,
                'options' => LayoutOptions::fromArray($options)->toArray(),
                // An invalid design is dropped: the renderer then falls back to the classic look.
                'free_design' => FreeDesign::tryFrom($state['free_design'] ?? null),
            ]),
            'type' => (is_string($type) ? LayoutDocumentType::tryFrom($type) : null) ?? LayoutDocumentType::Quote,
            'locale' => Locales::forClient(is_string($locale) ? $locale : null),
        ];
    }

    private static function key(int $userId): string
    {
        return 'layout-preview:'.$userId;
    }
}
