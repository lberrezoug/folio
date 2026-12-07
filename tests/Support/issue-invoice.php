<?php

/*
 * Child process of the concurrency test: issues a draft invoice and
 * prints its number. Usage: php tests/Support/issue-invoice.php <id> <start instant>
 */

use App\Actions\Billing\IssueInvoice;
use App\Models\Invoice;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$wait = (float) $argv[2] - microtime(true);

if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

$invoice = Invoice::query()->findOrFail((int) $argv[1]);
$app->make(IssueInvoice::class)->handle($invoice);

echo $invoice->number;
