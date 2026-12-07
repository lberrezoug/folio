<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasLabel
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case ReadOnlyAdmin = 'read_only_admin';
    case Sales = 'sales';

    public function getLabel(): string
    {
        return match ($this) {
            self::Owner => __('enums.role.owner'),
            self::Accountant => __('enums.role.accountant'),
            self::ReadOnlyAdmin => __('enums.role.read_only_admin'),
            self::Sales => __('enums.role.sales'),
        };
    }

    /**
     * The rights of the role, before the per-user invoicing box. The one table of rights of Folio.
     */
    public function access(Area $area): Access
    {
        return match ($this) {
            self::Owner => Access::Write,
            self::Accountant => $area === Area::Accounting ? Access::Read : Access::None,
            self::ReadOnlyAdmin => $area === Area::Settings ? Access::None : Access::Read,
            self::Sales => match ($area) {
                Area::Crm, Area::Sales => Access::Write,
                Area::Missions, Area::Catalog => Access::Read,
                default => Access::None,
            },
        };
    }

    /**
     * Whether the owner may tick "May handle invoices" for this role. The owner always can, the read-only
     * administrator never writes.
     */
    public function canBeGrantedInvoicing(): bool
    {
        return in_array($this, [self::Accountant, self::Sales], true);
    }
}
