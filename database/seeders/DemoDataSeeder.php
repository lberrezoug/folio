<?php

namespace Database\Seeders;

use App\Models\User;
use App\Settings\IdentitySettings;
use App\Support\Data\DemoData;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Entirely fictitious data for the user guide screenshots
 * (Help page, resources/help). Local only, on a throwaway database:
 *
 *   DB_DATABASE=<fichier.sqlite> php artisan migrate --seed --seeder=DemoDataSeeder
 *
 * Adds the demo account and identity, then the records of App\Support\Data\DemoData
 * (also loadable from Settings, without the account and the identity).
 */
class DemoDataSeeder extends Seeder
{
    public const OWNER_EMAIL = 'demo@folio.test';

    public const OWNER_PASSWORD = 'demo-folio-2026';

    /** Fictitious TOTP secret (base32): the same on every run, so screenshots can be replayed. */
    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('DemoDataSeeder is reserved for the local environment.');
        }

        User::factory()->create([
            'name' => 'Karim Demo',
            'email' => self::OWNER_EMAIL,
            'password' => self::OWNER_PASSWORD,
            'app_authentication_secret' => self::TOTP_SECRET,
        ]);

        $identity = app(IdentitySettings::class);
        $identity->first_name = 'Karim';
        $identity->last_name = 'Demo';
        $identity->activity = 'Organisation de séminaires et d\'événements d\'entreprise';
        $identity->main_activity = '050102';
        $identity->secondary_activities = ['050105', '050103'];
        $identity->address = '12 rue des Orangers, Hydra, Alger';
        $identity->phone = '0550 00 00 00';
        $identity->email = 'contact@demo-evenements.test';
        $identity->website = 'https://demo-evenements.test';
        $identity->ae_card_number = '16/00-0000000 A 00';
        $identity->nif = '000000000000000';
        $identity->bank_name = 'Banque Exemple';
        $identity->rib = '00000000000000000000';
        $identity->save();

        app(DemoData::class)->load();
    }
}
