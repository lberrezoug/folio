<?php

namespace App\Filament\Pages;

use App\Support\Help\HelpCatalog;
use App\Support\Help\UserGuide;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Help page reached from the user menu: topics in theme columns (HelpCatalog), then one
 * topic per view. Available to any account of the panel (owner and accountant); the panel
 * already enforces MFA.
 */
class HelpPage extends Page
{
    // Reached from the user menu, not from the sidebar.
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.help';

    protected static ?string $slug = 'aide';

    /** Selected topic ("theme/topic"), kept in the URL so it can be bookmarked. */
    #[Url(as: 'sujet')]
    public ?string $topic = null;

    public function getTitle(): string|Htmlable
    {
        return $this->topicMarkdown() !== null ? HelpCatalog::label((string) $this->topic) : __('help.title');
    }

    public function getSubheading(): ?string
    {
        return $this->topic === null ? __('help.subheading') : null;
    }

    public function topicMarkdown(): ?string
    {
        return $this->topic === null ? null : HelpCatalog::markdown($this->topic);
    }

    /**
     * @return list<array{key: string, label: string, columns: list<array{key: string, label: string, icon: string, items: list<array{label: string, url: ?string}>}>}>
     */
    public function getSections(): array
    {
        return [[
            'key' => 'help',
            'label' => '',
            'columns' => HelpCatalog::columns(fn (string $id): string => self::getUrl(['sujet' => $id])),
        ]];
    }

    public function getTopicHtml(): HtmlString
    {
        // HTML produced by CommonMark in "html_input: strip" mode (see UserGuide).
        return new HtmlString(UserGuide::render((string) $this->topicMarkdown()));
    }
}
