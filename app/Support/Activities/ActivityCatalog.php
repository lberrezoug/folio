<?php

namespace App\Support\Activities;

use Illuminate\Support\Str;

/**
 * Official ANAE list (resources/activities/anae.php): domains > groups > activities.
 * Codes are stable 6-digit strings; labels are translated in lang/<locale>/activities.php
 * ("domains", "groups" and "codes"). The owner declares activities; templates can target a
 * domain, a group or an activity.
 */
final class ActivityCatalog
{
    /** Main activity + secondary activities. */
    public const MAX_SECONDARY = 4;

    /**
     * Official domains Folio does not offer: micro-import (080000) is the resale of goods,
     * not a service activity. Kept in the data file, filtered out here.
     */
    public const EXCLUDED_DOMAINS = ['080000'];

    /** Results shown by a search in a select. */
    private const SEARCH_LIMIT = 50;

    /** @var array{domains: array<string, array{fr: string, ar: string}>, groups: array<string, array{domain: string, fr: string, ar: string}>, activities: array<string, array{group: string, fr: string, ar: string}>}|null */
    private static ?array $data = null;

    /**
     * @return array{domains: array<string, array{fr: string, ar: string}>, groups: array<string, array{domain: string, fr: string, ar: string}>, activities: array<string, array{group: string, fr: string, ar: string}>}
     */
    private static function data(): array
    {
        if (self::$data === null) {
            /** @var array{domains: array<string, array{fr: string, ar: string}>, groups: array<string, array{domain: string, fr: string, ar: string}>, activities: array<string, array{group: string, fr: string, ar: string}>} $data */
            $data = require resource_path('activities/anae.php');
            $data['domains'] = array_diff_key($data['domains'], array_flip(self::EXCLUDED_DOMAINS));
            $data['groups'] = array_filter($data['groups'], fn (array $group): bool => ! in_array($group['domain'], self::EXCLUDED_DOMAINS, true));
            $data['activities'] = array_filter($data['activities'], fn (array $activity): bool => array_key_exists($activity['group'], $data['groups']));
            self::$data = $data;
        }

        return self::$data;
    }

    /**
     * @return array<string, array{group: string, fr: string, ar: string}>
     */
    public static function all(): array
    {
        return self::data()['activities'];
    }

    /**
     * @return array<string, array{domain: string, fr: string, ar: string}>
     */
    public static function groups(): array
    {
        return self::data()['groups'];
    }

    /**
     * @return list<string>
     */
    public static function domains(): array
    {
        return array_keys(self::data()['domains']);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::all());
    }

    public static function groupOf(string $code): ?string
    {
        return self::all()[$code]['group'] ?? null;
    }

    public static function domainOf(string $code): ?string
    {
        return self::groups()[self::groupOf($code) ?? $code]['domain'] ?? null;
    }

    public static function label(?string $code): ?string
    {
        return self::exists($code) ? __('activities.codes.'.$code) : null;
    }

    public static function domainLabel(string $domain): string
    {
        return __('activities.domains.'.$domain);
    }

    public static function groupLabel(string $group): string
    {
        return __('activities.groups.'.$group);
    }

    /**
     * "021409 - Consultant en systemes d'information" for a select.
     */
    public static function optionLabel(?string $code): ?string
    {
        return self::exists($code) ? $code.' - '.__('activities.codes.'.$code) : null;
    }

    /**
     * Activities whose code or label (current language) contains the search, grouped by domain.
     *
     * @return array<string, array<string, string>>
     */
    public static function search(?string $search): array
    {
        $needle = self::normalize((string) $search);
        $options = [];
        $count = 0;

        foreach (self::all() as $code => $activity) {
            $label = __('activities.codes.'.$code);

            // Digits search the start of the code ("0214" -> 021401...), words search the label.
            $matches = ctype_digit($needle) ? str_starts_with($code, $needle) : str_contains(self::normalize($label), $needle);

            if ($needle !== '' && ! $matches) {
                continue;
            }

            $options[self::domainLabel(self::groups()[$activity['group']]['domain'])][$code] = $code.' - '.$label;

            if (++$count >= self::SEARCH_LIMIT) {
                break;
            }
        }

        return $options;
    }

    /**
     * Every possible template scope: domains, groups and activities.
     *
     * @return list<string>
     */
    public static function templateCodes(): array
    {
        return [...self::domains(), ...array_keys(self::groups()), ...self::codes()];
    }

    /**
     * Template scopes for a select: domains and groups, plus matching activities when searching.
     *
     * @return array<string, array<string, string>>
     */
    public static function scopeOptions(?string $search = null): array
    {
        $needle = self::normalize((string) $search);
        $options = [];

        foreach (self::domains() as $domain) {
            $label = self::domainLabel($domain);
            $entries = [$domain => __('activities.whole_domain', ['domain' => $label])];

            foreach (self::groups() as $group => $data) {
                if ($data['domain'] === $domain) {
                    $entries[$group] = $group.' - '.__('activities.whole_group', ['group' => self::groupLabel($group)]);
                }
            }

            if ($needle !== '') {
                $entries = array_filter($entries, fn (string $text, string $code): bool => str_contains($code, $needle) || str_contains(self::normalize($text), $needle), ARRAY_FILTER_USE_BOTH);
            }

            if ($entries !== []) {
                $options[$label] = $entries;
            }
        }

        if ($needle !== '') {
            foreach (self::search($search) as $label => $activities) {
                $options[$label] = ($options[$label] ?? []) + $activities;
            }
        }

        return $options;
    }

    /**
     * Whether a template or service scope (domain, group or activity code) covers one of the
     * given activities. A null scope covers every activity.
     *
     * @param  list<string>  $codes
     */
    public static function covers(?string $scope, array $codes): bool
    {
        if ($scope === null) {
            return true;
        }

        foreach ($codes as $code) {
            if ($scope === $code || $scope === self::groupOf($code) || $scope === self::domainOf($code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Label of a template scope (domain, group or activity code).
     */
    public static function scopeLabel(?string $code): ?string
    {
        return match (true) {
            $code === null => null,
            self::exists($code) => self::label($code),
            array_key_exists($code, self::groups()) => self::groupLabel($code),
            in_array($code, self::domains(), true) => self::domainLabel($code),
            default => null,
        };
    }

    /**
     * Lower case without accents, so "securite" finds "Securite".
     */
    private static function normalize(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }
}
