<?php

/*
 * Child process of the concurrency test: sends one API request creating a draft quote and prints
 * the HTTP status and the identifier. Usage: php tests/Support/create-api-draft.php <company id> <start instant>
 * The token is read from the FOLIO_TEST_TOKEN environment variable.
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
config(['folio.api.seal_path' => getenv('FOLIO_TEST_SEAL')]);

$body = json_encode([
    'company_id' => $argv[1], 'subject' => 'Same request', 'external_reference' => 'SAME-1',
    'lines' => [['label' => 'Item', 'quantity' => '1', 'unit' => 'flat']],
]);
$request = Request::create('/api/v1/quotes', 'POST', server: [
    'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.getenv('FOLIO_TEST_TOKEN'),
], content: (string) $body);

$wait = (float) $argv[2] - microtime(true);

if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

$response = $app->make(Kernel::class)->handle($request);
echo $response->getStatusCode().' '.(json_decode((string) $response->getContent(), true)['data']['id'] ?? $response->getContent());
