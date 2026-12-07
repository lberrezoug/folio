<?php

namespace App\Support\Data;

use App\Support\Backup\RestoreState;

/**
 * Outcome of the data reset asked from the settings page.
 */
class ResetState extends RestoreState
{
    protected const KEY = 'folio:data:reset';
}
