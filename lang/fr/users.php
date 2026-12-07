<?php

return [
    'model' => 'utilisateur',
    'plural' => 'utilisateurs',
    'navigation' => 'Utilisateurs',
    'status' => [
        'active' => 'Actif',
        'deactivated' => 'Désactivé',
    ],
    'created_at' => 'Créé le',
    'change_role' => [
        'label' => 'Changer le rôle',
        'heading' => 'Rôle de :name',
        'done' => 'Rôle modifié',
    ],
    'read_only' => [
        'title' => 'Accès en lecture seule',
        'body' => 'Vous pouvez consulter ce compte mais rien modifier. Demandez au propriétaire si vous devez faire un changement.',
    ],
    'invoicing' => [
        'column' => 'Factures',
        'label' => 'Droit de facturation',
        'heading' => 'Droit de facturation de :name',
        'description' => 'Permet à cette personne de créer, émettre et annuler factures, avoirs et paiements, et de voir le livre des recettes. Chaque action reste enregistrée à son nom.',
        'field' => 'Peut gérer les factures',
        'done' => 'Droit de facturation mis à jour',
    ],
    'reset_mfa' => [
        'label' => 'Réinitialiser la 2FA',
        'heading' => 'Réinitialiser la double authentification de :name',
        'description' => 'Retire l\'application et le code par e-mail de ce compte et ferme ses sessions. La personne les configure de nouveau à sa prochaine connexion. Ne le faites qu\'après avoir vérifié qui le demande.',
        'done' => 'Double authentification réinitialisée',
    ],
    'deactivate' => [
        'label' => 'Désactiver',
        'heading' => 'Désactiver :name',
        'description' => 'Le compte est conservé pour l\'historique, mais ses sessions sont fermées et il ne peut plus se connecter.',
        'done' => 'Compte désactivé',
    ],
    'reactivate' => [
        'label' => 'Réactiver',
        'heading' => 'Réactiver :name',
        'done' => 'Compte réactivé',
    ],
    'delete' => [
        'label' => 'Supprimer',
        'heading' => 'Supprimer :name',
        'description' => 'Possible seulement si ce compte n\'a laissé aucune trace dans le journal. Sinon, désactivez-le.',
        'done' => 'Compte supprimé',
    ],
    'invite' => [
        'label' => 'Inviter',
        'heading' => 'Inviter une personne',
        'description' => 'Un lien à usage unique, valable 48 h, est envoyé par e-mail. La personne choisit son mot de passe, puis configure la double authentification.',
        'full_name' => 'Nom complet',
        'created' => 'Invitation créée',
    ],
    'invitation_link' => [
        'label' => 'Lien d\'invitation',
        'description' => 'Copiez ce lien maintenant : il ne sera plus affiché. Il a aussi été envoyé par e-mail à :email.',
        'field' => 'Lien (valable 48 h, usage unique)',
        'copied' => 'Lien copié',
    ],
    'invitations' => [
        'statuses' => [
            'accepted' => 'Acceptée',
            'revoked' => 'Révoquée',
            'expired' => 'Expirée',
            'pending' => 'En attente',
        ],
        'model' => 'invitation',
        'plural' => 'invitations',
        'navigation' => 'Invitations',
        'empty' => 'Aucune invitation',
        'expires_at' => 'Expire le',
        'invited_by' => 'Invité par',
        'revoke_heading' => 'Révoquer cette invitation',
        'revoke_description' => 'Le lien ne fonctionnera plus.',
        'revoked' => 'Invitation révoquée',
    ],
];
