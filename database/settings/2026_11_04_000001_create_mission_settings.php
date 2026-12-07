<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Labels taken from docs/sales-kit.md (section 1 step 5 and "Mission closing").
        $this->migrator->inGroup('missions', function ($group): void {
            $group->add('hours_per_day', 8);
            $group->add('launch_checklist', [
                'Devis signé avec la mention « Bon pour accord », date et cachet',
                'Contrat ou conditions générales paraphés',
                'Facture d\'acompte émise et acompte encaissé',
                'Réunion de lancement fixée, contacts et accès obtenus',
                'Fiche de lancement remplie',
            ]);
            $group->add('closing_checklist', [
                'Accès, comptes, clés et badges fournis par le client désactivés ou rendus, par écrit',
                'Copies de documents et de données du client supprimées, et suppression confirmée au client',
                'Documents de fin de prestation remis',
                'Bilan de 30 min : ce qui a fonctionné, ce qui reste à faire, suite possible',
                'Proposition de suite envoyée (accompagnement, étape suivante)',
            ]);
        });
    }
};
