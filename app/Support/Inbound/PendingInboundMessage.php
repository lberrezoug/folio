<?php

namespace App\Support\Inbound;

use Closure;

final readonly class PendingInboundMessage
{
    /**
     * @param  Closure(): void  $archive  Moves the message to the processed folder.
     * @param  Closure(): void  $quarantine  Moves the message to the failures folder.
     */
    public function __construct(
        public InboundMessage $message,
        private Closure $archive,
        private Closure $quarantine,
    ) {}

    public function archive(): void
    {
        ($this->archive)();
    }

    public function quarantine(): void
    {
        ($this->quarantine)();
    }
}
