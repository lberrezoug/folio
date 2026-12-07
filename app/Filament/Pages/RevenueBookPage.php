<?php

namespace App\Filament\Pages;

use App\Enums\Area;
use App\Filament\Support\HidesNavigationIconInGlass;
use App\Models\Payment;
use App\Models\User;
use App\Pdf\RevenueBookPdf;
use App\Support\Money;
use App\Support\RevenueBook;
use App\Support\RevenueBookCsv;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Revenue book of payments received, by year and month, with CSV and PDF export.
 * Read-only: open to every role with access to the accounting area.
 */
class RevenueBookPage extends Page
{
    use HidesNavigationIconInGlass;

    protected string $view = 'filament.pages.revenue-book';

    protected static string|BackedEnum|null $navigationIcon = 'folio-book';

    protected static ?int $navigationSort = 7;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canView(Area::Accounting);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('themes.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('revenue_book.navigation');
    }

    public function getTitle(): string
    {
        return __('revenue_book.title');
    }

    public int $year;

    public ?int $month = null;

    public function mount(): void
    {
        $this->year = CarbonImmutable::today()->year;
    }

    /**
     * Livewire properties can be modified by the client: bring them back to plausible
     * values (an absurd year or month 13 would cause a 500 error).
     */
    public function updatedYear(): void
    {
        $this->clampPeriod();
    }

    public function updatedMonth(): void
    {
        $this->clampPeriod();
    }

    private function clampPeriod(): void
    {
        $this->year = max(2000, min($this->year, CarbonImmutable::today()->year));
        $this->month = $this->month === null || $this->month < 1 || $this->month > 12 ? null : $this->month;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $book = app(RevenueBook::class)->forPeriod($this->year, $this->month);
        $current = CarbonImmutable::today()->year;
        $first = Payment::query()->min('paid_on');
        $from = $first !== null ? min(CarbonImmutable::parse((string) $first)->year, $current) : $current;

        return [
            'years' => range($current, min($from, $this->year)),
            'rows' => array_map(fn (array $row): array => [...$row, 'amount' => Money::number($row['amount'])], $book['rows']),
            'total' => Money::format($book['total']),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')->label(__('revenue_book.export_csv'))->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->action(function (): StreamedResponse {
                    $content = app(RevenueBookCsv::class)->render(app(RevenueBook::class)->forPeriod($this->year, $this->month));

                    return response()->streamDownload(function () use ($content): void {
                        echo $content;
                    }, $this->filename('csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
            Action::make('exportPdf')->label(__('revenue_book.export_pdf'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(function (): StreamedResponse {
                    $content = app(RevenueBookPdf::class)->render($this->year, $this->month);

                    return response()->streamDownload(function () use ($content): void {
                        echo $content;
                    }, $this->filename('pdf'), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }

    private function filename(string $extension): string
    {
        return 'livre-des-recettes-'.$this->year.($this->month === null ? '' : sprintf('-%02d', $this->month)).'.'.$extension;
    }
}
