<?php

namespace App\Support\Inbound;

use App\Enums\InboundSource;
use Illuminate\Support\Str;

/**
 * Turns a mailbox message into request data, for any website form.
 *
 * A form e-mail is read line by line as "Label: value" (HTML tables are turned
 * into such lines beforehand). Usual labels, in French and English, are mapped
 * to name / e-mail / phone / company / message / deadline; unknown labels are
 * kept at the end of the message, so nothing is lost when a form changes.
 *
 * A message is a form when it matches a configured source (sender and/or
 * subject), starts with the legacy "FOLIO-FORM v1" marker, or holds both an
 * e-mail field and a message field. Otherwise it is a direct e-mail (Reply-To,
 * else From). Auto-replies, bounces and Folio's own messages are "automatic".
 */
final class InboundMessageParser
{
    public const LEGACY_MARKER = 'FOLIO-FORM v1';

    public const MAX_BODY = 20000;

    /** Fields a label can be mapped to (also the values allowed in custom source labels). */
    public const FIELDS = ['name', 'first_name', 'last_name', 'email', 'phone', 'company', 'message', 'deadline', 'subject'];

    /**
     * Normalised labels (lower case, no accents), checked in this order: the
     * first field whose synonym is the label, or is contained in it as whole
     * words, wins ("Nom de l'entreprise" is a company, not a name).
     */
    private const SYNONYMS = [
        'email' => ['email', 'e mail', 'courriel', 'adresse email', 'adresse e mail', 'adresse electronique', 'mail'],
        'phone' => ['telephone', 'tel', 'phone', 'mobile', 'portable', 'gsm', 'numero de telephone'],
        'company' => ['entreprise', 'societe', 'company', 'organisation', 'organization', 'raison sociale', 'organisme', 'etablissement', 'structure'],
        'deadline' => ['echeance', 'delai', 'deadline', 'date souhaitee'],
        'message' => ['message', 'besoin', 'demande', 'description', 'details', 'commentaire', 'commentaires', 'projet'],
        'first_name' => ['prenom', 'first name', 'firstname', 'given name'],
        'last_name' => ['nom de famille', 'last name', 'lastname', 'surname', 'family name'],
        'name' => ['nom', 'name', 'nom complet', 'full name', 'nom et prenom', 'prenom et nom'],
        'subject' => ['objet', 'sujet', 'subject'],
    ];

    private const AUTOMATIC_SUBJECT = '/^\s*(r[ée]ponse automatique|automatic reply|auto[- ]?reply|out of office|absence|undeliver|undelivered|delivery status notification|mail delivery failed|non remis|returned mail)/iu';

    private const AUTOMATIC_SENDERS = ['mailer-daemon', 'postmaster', 'no-reply', 'noreply'];

    /**
     * @param  list<string>  $ownAddresses  Addresses Folio sends from: their messages are never requests.
     * @param  list<array{name?: string|null, sender?: string|null, subject?: string|null, labels?: string|null}>  $sources  Website forms set up in Settings.
     */
    public function __construct(
        private readonly array $ownAddresses = [],
        private readonly array $sources = [],
    ) {}

    public function parse(InboundMessage $message): ParsedInboundMessage
    {
        $text = $this->clean($message->text);
        $source = $this->matchingSource($message);
        $read = $this->readFields($text, $this->customLabels($source));
        $fields = $read['fields'];

        $isForm = $source !== null
            || str_starts_with(ltrim($text, "\u{FEFF} \n"), self::LEGACY_MARKER)
            || (isset($fields['email']) && isset($fields['message']));

        $email = match (true) {
            $isForm && $this->isEmail($fields['email'] ?? null) => (string) $fields['email'],
            $this->isEmail($message->replyToEmail) => (string) $message->replyToEmail,
            default => $message->fromEmail,
        };
        $email = Str::lower(trim($email));

        $name = $isForm
            ? (trim(($fields['first_name'] ?? '').' '.($fields['last_name'] ?? '')) ?: ($fields['name'] ?? null))
            : $message->fromName;

        $body = $isForm && isset($fields['message'])
            ? trim($fields['message'].($read['extras'] !== [] ? "\n\n".implode("\n", $read['extras']) : ''))
            : $text;

        return new ParsedInboundMessage(
            source: $isForm ? InboundSource::Form : InboundSource::Email,
            automatic: $this->isAutomatic($message, $email),
            email: $email,
            name: $this->line($name),
            phone: $isForm ? $this->line($fields['phone'] ?? null) : null,
            deadline: $isForm ? $this->line($fields['deadline'] ?? null) : null,
            subject: $this->line($isForm && isset($fields['subject']) ? $fields['subject'] : $message->subject),
            body: Str::limit(trim($body), self::MAX_BODY, ''),
            company: $isForm ? $this->line($fields['company'] ?? null) : null,
            sourceName: $isForm ? $this->line($source['name'] ?? null) : null,
        );
    }

