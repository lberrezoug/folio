**À quoi ça sert**

Ne rien perdre si le serveur tombe en panne ou si vous supprimez quelque chose par erreur. Les sauvegardes sont automatiques ; votre rôle est surtout de **garder les secrets** et de **vérifier de temps en temps**.

**Étapes**

*Au quotidien*

1. Chaque nuit, Folio sauvegarde la base de données et les fichiers (justificatifs, devis et contrats signés) dans une archive **chiffrée**, copiée hors de l'hébergement. Vous n'avez rien à lancer.
2. Si une sauvegarde échoue ou est trop ancienne, vous recevez un e-mail d'alerte. Ne l'ignorez pas : prévenez la personne qui administre votre serveur.
3. Rangez **hors du serveur** (gestionnaire de mots de passe **et** papier) les trois secrets : la clé de l'application (`APP_KEY`), le mot de passe de l'archive (`BACKUP_ARCHIVE_PASSWORD`) et la clé d'accès au serveur de sauvegarde.

*Depuis Folio*

Propriétaire seulement : **Paramètres → Sauvegardes** liste les archives (les 7 dernières nuits, 4 hebdomadaires, 12 mensuelles) et permet de **Lancer une sauvegarde maintenant** (avant une opération risquée), de **Télécharger** une archive, ou d'**Envoyer un fichier de sauvegarde** gardé sur votre ordinateur, qui rejoint la liste.

*Chaque mois*

4. Faites la « revue mensuelle » : journal d'activité (menu **Paramètres**), sessions actives, et le **test de restauration** (la commande `folio:backup:test-restore`, lancée sur l'ordinateur de développement par la personne qui s'occupe de la technique, jamais sur le serveur de production). Il prouve que la dernière sauvegarde se rouvre vraiment et que les chiffres sont identiques.

*En cas de sinistre*

5. La restauration se fait depuis Folio, par le propriétaire : **Paramètres → Sauvegardes**, bouton **Restaurer** sur l'archive voulue, puis saisie du mot **RESTAURER** et du mot de passe. Folio sauvegarde d'abord l'état actuel, puis coupe l'application le temps de la restauration. Pour une archive venue d'une autre installation, il faut son mot de passe d'archive et sa clé `APP_KEY`. Si Folio ne démarre plus du tout, contactez votre administrateur technique avec `docs/backup-restore.md`.
6. Après restauration, vérifiez : votre connexion avec la double authentification, une facture et son PDF, une pièce jointe de paiement, et les chiffres du tableau de bord.

*Export complet*

7. **Paramètres → Export des données**, puis « Exporter toutes les données » (mot de passe demandé). Folio prépare une archive zip : un JSON et un CSV par jeu de données, et les fichiers joints. Le lien de téléchargement ne sert qu'une fois et expire au bout d'une heure.

**Pièges**

- **Sans la clé `APP_KEY`, une base restaurée perd ses champs chiffrés** (NIF, RIB, coordonnées, comptes rendus). Sans le mot de passe de l'archive, la sauvegarde ne s'ouvre pas.
- Les factures et paiements saisis **après** la dernière sauvegarde sont perdus en cas de restauration : il faut les ressaisir, dans l'ordre et avec leur numéro d'origine, avant d'émettre une nouvelle facture.
- L'**export complet n'est pas une sauvegarde** : il est en clair (non chiffré) et ne sert pas à restaurer Folio. Conservez-le hors ligne, puis détruisez-le quand il ne sert plus.
- Une sauvegarde réussie ne vous envoie pas d'e-mail : l'absence de message est normale.
