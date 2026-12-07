<?php

namespace App\Actions\Users;

use DomainException;

/**
 * Business refusal during account management. The message is in French and
 * is displayed as is to the user (Filament notification or link page).
 */
class UserAdministrationException extends DomainException {}
