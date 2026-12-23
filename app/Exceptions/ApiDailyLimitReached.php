<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A token has used all its actions of the day. Turned into a 429 by ApiActions.
 */
class ApiDailyLimitReached extends RuntimeException {}
