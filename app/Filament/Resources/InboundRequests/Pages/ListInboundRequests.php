<?php

namespace App\Filament\Resources\InboundRequests\Pages;

use App\Actions\Inbound\FetchInboundMail;
use App\Enums\Area;
use App\Filament\Pages\Settings\ManageInboundMail;
use App\Filament\Resources\InboundRequests\InboundRequestResource;
use App\Settings\InboundMailSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Throwable;

class ListInboundRequests extends ListRecords
{
    /** Readings one user may ask for per minute. */
    private const PER_MINUTE = 4;

    protected static string $resource = InboundRequestResource::class;

    /**
     * Says that nothing will arrive while the mailbox is not read.
     */
    public function getSubheading(): string|Htmlable|null
    {
        if (app(InboundMailSettings::class)->isConfigured()) {
            return null;
        }

        $html = e(__('inbound.check.disabled'));

        if (ManageInboundMail::canAccess()) {
            $html .= ' <a class="fo-banner-link" href="'.e(ManageInboundMail::getUrl()).'">'.e(__('inbound.check.open_settings')).'</a>';
        }

        return new HtmlString($html);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkMailbox')
                ->label(__('inbound.check.label'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn (): bool => app(InboundMailSettings::class)->isConfigured())
                ->authorize(fn (): bool => Auth::user()?->canWrite(Area::Crm) ?? false)
                ->action(fn () => $this->checkMailbox()),
        ];
    }

    private function checkMailbox(): void
    {
        if (! RateLimiter::attempt('inbound-check:'.Auth::id(), self::PER_MINUTE, fn (): bool => true)) {
            Notification::make()->warning()->title(__('inbound.check.too_many'))->send();

            return;
        }

        try {
            $result = app(FetchInboundMail::class)->handle();
        } catch (Throwable $exception) {
            Notification::make()->danger()->title(__('inbound.check.failed'))
                // The server's answer names the mail server: only for who may open the settings.
                ->body(ManageInboundMail::canAccess()
                    ? e(mb_strimwidth($exception->getMessage(), 0, 300, '…'))
                    : __('inbound.check.ask_owner'))
                ->persistent()->send();

            return;
        }

        if ($result['busy']) {
            Notification::make()->warning()->title(__('inbound.check.busy'))->send();

            return;
        }

        Notification::make()->success()
            ->title(__('inbound.check.done', ['processed' => $result['processed'], 'failed' => $result['failed']]))
            ->send();
    }
}
