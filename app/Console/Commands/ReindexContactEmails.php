<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\Crm\EmailIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReindexContactEmails extends Command
{
    protected $signature = 'folio:contacts:reindex-emails';

    protected $description = 'Recompute the contact e-mail index (after a change of APP_KEY)';

    public function handle(): int
    {
        $count = 0;

        // Raw updates: no activity log entry, no updated_at change.
        Contact::withTrashed()->select(['id', 'email'])->chunkById(200, function ($contacts) use (&$count): void {
            foreach ($contacts as $contact) {
                DB::table('contacts')->where('id', $contact->id)->update(['email_hash' => EmailIndex::hashOrNull($contact->email)]);
                $count++;
            }
        });

        ContactEmail::query()->chunkById(200, function ($emails) use (&$count): void {
            foreach ($emails as $secondary) {
                DB::table('contact_emails')->where('id', $secondary->id)->update(['email_hash' => EmailIndex::hash($secondary->email)]);
                $count++;
            }
        });

        $this->info(__('console.reindex_contact_emails.done', ['count' => $count]));

        return self::SUCCESS;
    }
}
