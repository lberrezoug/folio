<?php

use App\Support\Auth\LoginLockout;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

function lockout(): LoginLockout
{
    return new LoginLockout(new Repository(new ArrayStore));
}

function fail(LoginLockout $lockout, int $times, string $ip = '203.0.113.7'): void
{
    foreach (range(1, $times) as $i) {
        $lockout->recordFailure($ip);
    }
}

it('does not lock before the fifth failure', function () {
    $lockout = lockout();

    fail($lockout, 4);

    expect($lockout->availableIn('203.0.113.7'))->toBe(0);
});

it('lengthens the lockout at each tier', function (int $failures, int $seconds) {
    $lockout = lockout();

    fail($lockout, $failures);

    expect($lockout->availableIn('203.0.113.7'))->toBe($seconds);
})->with([
    '5 failures: 1 min' => [5, 60],
    '10 failures: 15 min' => [10, 900],
    '15 failures: 1 h' => [15, 3600],
    '20 failures: 1 h' => [20, 3600],
]);

it('only locks the offending IP address', function () {
    $lockout = lockout();

    fail($lockout, 5);

    expect($lockout->availableIn('198.51.100.1'))->toBe(0);
});

it('resets the counter after a successful login', function () {
    $lockout = lockout();

    fail($lockout, 5);
    $lockout->clear('203.0.113.7');
    fail($lockout, 4);

    expect($lockout->availableIn('203.0.113.7'))->toBe(0);
});
