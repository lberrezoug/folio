<?php

namespace App\Filament\Resources\InboundRequests\Pages;

use App\Filament\Resources\InboundRequests\InboundRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListInboundRequests extends ListRecords
{
    protected static string $resource = InboundRequestResource::class;
}
