<?php

/*
 * Child process of the concurrency test: issues a draft addendum and
 * prints its number. Usage: php tests/Support/issue-addendum.php <id> <start instant>
 */

use App\Actions\Contracts\IssueContract;
use App\Models\Contract;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$wait = (float) $argv[2] - microtime(true);

if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

$addendum = Contract::query()->findOrFail((int) $argv[1]);
$app->make(IssueContract::class)->handle($addendum);

echo $addendum->number;
