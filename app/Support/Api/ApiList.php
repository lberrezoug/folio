<?php

namespace App\Support\Api;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Str;

/**
 * Shared behaviour of the API lists: the "updated_since" filter and cursor pagination.
 * Ordered by key, so that a record changed while a client reads the pages never shifts them.
 */
final class ApiList
{
    public const PER_PAGE = 50;

    public const MAX_PER_PAGE = 200;

    private const DATE = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2}))?$/';

    public static function since(Request $request): ?CarbonImmutable
    {
        $value = $request->query('updated_since');

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || preg_match(self::DATE, $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            self::invalid('updated_since', 'an ISO 8601 date, or date and time with its offset');
        }

        try {
            return CarbonImmutable::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'));
        } catch (InvalidFormatException) {
            // Right shape, impossible time or offset.
            self::invalid('updated_since', 'a real date and time');
        }
    }

    /**
     * Optional filter on another record.
     */
    public static function identifier(Request $request, string $parameter): ?string
    {
        $value = $request->query($parameter);

        if ($value !== null && (! is_string($value) || ! Str::isUuid($value))) {
            self::invalid($parameter, 'an identifier returned by the API');
        }

        return $value;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(TModel): array<string, mixed>  $present
     */
    public static function respond(Request $request, Builder $query, Closure $present): JsonResponse
    {
        $perPage = $request->query('per_page', (string) self::PER_PAGE);

        if (! is_string($perPage) || ! ctype_digit($perPage) || (int) $perPage < 1 || (int) $perPage > self::MAX_PER_PAGE) {
            self::invalid('per_page', 'a number from 1 to '.self::MAX_PER_PAGE);
        }

        $cursor = $request->query('cursor');
        $decoded = is_string($cursor) ? Cursor::fromEncoded($cursor) : null;

        if ($cursor !== null && ($decoded === null || ! is_int($decoded->toArray()['id'] ?? null))) {
            self::invalid('cursor', 'the next_cursor of the previous page');
        }

        $page = $query->orderBy('id')
            ->cursorPaginate((int) $perPage, ['*'], 'cursor', $decoded);

        return new JsonResponse([
            'data' => array_map($present, $page->items()),
            'meta' => ['per_page' => (int) $perPage, 'next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }

    private static function invalid(string $parameter, string $expected): never
    {
        throw new HttpResponseException(ApiResponse::error(422, 'invalid_parameter', "{$parameter} must be {$expected}."));
    }
}
