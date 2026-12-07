<?php

namespace App\Support\Backup;

use App\Exceptions\RestoreFailed;
use App\Support\Crm\EmailIndex;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;

/**
 * Moves a dump made under another APP_KEY to the current one: every encrypted
 * value is read with the old key and encrypted again, and the e-mail indexes
 * derived from the key are recomputed. The old key is never stored.
 *
 * @phpstan-import-type Dump from ArchiveReader
 */
class Rekeyer
{
    /** Blind indexes to recompute: table => [encrypted column, index column]. */
    private const INDEXES = [
        'contacts' => ['email', 'email_hash'],
        'contact_emails' => ['email', 'email_hash'],
        'inbound_requests' => ['from_email', 'from_email_hash'],
    ];

    /**
     * @param  Dump  $dump
     * @return Dump
     */
    public function rekey(array $dump, string $oldKey): array
    {
        $old = $this->encrypter($oldKey);

        try {
            $valid = $old->decryptString($dump['key_check']) === PortableDump::KEY_CHECK;
        } catch (DecryptException) {
            $valid = false;
        }

        if (! $valid) {
            throw new RestoreFailed(__('console.test_backup_restore.app_key_mismatch'));
        }

        $dump['key_check'] = Crypt::encryptString(PortableDump::KEY_CHECK);

        foreach ($dump['tables'] as $table => $data) {
            foreach ($data['rows'] as $position => $row) {
                $dump['tables'][$table]['rows'][$position] = array_map(
                    fn (mixed $value): mixed => $this->value($value, $old, $table === 'settings'),
                    $row,
                );
            }
        }

        foreach (self::INDEXES as $table => [$source, $index]) {
            $columns = $dump['tables'][$table]['columns'] ?? [];
            $from = array_search($source, $columns, true);
            $to = array_search($index, $columns, true);

            if ($from === false || $to === false) {
                continue;
            }

            foreach ($dump['tables'][$table]['rows'] as $position => $row) {
                if (is_string($row[$from])) {
                    $dump['tables'][$table]['rows'][$position][$to] = EmailIndex::hash(Crypt::decryptString($row[$from]));
                }
            }
        }

        return $dump;
    }

    /**
     * The value under the current key when the old one reads it, unchanged otherwise.
     * Settings store the encrypted string as JSON.
     */
    private function value(mixed $value, Encrypter $old, bool $json): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $payload = $json ? json_decode($value) : $value;

        // An encrypted payload is base64 JSON starting with {"iv": cheap to rule out.
        if (! is_string($payload) || ! str_starts_with($payload, 'eyJpdiI6')) {
            return $value;
        }

        try {
            $encrypted = Crypt::encryptString($old->decryptString($payload));
        } catch (DecryptException) {
            return $value;
        }

        return $json ? json_encode($encrypted, JSON_THROW_ON_ERROR) : $encrypted;
    }

    private function encrypter(string $key): Encrypter
    {
        $raw = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
        $cipher = (string) config('app.cipher');

        if (! Encrypter::supported($raw, $cipher)) {
            throw new RestoreFailed(__('backups.restore.bad_key'));
        }

        return new Encrypter($raw, $cipher);
    }
}
