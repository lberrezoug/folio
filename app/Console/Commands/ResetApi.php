<?php

namespace App\Console\Commands;

use App\Support\Api\ApiAccess;
use Illuminate\Console\Command;

/**
 * For a database loaded by hand (rollback, disaster recovery): Folio cannot notice it, so the
 * tokens stay usable and older sharing choices come back. Run this before reopening Folio.
 */
class ResetApi extends Command
{
    protected $signature = 'folio:api:reset';

    protected $description = 'Destroy the API tokens, turn the API off and tell its clients to read everything again';

    public function handle(ApiAccess $api): int
    {
        $api->reset();

        activity('security')->causedByAnonymous()->event('api reset')->log('API fermée depuis la console');

        $this->info(__('console.reset_api.done'));

        return self::SUCCESS;
    }
}
