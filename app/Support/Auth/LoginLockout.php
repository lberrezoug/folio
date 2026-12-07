<?php

namespace App\Support\Auth;

use Illuminate\Contracts\Cache\Repository;

/**
 * Increasing lockout of logins per IP address.
 *
 * Failures (password or MFA code) are counted over 24 h. Every
 * FAILURES_PER_STEP failures, the IP is blocked for a growing duration:
 * 1 min, then 15 min, then 1 h for each following level.
 * A successful login resets the counter to zero.
 */
class LoginLockout
{
    public const FAILURES_PER_STEP = 5;

    /** @var list<int> Successive lockout durations, in seconds. */
    public const LOCKOUT_SECONDS = [60, 900, 3600];

    private const WINDOW_SECONDS = 86400;

    public function __construct(private Repository $cache) {}

    public function availableIn(string $ip): int
    {
        $until = $this->cache->get($this->lockKey($ip));

        if (! is_int($until)) {
            return 0;
        }

        return max(0, $until - now()->getTimestamp());
    }

    /**
     * Counts a failure. Returns the duration of the lockout it triggers (0 if it
     * triggers none): Login then notifies the owner, once per level.
     */
    public function recordFailure(string $ip): int
    {
        $failures = $this->failures($ip) + 1;

        $this->cache->put($this->failuresKey($ip), $failures, self::WINDOW_SECONDS);

        if ($failures % self::FAILURES_PER_STEP !== 0) {
            return 0;
        }

        $step = intdiv($failures, self::FAILURES_PER_STEP) - 1;
        $seconds = self::LOCKOUT_SECONDS[min($step, count(self::LOCKOUT_SECONDS) - 1)];

        $this->cache->put($this->lockKey($ip), now()->getTimestamp() + $seconds, $seconds);

        return $seconds;
    }

    public function failures(string $ip): int
    {
        return (int) $this->cache->get($this->failuresKey($ip), 0);
    }

    public function clear(string $ip): void
    {
        $this->cache->forget($this->failuresKey($ip));
        $this->cache->forget($this->lockKey($ip));
    }

    private function failuresKey(string $ip): string
    {
        return 'login-lockout:failures:'.sha1($ip);
    }

    private function lockKey(string $ip): string
    {
        return 'login-lockout:until:'.sha1($ip);
    }
}
