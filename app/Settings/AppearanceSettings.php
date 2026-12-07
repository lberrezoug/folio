<?php

namespace App\Settings;

use App\Enums\AccentColor;
use App\Enums\InterfaceFont;
use App\Enums\InterfaceStyle;
use Spatie\LaravelSettings\Settings;
use Throwable;

/**
 * Look of the panel, shared by every user.
 */
class AppearanceSettings extends Settings
{
    /** Value of App\Enums\InterfaceFont. */
    public string $font;

    /** Value of App\Enums\InterfaceStyle. */
    public string $style;

    /** Value of App\Enums\AccentColor. */
    public string $accent;

    public static function group(): string
    {
        return 'appearance';
    }

    public function interfaceFont(): InterfaceFont
    {
        return InterfaceFont::tryFrom($this->font) ?? InterfaceFont::DEFAULT;
    }

    /**
     * Style of the current request; same fallback as the font.
     */
    public static function currentStyle(): InterfaceStyle
    {
        try {
            return InterfaceStyle::tryFrom(app(self::class)->style) ?? InterfaceStyle::DEFAULT;
        } catch (Throwable) {
            return InterfaceStyle::DEFAULT;
        }
    }

    public static function currentAccent(): AccentColor
    {
        try {
            return AccentColor::tryFrom(app(self::class)->accent) ?? AccentColor::DEFAULT;
        } catch (Throwable) {
            return AccentColor::DEFAULT;
        }
    }

    /**
     * Font of the current request; falls back to the default when the settings are not
     * readable yet (fresh install before migrations, broken database).
     */
    public static function currentFont(): InterfaceFont
    {
        try {
            return app(self::class)->interfaceFont();
        } catch (Throwable) {
            return InterfaceFont::DEFAULT;
        }
    }
}
