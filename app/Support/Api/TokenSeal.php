<?php

namespace App\Support\Api;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Fingerprints of the tokens that may still be used, kept in a file outside the database and
 * the backups. A token needs its database row AND its seal: loading an older database, by any
 * means, cannot revive a revoked token. A missing or unreadable file refuses every token.
 */
final class TokenSeal
{
    public function has(string $hash): bool
    {
        return in_array($hash, $this->read(), true);
    }

    public function add(string $hash): void
    {
        $this->update(fn (array $hashes): array => [...$hashes, $hash]);
    }

    public function remove(string $hash): void
    {
        $this->update(fn (array $hashes): array => array_values(array_diff($hashes, [$hash])));
    }

    public function clear(): void
    {
        File::delete($this->path());
    }

    /**
     * @return list<string>
     */
    private function read(): array
    {
        if (! is_file($this->path())) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->path()), true);

        return is_array($data) ? array_values(array_filter($data, is_string(...))) : [];
    }

    /**
     * @param  callable(list<string>): list<string>  $change
     */
    private function update(callable $change): void
    {
        File::ensureDirectoryExists(dirname($this->path()), 0700);
        $lock = fopen($this->path().'.lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock the API token seal file.');
        }

        try {
            $temporary = $this->path().'.'.bin2hex(random_bytes(6));

            // Written aside then renamed: a reader never sees half a file.
            if (file_put_contents($temporary, json_encode($change($this->read()), JSON_THROW_ON_ERROR)) === false
                || ! chmod($temporary, 0600)
                || ! rename($temporary, $this->path())) {
                throw new RuntimeException('Cannot write the API token seal file.');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function path(): string
    {
        return (string) config('folio.api.seal_path');
    }
}
