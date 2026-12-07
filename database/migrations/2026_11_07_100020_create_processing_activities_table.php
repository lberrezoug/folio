<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Register of processing activities (law 18-07): editable from the interface.
        Schema::create('processing_activities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('purpose');
            $table->string('legal_basis');
            $table->text('data_subjects');
            $table->text('data_categories');
            $table->text('recipients');
            $table->text('retention');
            $table->text('security_measures')->nullable();
            $table->text('transfers')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();

        DB::table('processing_activities')->insert(array_map(fn (array $row): array => $row + [
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            [
                'name' => 'Gestion commerciale et facturation',
                'purpose' => 'Suivre les prospects et les clients : échanges, opportunités, devis, contrats, missions, factures et relances.',
                'legal_basis' => 'Mesures précontractuelles et exécution du contrat',
                'data_subjects' => 'Interlocuteurs des entreprises clientes et prospectées',
                'data_categories' => 'Nom, prénom, fonction, e-mail et téléphone professionnels, historique des échanges commerciaux. Aucune donnée sensible.',
                'recipients' => 'L\'auto-entrepreneur, responsable du traitement ; l\'hébergeur en Algérie, sous-traitant des données.',
                'retention' => 'Prospects : 3 ans après le dernier échange, puis anonymisation. Clients : durée de la relation commerciale ; les pièces comptables sont conservées 10 ans.',
                'security_measures' => 'Double authentification obligatoire, coordonnées et comptes rendus chiffrés en base, journal d\'activité, sauvegardes chiffrées hors site.',
                'transfers' => 'Aucun transfert hors d\'Algérie.',
            ],
            [
                'name' => 'Obligations comptables et fiscales',
                'purpose' => 'Émettre et conserver les factures, avoirs et encaissements ; tenir le livre des recettes et préparer les déclarations.',
                'legal_basis' => 'Obligation légale (législation fiscale et commerciale)',
                'data_subjects' => 'Clients et interlocuteurs figurant sur les pièces comptables',
                'data_categories' => 'Raison sociale, adresse, NIF, RC ou NIS, nom et fonction du contact facturé, montants, dates et modes de paiement.',
                'recipients' => 'L\'auto-entrepreneur ; le comptable, en lecture seule ; l\'administration fiscale sur demande ; l\'hébergeur en Algérie, sous-traitant des données.',
                'retention' => '10 ans à compter de l\'émission. Les pièces comptables ne sont jamais anonymisées.',
                'security_measures' => 'Pièces figées après émission, correction uniquement par avoir, accès du comptable limité à la facturation, sauvegardes chiffrées hors site.',
                'transfers' => 'Aucun transfert hors d\'Algérie.',
            ],
            [
                'name' => 'Sécurité des accès à l\'application',
                'purpose' => 'Authentifier les utilisateurs, signaler les connexions depuis un nouvel appareil et les échecs répétés, permettre la révocation des sessions.',
                'legal_basis' => 'Intérêt légitime (sécurité du système d\'information)',
                'data_subjects' => 'Utilisateurs de l\'application (propriétaire, comptable)',
                'data_categories' => 'Nom, e-mail, adresse IP, navigateur, dates de connexion.',
                'recipients' => 'L\'auto-entrepreneur ; l\'hébergeur en Algérie, sous-traitant des données.',
                'retention' => 'Durée du compte utilisateur ; les sessions révoquées ou expirées sont supprimées.',
                'security_measures' => 'Mot de passe et double authentification, mot de passe redemandé avant une action sensible, alertes e-mail.',
                'transfers' => 'Aucun transfert hors d\'Algérie.',
            ],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_activities');
    }
};
