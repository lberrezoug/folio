<?php

namespace App\Actions\Crm;

use App\Enums\InteractionType;
use App\Exceptions\MeetingMinutesException;
use App\Mail\MissionUpdateMail;
use App\Models\Interaction;
use App\Models\Template;
use App\Support\Locales;
use App\Templates\ContextBuilder;
use App\Templates\TemplateSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Minutes of a meeting sent by e-mail: draft from the "rdv-compte-rendu" template, edited in the window,
 * sent only after validation, then noted in the contact's interactions. The mail is the plain-text one
 * of the mission follow-up (subject, text, client's language), without attachment.
 */
final class SendMeetingMinutes
{
    public function __construct(private readonly ContextBuilder $contexts) {}

    /**
     * @return array{to: string|null, subject: string, body: string}
     */
    public function defaults(Interaction $interaction): array
    {
        if ($interaction->minutes === null) {
            throw MeetingMinutesException::noMinutes();
        }

        $locale = Locales::forClient($interaction->contact->locale, $interaction->company->locale);

        return Locales::forDocuments(function () use ($interaction, $locale): array {
            $template = Template::forKey('rdv-compte-rendu', $locale);
            $context = $this->contexts->forMeetingMinutes($interaction);

            return [
                'to' => $interaction->contact->email,
                'subject' => $template->renderSubject($context),
                'body' => TemplateSource::toPlainText($template->render($context)),
            ];
        }, $locale);
    }

    public function handle(Interaction $interaction, string $to, string $subject, string $body): void
    {
        if ($interaction->minutes === null) {
            throw MeetingMinutesException::noMinutes();
        }

        if (blank($to) || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw MeetingMinutesException::noRecipient();
        }

        // A subject is one line: a line break typed or pasted must never reach a header.
        $subject = trim((string) preg_replace('/\s+/u', ' ', $subject));

        $locale = Locales::forClient($interaction->contact->locale, $interaction->company->locale);

        DB::transaction(function () use ($interaction, $to, $subject, $body, $locale): void {
            Interaction::query()->create([
                'contact_id' => $interaction->contact_id,
                'occurred_at' => CarbonImmutable::now(),
                'type' => InteractionType::Email,
                'summary' => __('interactions.minutes.send.logged', ['subject' => $subject]),
            ]);

            // Last, and queued only once the transaction is committed (the mailable is afterCommit).
            Mail::to($to)->queue(new MissionUpdateMail($subject, $body, $locale));
        });
    }
}
