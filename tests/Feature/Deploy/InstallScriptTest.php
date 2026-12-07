<?php

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * install.sh is run for real with a stand-in "docker" command (no container is started): what is
 * checked is what it asks and what it refuses, never a reverse proxy in particular.
 */
function installRoot(): string
{
    $dir = sys_get_temp_dir().'/folio-install-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($dir.'/bin');
    File::ensureDirectoryExists($dir.'/app');

    // A reverse proxy network called "mynet" exists; there is no registry to pull the image from.
    File::put($dir.'/bin/docker', <<<'SH'
#!/usr/bin/env bash
case "$1" in
    info) exit 0 ;;
    compose) [ "$2" = "version" ] && exit 0; exit 0 ;;
    network)
        case "$2" in
            ls) printf 'bridge\nmynet\nhost\nnone\n'; exit 0 ;;
            inspect) [ "$3" = "mynet" ] && { echo "172.30.0.0/16 "; exit 0; }; exit 1 ;;
        esac ;;
    image|pull) exit 1 ;;
esac
exit 0
SH);
    chmod($dir.'/bin/docker', 0755);

    return $dir;
}

function runInstall(string $root, array $args = [], array $env = [], string $input = ''): ProcessResult
{
    return Process::path($root)->timeout(30)->input($input)->env($env + [
        'PATH' => $root.'/bin:'.getenv('PATH'),
        'FOLIO_DIR' => $root.'/app',
        'FOLIO_VERSION' => '9.9.9',
    ])->run(['bash', base_path('dist/install.sh'), ...$args]);
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/folio-install-*') ?: [] as $dir) {
        File::deleteDirectory($dir);
    }
});

it('is valid shell', function () {
    expect(Process::run(['bash', '-n', base_path('dist/install.sh')])->successful())->toBeTrue();
});

it('does not name any particular reverse proxy network or range as a default', function () {
    $files = [base_path('dist/install.sh'), base_path('dist/compose.proxy.yml'), base_path('dist/compose.yml'), base_path('dist/env.example')];

    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toContain('bw-services');
    }

    expect(file_get_contents(base_path('dist/install.sh')))->toContain('ask_required FOLIO_PROXY_NETWORK');
});

it('refuses to guess the proxy network when it runs without questions', function () {
    $result = runInstall(installRoot(), ['--yes']);

    expect($result->successful())->toBeFalse()
        ->and($result->errorOutput())->toContain('FOLIO_PROXY_NETWORK')->toContain('docker network ls');
});

it('lists the networks of the server, asks again on an empty answer, and refuses an unknown network', function () {
    $root = installRoot();

    $result = runInstall($root, input: "\nfolio.example.com\n\n\nnonet\n");

    expect($result->successful())->toBeFalse()
        ->and($result->output())->toContain("\n  mynet\n")->not->toContain("\n  bridge\n")->not->toContain("\n  host\n")->not->toContain("\n  none\n")->not->toContain('bw-services')
        ->and($result->errorOutput())->toContain('network nonet does not exist')
        ->and(file_exists($root.'/app/.env'))->toBeFalse();
});

it('accepts the network of the environment, then stops on the missing image without writing anything', function () {
    $root = installRoot();

    $result = runInstall($root, env: ['FOLIO_PROXY_NETWORK' => 'mynet'], input: "\nfolio.example.com\n\n\n\n\n\n\n\n\n");

    expect($result->errorOutput())->toContain('not found: check the version')->not->toContain('does not exist')
        ->and(file_exists($root.'/app/.env'))->toBeFalse();
});

it('keeps the network of an existing installation on an update', function () {
    $root = installRoot();
    File::put($root.'/app/.env', "FOLIO_MODE=proxy\nFOLIO_DOMAIN=folio.example.com\nFOLIO_PROXY_NETWORK=mynet\nFOLIO_PROXY_SUBNET=172.30.0.0/16\n");

    $result = runInstall($root, ['--yes']);

    expect($result->errorOutput())->toContain('not found: check the version')->not->toContain('FOLIO_PROXY_NETWORK');
});

it('does not ask for a proxy network in standalone mode', function () {
    $result = runInstall(installRoot(), ['--yes'], ['FOLIO_MODE' => 'standalone']);

    expect($result->errorOutput())->toContain('not found: check the version')->not->toContain('FOLIO_PROXY_NETWORK');
});
