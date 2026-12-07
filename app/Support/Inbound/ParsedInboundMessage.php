<?php

namespace App\Support\Inbound;

use App\Enums\InboundSource;

final readonly class ParsedInboundMessage
{
    public function __construct(
        public InboundSource $source,
        public bool $automatic,
        public string $email,
        public ?string $name,
        public ?string $phone,
        public ?string $deadline,
        public ?string $subject,
        public string $body,
        public ?string $company = null,
        public ?string $sourceName = null,
    ) {}
}