    /**
     * @return array{name?: string|null, sender?: string|null, subject?: string|null, labels?: string|null}|null
     */
    private function matchingSource(InboundMessage $message): ?array
    {
        foreach ($this->sources as $source) {
            $sender = Str::lower(trim((string) ($source['sender'] ?? '')));
            $subject = trim((string) ($source['subject'] ?? ''));

            if ($sender === '' && $subject === '') {
                continue;
            }

            if (($sender === '' || $sender === Str::lower($message->fromEmail))
                && ($subject === '' || Str::contains($message->subject, $subject, ignoreCase: true))) {
                return $source;
            }
        }

        return null;
    }

    /**
     * "Libelle = champ" lines of a source, normalised.
     *
     * @param  array{labels?: string|null}|null  $source
     * @return array<string, string>
     */
    private function customLabels(?array $source): array
    {
        $labels = [];

        foreach (preg_split('/\R/', (string) ($source['labels'] ?? '')) ?: [] as $line) {
            [$label, $field] = array_pad(array_map(trim(...), explode('=', $line, 2)), 2, '');
            if ($label !== '' && in_array($field, self::FIELDS, true)) {
                $labels[$this->normalizeLabel($label)] = $field;
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, string>  $custom
     * @return array{fields: array<string, string>, extras: list<string>}
     */
    private function readFields(string $text, array $custom): array
    {
        $fields = [];
        $extras = [];
        $current = null;
        // Field whose value is on the next non-empty line ("Nom:" then the value, as in HTML forms).
        $awaiting = null;

        foreach (explode("\n", $text) as $line) {
            $trimmed = trim($line);

            if (preg_match('/^\s*[*_]*([^:\n\/]{1,60}?)[*_]*\s*:\s*(.*)$/u', $line, $match) === 1) {
                $field = $custom[$this->normalizeLabel($match[1])] ?? $this->fieldFor($match[1]);
                $value = trim($match[2]);

                if ($field !== null) {
                    // Two message-like fields (e.g. "Besoin" and "Precisions") add up.
                    $fields[$field] = $field === 'message' && trim($fields['message'] ?? '') !== ''
                        ? $fields['message'].($value !== '' ? "\n\n".$value : "\n")
                        : $value;
                    $current = $field;
                    $awaiting = $value === '' ? $field : null;

                    continue;
                }

                if ($fields !== []) {
                    $extras[] = trim($match[1]).' : '.$value;
                    $current = 'extra';
                    $awaiting = $value === '' ? 'extra' : null;

                    continue;
                }
            }

            if ($awaiting !== null && $trimmed !== '') {
                if ($awaiting === 'extra') {
                    $extras[array_key_last($extras)] .= $trimmed;
                } else {
                    $fields[$awaiting] .= $trimmed;
                }
                $awaiting = null;

                continue;
            }

            // Continuation of a multi-line value; lines before the first field are preamble.
            if ($current === 'message') {
                $fields['message'] .= "\n".$trimmed;
            } elseif ($current === 'extra' && $trimmed !== '') {
                $extras[array_key_last($extras)] .= "\n".$trimmed;
            }
        }

        if (isset($fields['message'])) {
            $fields['message'] = trim((string) preg_replace("/\n{3,}/", "\n\n", $fields['message']));
        }

        return ['fields' => $fields, 'extras' => $extras];
    }

    private function fieldFor(string $label): ?string
    {
        $normalized = $this->normalizeLabel($label);

        foreach (self::SYNONYMS as $field => $synonyms) {
            if (in_array($normalized, $synonyms, true)) {
                return $field;
            }
        }

        foreach (self::SYNONYMS as $field => $synonyms) {
            foreach ($synonyms as $synonym) {
                if (preg_match('/(^| )'.preg_quote($synonym, '/').'( |$)/', $normalized) === 1) {
                    return $field;
                }
            }
        }

        return null;
    }

    private function normalizeLabel(string $label): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($label))));
    }

    private function isAutomatic(InboundMessage $message, string $email): bool
    {
        $autoSubmitted = Str::lower((string) $message->header('auto-submitted'));
        $precedence = Str::lower((string) $message->header('precedence'));
        $localPart = Str::lower(Str::before($message->fromEmail, '@'));
        $own = array_map(fn (string $address): string => Str::lower(trim($address)), $this->ownAddresses);

        return ($autoSubmitted !== '' && $autoSubmitted !== 'no')
            || $message->header('x-autoreply') !== null
            || $message->header('x-autorespond') !== null
            || in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)
            || str_starts_with(Str::lower((string) $message->header('content-type')), 'multipart/report')
            || in_array($localPart, self::AUTOMATIC_SENDERS, true)
            || preg_match(self::AUTOMATIC_SUBJECT, $message->subject) === 1
            || in_array($email, $own, true);
    }

    /** Line endings normalised, control characters (except tab and newline) removed. */
    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }

    private function line(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $this->clean((string) $value)));

        return $value === '' ? null : Str::limit($value, 255, '');
    }

    private function isEmail(?string $value): bool
    {
        return $value !== null && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
    }
}
