<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Mission settings: conversion of hours into days (time sheets, time and materials) and
 * checklist labels copied into each new mission.
 */
class MissionSettings extends Settings
{
    public int $hours_per_day;

    /** @var list<string> */
    public array $launch_checklist;

    /** @var list<string> */
    public array $closing_checklist;

    public static function group(): string
    {
        return 'missions';
    }
}
