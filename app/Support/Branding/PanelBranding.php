<?php

namespace App\Support\Branding;

use App\Settings\IdentitySettings;
use Illuminate\Support\Facades\Storage;

/**
 * Panel logo: single access point to the files of the `branding` folder
 * of the private disk. Public URLs carry a hash of the path: a replaced
 * logo changes URL, which invalidates all caches.
 */
class PanelBranding
{
    public const DIRECTORY = 'branding';

    private const TYPES = ['image/png', 'image/jpeg'];

    /** @var array<string, bool> Path => valid file, to re-read the disk only once per request. */
    private array $checked = [];

    /** @var array<string, array{body: string, mime: string, svg: bool}|null> */
    private array $contents = [];

    public function __construct(private readonly IdentitySettings $identity) {}

    public function logoUrl(bool $dark = false): ?string
    {
        $path = $this->validPath($dark);

        if ($path === null) {
            return null;
        }

        return route($dark ? 'brand.logo-dark' : 'brand.logo', ['v' => $this->version($path)]);
    }

    /**
     * Favicon of the settings when there is a valid one, otherwise the logo.
     */
    public function faviconUrl(): ?string
    {
        $path = $this->faviconPath();

        return $path !== null ? route('brand.favicon', ['v' => $this->version($path)]) : $this->logoUrl();
    }

    /**
     * Path of the favicon file to serve, null when absent or invalid (same rules as the logo).
     */
    public function faviconPath(): ?string
    {
        return $this->checkedPath($this->identity->favicon_path);
    }

    /**
     * Path of the file to serve, or null if it is missing, outside the
     * `branding` folder or of a type other than PNG and JPG.
     */
    public function validPath(bool $dark = false): ?string
    {
        return $this->checkedPath($dark ? $this->identity->logo_dark_path : $this->identity->logo_path);
    }

    private function checkedPath(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $segments = explode('/', $path);

        if (count($segments) !== 2
            || $segments[0] !== self::DIRECTORY
            || in_array($segments[1], ['', '.', '..'], true)
            || str_contains($path, '\\')
            || str_contains($path, "\0")) {
            return null;
        }

        $this->checked[$path] ??= $this->isImage($path);

        return $this->checked[$path] ? $path : null;
    }

    private function isImage(string $path): bool
    {
        return Storage::disk('local')->exists($path) && $this->content($path) !== null;
    }

    /**
     * Content and type to serve for a validated path. An SVG is always sanitized on the fly.
     *
     * @return array{body: string, mime: string, svg: bool}|null
     */
    public function content(string $path): ?array
    {
        return $this->contents[$path] ??= $this->read($path);
    }

    /**
     * @return array{body: string, mime: string, svg: bool}|null
     */
    private function read(string $path): ?array
    {
        $disk = Storage::disk('local');
        $mime = $disk->mimeType($path) ?: null;
        $body = (string) $disk->get($path);

        if (SvgSanitizer::looksLikeSvg($path, $mime)) {
            $clean = SvgSanitizer::clean($body);

            return $clean !== null ? ['body' => $clean, 'mime' => SvgSanitizer::MIME, 'svg' => true] : null;
        }

        return in_array($mime, self::TYPES, true) ? ['body' => $body, 'mime' => (string) $mime, 'svg' => false] : null;
    }

    public function version(string $path): string
    {
        return substr(sha1($path), 0, 12);
    }
}
