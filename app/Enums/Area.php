<?php

namespace App\Enums;

/**
 * Areas of Folio a role can be given access to. Account management, backups, data export and reset
 * are not listed: they stay with the owner and are checked explicitly.
 */
enum Area: string
{
    /** Companies, contacts, opportunities, exchanges and meeting minutes. */
    case Crm = 'crm';

    /** Quotes and other sales documents, contracts. */
    case Sales = 'sales';

    /** Missions and everything attached to them (sheets, reports, time sheets, tasks). */
    case Missions = 'missions';

    /** Invoices, credit notes, payments, revenue book. */
    case Accounting = 'accounting';

    /** Services, document templates and layouts, pipeline stages. */
    case Catalog = 'catalog';

    /** Activity log. */
    case Activity = 'activity';

    /** Business settings, processing register. */
    case Settings = 'settings';
}
