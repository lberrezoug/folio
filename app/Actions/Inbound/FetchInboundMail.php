<?php

namespace App\Actions\Inbound;

use App\Settings\InboundMailSettings;
use App\Support\Inbound\InboundMailbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads the inbound mailbox: each message becomes an inbound request, then is
 * moved out of the inbound folder. A message that fails stays in place and is
 * retried; after MAX_ATTEMPTS it is set aside in the failures folder, so it can
 * never block the mailbox. Logs never contain message content.
 */
final class FetchInboundMail
{
    public const BATCH = 20;

    public const MAX_ATTEMPTS = 3;

    /** One reading at a time: the scheduled one and the one asked for from the screen. */
    public const LOCK = 'folio:inbound:fetch';

    public function __construct(private readonly ProcessInboundMessage $process) {}

    /**
     * @return array{processed: int, failed: int, busy: bool}
     */
    public function handle(): array
    {
        $result = Cache::lock(self::LOCK, 600)->get(fn (): array => $this->read());

        return is_array($result) ? $result : ['processed' => 0, 'failed' => 0, 'busy' => true];
    }

    /**
     * @return array{processed: int, failed: int, busy: bool}
     */
    private function read(): array
    {
        $result = ['processed' => 0, 'failed' => 0, 'busy' => false];

        if (! app(InboundMailSettings::class)->isConfigured()) {
            return $result;
        }

        foreach (app(InboundMailbox::class)->pending(self::BATCH) as $pending) {
            $key = 'inbound-attempts:'.$pending->message->fingerprint();

            try {
                $this->process->handle($pending->message);
                $pending->archive();
                Cache::forget($key);
                $result['processed']++;
            } catch (Throwable $exception) {
                $attempts = (int) Cache::get($key, 0) + 1;
                Cache::put($key, $attempts, now()->addDays(7));
                Log::warning('Inbound message not processed', [
                    'exception' => $exception::class,
                    'message' => substr($pending->message->fingerprint(), 0, 16),
                    'attempt' => $attempts,
                ]);

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $pending->quarantine();
                    Cache::forget($key);
                }

                $result['failed']++;
            }
        }

        return $result;
    }
}
