<?php

namespace App\Support\Inbound;

interface InboundMailbox
{
    /**
     * Messages waiting in the inbound folder, oldest first.
     *
     * @return iterable<PendingInboundMessage>
     */
    public function pending(int $limit): iterable;

    /** Opens the mailbox and returns a short status line; throws on failure. */
    public function check(): string;
}
