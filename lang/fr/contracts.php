<?php

return [
    'model_label' => 'contrat',
    'plural_model_label' => 'contrats',
    'actions' => [
        'document' => 'Document',
        'signed_version' => 'Version signée',
        'save' => 'Enregistrer',
    ],
    'notifications' => [
        'issued' => ':label émis',
        'signed' => ':label signé',
        'cancelled' => ':label annulé',
        'not_created' => 'Contrat non créé',
    ],
    'issue' => [
        'label' => 'Émettre',
        'description' => 'Le numéro est attribué définitivement. Le contrat ne pourra plus être modifié ni supprimé.',
    ],
    'upload_signed' => [
        'label' => 'Déposer la version signée',
        'file' => 'Contrat signé (scan)',
        'helper' => 'PDF, PNG ou JPG, 10 Mo au plus. Le contrat sera en lecture seule.',
    ],
    'fields' => [
        'document' => 'Document',
        'signature_date' => 'Date de signature',
        'reason' => 'Motif',
        'type' => 'Type',
        'company' => 'Entreprise',
        'contact' => 'À l\'attention de',
        'linked_quote' => 'Devis lié',
        'parent' => 'Contrat parent',
        'title' => 'Titre',
        'start_date' => 'Date de début',
        'end_date' => 'Date de fin',
        'amount' => 'Montant',
        'number' => 'Numéro',
        'status' => 'Statut',
        'starts_on' => 'Début',
        'ends_on' => 'Fin',
        'issued_on' => 'Émis le',
        'signed_on' => 'Signé le',
        'cancellation_reason' => 'Motif d\'annulation',
        'draft' => 'Brouillon',
    ],
    'cancel' => [
        'label' => 'Annuler le contrat',
        'description' => 'Le contrat reste consultable et son numéro reste attribué.',
    ],
    'sections' => [
        'document' => 'Document du contrat',
        'contract' => 'Contrat',
    ],
    'form' => [
        'document_helper' => 'Le contrat que vous avez rédigé (ou reçu du client), en PDF. Folio le numérote à l\'émission, le rattache au client et garde la version signée.',
        'quote_helper' => 'Reprend l\'objet et le montant ; alimente les variables du devis dans le modèle.',
        'parent_helper' => 'Seul un contrat émis ou signé peut recevoir un avenant ; le numéro de l\'avenant en dérive.',
        'title_helper' => 'Par défaut : le nom du modèle.',
    ],
    'infolist' => [
        'document_missing' => 'Pas encore joint',
        'document_attached' => 'Joint (bouton « Document » pour le télécharger)',
        'draft_number' => 'Brouillon (numéro attribué à l\'émission)',
    ],
    'table' => [
        'empty_heading' => 'Aucun contrat',
        'empty_description' => 'Un contrat se crée depuis un devis accepté ou directement ici.',
    ],
    'relation_title' => 'Contrats',
];
