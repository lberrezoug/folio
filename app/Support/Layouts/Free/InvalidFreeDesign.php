<?php

namespace App\Support\Layouts\Free;

use InvalidArgumentException;

/**
 * A free design that does not pass the server checks; carries every problem found.
 */
final class InvalidFreeDesign extends InvalidArgumentException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid free design: '.implode('; ', $errors));
    }
}
