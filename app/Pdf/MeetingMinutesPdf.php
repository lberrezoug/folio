<?php

namespace App\Pdf;

use App\Exceptions\MeetingMinutesException;
use App\Models\Interaction;
use App\Pdf\Concerns\BuildsLetterhead;
use App\Settings\IdentitySettings;
use App\Support\Locales;
use Illuminate\Support\HtmlString;

/**
 * Minutes of a meeting as a document of its own (not the e-mail text): the structured minutes laid out by
 * the pdf.partials.meeting-minutes view, in the client's language. Every value is escaped by the view.
 */
final class MeetingMinutesPdf
{
    use BuildsLetterhead;

    public function __construct(private readonly IdentitySettings $identity) {}

    public function render(Interaction $interaction): string
    {
        if ($interaction->minutes === null) {
            throw MeetingMinutesException::noMinutes();
        }

        $locale = Locales::forClient($interaction->contact->locale, $interaction->company->locale);

        return Locales::forDocuments(function () use ($interaction): string {
            $body = view('pdf.partials.meeting-minutes', [
                'minutes' => $interaction->minutes,
                'heldOn' => $interaction->occurred_at->format('d/m/Y'),
                'contact' => $interaction->contact->full_name,
                'company' => $interaction->company->legal_name,
            ])->render();

            return app(DompdfRenderer::class)->render(view('pdf.text-document', $this->letterhead() + [
                'heading' => '',
                'isDraft' => false,
                'title' => __('client_documents.meeting.minutes'),
                'issuedOn' => null,
                'body' => new HtmlString($body),
            ])->render());
        }, $locale);
    }

    public function filename(Interaction $interaction): string
    {
        return "compte-rendu-{$interaction->id}.pdf";
    }
}
