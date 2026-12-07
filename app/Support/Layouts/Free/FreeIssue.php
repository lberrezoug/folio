<?php

namespace App\Support\Layouts\Free;

/**
 * A problem the guard rails found in a free design. An "error" blocks the save (a required
 * element that would not be readable), a "warning" is shown and the save goes on.
 */
final readonly class FreeIssue
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    /**
     * @param  list<string>  $elements  ids of the elements concerned, the first one is the main one
     * @param  array<string, string>  $params  placeholders of the message
     */
    public function __construct(
        public string $severity,
        public string $code,
        public array $elements,
        public array $params = [],
    ) {}

    public function isError(): bool
    {
        return $this->severity === self::ERROR;
    }

    public function message(): string
    {
        return (string) __('layouts.free.issues.'.$this->code, $this->params);
    }

    /**
     * Key used to report the same problem only once across several samples.
     */
    public function key(): string
    {
        return $this->severity.'|'.$this->code.'|'.implode(',', $this->elements);
    }

    /**
     * @return array{severity: string, code: string, elements: list<string>, message: string}
     */
    public function toArray(): array
    {
        return ['severity' => $this->severity, 'code' => $this->code, 'elements' => $this->elements, 'message' => $this->message()];
    }
}
