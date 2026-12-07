<?php

namespace App\Filament\Support;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\InboundRequests\InboundRequestResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use Illuminate\Support\Facades\Request;

/**
 * Floating tab bar shown on phones and tablets: home, inbound requests, invoices,
 * each only when the current user may open it. The "Nouveau" tab reuses NewMenu.
 */
final class MobileTabs
{
    /**
     * @return list<array{label: string, icon: string, url: string, active: bool, badge: ?string}>
     */
    public static function tabs(): array
    {
        $current = Request::url();
        $home = Dashboard::getUrl();
        $tabs = [['label' => __('navigation.home'), 'icon' => 'folio-home', 'url' => $home, 'active' => $current === $home, 'badge' => null]];

        if (InboundRequestResource::canViewAny()) {
            $url = InboundRequestResource::getUrl('index');
            $badge = InboundRequestResource::getNavigationBadge();
            $tabs[] = ['label' => __('navigation.requests'), 'icon' => 'folio-inbox', 'url' => $url, 'active' => str_starts_with($current, $url), 'badge' => $badge];
        }

        if (InvoiceResource::canViewAny()) {
            $url = InvoiceResource::getUrl('index');
            $tabs[] = ['label' => __('navigation.invoices'), 'icon' => 'folio-receipt', 'url' => $url, 'active' => str_starts_with($current, $url), 'badge' => null];
        }

        return $tabs;
    }
}
