<?php

namespace App\Support\Api;

use App\Models\ApiToken;
use SensitiveParameter;

/**
 * A new token with its value, which exists only at this moment.
 */
final class IssuedApiToken
{
    public function __construct(
        public readonly ApiToken $token,
        #[SensitiveParameter] public readonly string $plainText,
    ) {}
}
