<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A restore, or the restore test, cannot go through: the message says why.
 */
class RestoreFailed extends RuntimeException {}
