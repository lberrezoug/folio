<?php

/**
 * Screens must not show text written in one language: every user-facing string goes through
 * __() (docs/translations.md). Heuristic: accented letters in string literals of the panel code
 * and in the panel views (outside Blade echoes, comments and HTML tags).
 */
function i18nAccented(string $text): bool
{
    return preg_match('/[àâäéèêëîïôöùûüçœÀÂÉÈÊÎÔÙÛÇ]/u', $text) === 1;
}

it('keeps the panel code free of hard-coded text', function () {
    $files = [app_path('Support/DashboardTodo.php'), app_path('Support/DashboardMetrics.php')];

    foreach ([app_path('Filament'), app_path('Enums')] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if (str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }
    }
    $offenders = [];

    foreach (array_unique($files) as $file) {
        foreach (file($file) ?: [] as $number => $line) {
            if (preg_match('#^\s*(//|\*|/\*)#', $line) === 1 || str_contains($line, '->log(')) {
                continue;
            }

            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/u", $line, $matches);

            foreach ($matches[1] as $literal) {
                if (i18nAccented($literal)) {
                    $offenders[] = str_replace(base_path().'/', '', $file).':'.($number + 1).': '.$literal;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps the panel views free of hard-coded text', function () {
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views/filament')));

    foreach ($iterator as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $content = (string) file_get_contents($file->getPathname());
        $content = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/\{\{.*?\}\}/s', '/\{!!.*?!!\}/s', '/<[^>]*>/s'], '', $content);

        foreach (explode("\n", $content) as $number => $line) {
            if (i18nAccented($line)) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($number + 1).': '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([]);
});
