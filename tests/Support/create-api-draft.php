<?php

/*
 * Child process of the concurrency test: sends one API request creating a draft and prints
 * the HTTP status and the identifier. Usage: php tests/Support/create-api-draft.php <path> <JSON body> <start instant>
 * The token is read from the FOLIO_TEST_TOKEN environment variable.
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
config(['folio.api.seal_path' => getenv('FOLIO_TEST_SEAL')]);

// "DELETE /path" or, by default, a POST.
[$method, $path] = str_contains($argv[1], ' ') ? explode(' ', $argv[1], 2) : ['POST', $argv[1]];
$request = Request::create($path, $method, server: [
    'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.getenv('FOLIO_TEST_TOKEN'),
], content: $argv[2]);

$wait = (float) $argv[3] - microtime(true);

if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

$response = $app->make(Kernel::class)->handle($request);
echo $response->getStatusCode().' '.(json_decode((string) $response->getContent(), true)['data']['id'] ?? '');
