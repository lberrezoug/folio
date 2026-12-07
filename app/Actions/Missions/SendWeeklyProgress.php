<?php

namespace App\Actions\Missions;

use App\Enums\InteractionType;
use App\Exceptions\MissionException;
use App\Mail\MissionUpdateMail;
use App\Models\Interaction;
use App\Models\Mission;
use App\Models\Template;
use App\Support\Locales;
use App\Support\WeeklyProgress;
use App\Templates\ContextBuilder;
use App\Templates\TemplateSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Weekly progress update: draft from the template
 * "avancement-hebdo", edited in the window, sent only after
 * validation, then noted in the contact's interactions.
 */
final class SendWeeklyProgress
{
    public function __construct(private readonly ContextBuilder $contexts) {}

    /**
     * @return array{to: string|null, subject: string, body: string}
     */
    public function defaults(Mission $mission): array
    {
        return Locales::forDocuments(function () use ($mission): array {
            $template = Template::forKey('avancement-hebdo', $mission->documentLocale());
            $context = $this->contexts->forWeeklyProgress($mission, WeeklyProgress::for($mission, CarbonImmutable::today()));

            return [
                'to' => $mission->contact?->email,
                'subject' => $template->renderSubject($context),
                'body' => TemplateSource::toPlainText($template->render($context)),
            ];
        }, $mission->documentLocale());
    }

    public function handle(Mission $mission, string $to, string $subject, string $body): void
    {
        if (blank($to)) {
            throw MissionException::noRecipient();
        }

        DB::transaction(function () use ($mission, $to, $subject, $body): void {
            Mail::to($to)->queue(new MissionUpdateMail($subject, $body, $mission->documentLocale()));

            if ($mission->contact_id !== null) {
                Interaction::query()->create([
                    'contact_id' => $mission->contact_id,
                    'occurred_at' => CarbonImmutable::now(),
                    'type' => InteractionType::Email,
                    'summary' => "Point d'avancement envoyé : {$subject}",
                ]);
            }
        });
    }
}
