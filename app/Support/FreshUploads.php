<?php

namespace App\Support;

/**
 * Paths of the files stored during the current request by an upload field. A path sent by the
 * browser is only trusted if this request just stored it (or, for a field that edits a saved record,
 * if it is the value already saved): Filament passes any string through unchanged. Bound as a scoped
 * service, so nothing leaks from one request to the next.
 */
final class FreshUploads
{
    /** @var array<string, true> */
    private array $paths = [];

    public function remember(string $path): void
    {
        $this->paths[$path] = true;
    }

    public function has(string $path): bool
    {
        return isset($this->paths[$path]);
    }
}
