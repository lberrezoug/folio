<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

/*
 * Filament 5.11 does not have all its keys in French: the page displayed the name
 * of the key ("filament-tables::table.result_count"), including in
 * labels read by screen readers. This test fails on every Filament update
 * that adds an English key without a French translation.
 */

const FILAMENT_NAMESPACES = [
    'actions' => 'filament-actions',
    'filament' => 'filament-panels',
    'forms' => 'filament-forms',
    'infolists' => 'filament-infolists',
    'notifications' => 'filament-notifications',
    'schemas' => 'filament-schemas',
    'tables' => 'filament-tables',
    'widgets' => 'filament-widgets',
];

dataset('filament_lang_files', function (): array {
    $files = [];

    foreach (FILAMENT_NAMESPACES as $package => $namespace) {
        foreach (glob(__DIR__."/../../vendor/filament/{$package}/resources/lang/en/*.php") ?: [] as $path) {
            $group = basename($path, '.php');
            $files["{$namespace}::{$group}"] = [$namespace, $group, $path];
        }
    }

    return $files;
});

it('translates every English Filament key into French', function (string $namespace, string $group, string $path) {
    $english = Arr::dot(require $path);

    $missing = array_values(array_filter(
        array_keys($english),
        fn (string $key): bool => ! Lang::hasForLocale("{$namespace}::{$group}.{$key}", 'fr'),
    ));

    expect($missing)->toBe([]);
})->with('filament_lang_files');
