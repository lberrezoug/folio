<?php

namespace App\Support\Auth;

/**
 * Short "Browser - System" label taken from a User-Agent, for the
 * sessions page. Indicative only: a User-Agent can be forged.
 */
final class UserAgentLabel
{
    public static function summarize(?string $agent): string
    {
        if ($agent === null || trim($agent) === '') {
            return __('settings.sessions.unknown_browser');
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => __('settings.sessions.browser'),
        };

        $system = match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system === null ? $browser : "{$browser} · {$system}";
    }
}
