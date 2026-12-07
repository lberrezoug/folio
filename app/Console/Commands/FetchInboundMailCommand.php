<?php

namespace App\Console\Commands;

use App\Actions\Inbound\FetchInboundMail;
use Illuminate\Console\Command;

class FetchInboundMailCommand extends Command
{
    protected $signature = 'folio:inbound:fetch';

    protected $description = 'Read the inbound requests mailbox (website form and e-mails)';

    public function handle(FetchInboundMail $fetch): int
    {
        $result = $fetch->handle();

        $this->info(__('console.fetch_inbound_mail.summary', ['processed' => $result['processed'], 'failed' => $result['failed']]));

        return self::SUCCESS;
    }
}
