<?php

namespace App\Support\Api;

use App\Models\ApiReference;
use App\Models\ApiToken;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes a creation repeatable: one record per external reference, whatever the number of
 * requests, even simultaneous ones.
 */
final class ApiReferences
{
    public const QUOTE = 'quote';

    public const MISSION = 'mission';

    public const INVOICE = 'invoice';

    public const COMPANY = 'company';

    public const CONTACT = 'contact';

    public const CONTRACT = 'contract';

    private const ATTEMPTS = 3;

    /**
     * @template TResult
     *
     * @param  Closure(string): TResult  $existing  given the identifier of the record created earlier
     * @param  Closure(string): TResult  $create  given the identifier the new record must take; runs in a transaction
     * @return TResult
     */
    public function once(string $type, string $reference, ApiToken $token, Closure $existing, Closure $create): mixed
    {
        $known = $this->publicId($type, $reference);

        if ($known !== null) {
            return $existing($known);
        }

        try {
            return DB::transaction(function () use ($type, $reference, $token, $create): mixed {
                $publicId = (string) Str::uuid();
                // First: a simultaneous request waits here, then fails on the unique index.
                (new ApiReference)->forceFill([
                    'type' => $type, 'reference' => $reference, 'public_id' => $publicId, 'token_name' => $token->name,
                ])->save();

                return $create($publicId);
            }, self::ATTEMPTS);
        } catch (UniqueConstraintViolationException $exception) {
            return $existing($this->publicId($type, $reference) ?? throw $exception);
        }
    }

    private function publicId(string $type, string $reference): ?string
    {
        return ApiReference::query()->where('type', $type)->where('reference', $reference)->first()?->public_id;
    }
}
