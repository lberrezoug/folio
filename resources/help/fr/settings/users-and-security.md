**À quoi ça sert**

Décider qui a accès à Folio et ce que chaque personne peut y faire, et protéger les comptes. L'accès demande toujours un mot de passe **et** un code temporaire (la double authentification, ou 2FA). Cette page est réservée au **propriétaire**.

**Étapes**

*Se connecter pour la première fois*

1. Ouvrez l'adresse de Folio que votre installateur ou le propriétaire vous a donnée. Il n'y a pas d'inscription : votre compte a été créé pour vous, ou vous avez reçu un lien d'invitation. Toute autre adresse du site renvoie à la page de connexion.
2. Saisissez votre adresse e-mail et votre mot de passe, puis cliquez sur « Connexion ».
3. Folio vous demande de configurer la double authentification : installez une application d'authentification sur votre téléphone (celle de Google, de Microsoft ou votre gestionnaire de mots de passe) et suivez les indications à l'écran.
4. Folio vous remet des **codes de récupération** : notez-les tout de suite sur papier ou dans votre gestionnaire de mots de passe, ailleurs que sur le téléphone.
5. Aux connexions suivantes, après le mot de passe, saisissez le code à 6 chiffres de l'application : la connexion se valide d'elle-même au sixième chiffre.

![Page de connexion](captures/connexion.png)

![Saisie du code à 6 chiffres](captures/mfa-code.png)

*Inviter une personne*

1. **Paramètres → Utilisateurs**, bouton **Inviter**. Saisissez le nom complet, l'adresse e-mail, le rôle et la langue de l'interface.
2. Folio envoie un lien à usage unique, valable 48 heures. La personne choisit son mot de passe, puis configure sa double authentification. Si l'e-mail n'est pas configuré, copiez le lien affiché : il ne le sera plus ensuite.
3. Suivez les invitations dans **Paramètres → Invitations** (en attente, acceptée, expirée) ; une invitation en attente se révoque, son lien ne fonctionne alors plus.
4. Il n'y a pas de limite de comptes, ni par rôle ni au total.

![Liste des utilisateurs avec leurs rôles](captures/utilisateurs.png)

*Choisir le rôle*

5. Le rôle fixe ce que le compte voit et modifie :
   - **Propriétaire** : tout, y compris les réglages, les sauvegardes, l'export et la remise à zéro des données.
   - **Comptable (lecture seule)** : consulte la facturation, les factures, les paiements et le livre des recettes, sans rien modifier.
   - **Administrateur (lecture seule)** : consulte tout sauf les réglages, sans rien modifier.
   - **Commercial** : travaille les entreprises, contacts, échanges, opportunités, devis et proformas ; consulte les missions et le catalogue.
6. Pour changer le rôle d'un compte : **Paramètres → Utilisateurs**, action **Changer le rôle** sur sa ligne.

*Donner le droit de facturer*

7. Un comptable ou un commercial peut aussi créer, émettre et annuler factures, avoirs et paiements : sur sa ligne, action **Droit de facturation**, case **Peut gérer les factures**, puis votre mot de passe. La colonne **Factures** de la liste montre qui l'a.
8. Chaque action reste enregistrée au nom de la personne, et les autres propriétaires reçoivent une alerte quand le droit change. Changer le rôle d'un compte retire sa case.

*La double authentification*

9. À sa première connexion, chaque personne configure une application d'authentification (un code à 6 chiffres) ; Folio lui donne des **codes de récupération** à ranger hors de son téléphone.
10. Chacun peut aussi activer le **code par e-mail** : **menu rond avec vos initiales → Profil → Authentification à deux facteurs (2FA)**, section « Codes de vérification par email », bouton **Configurer**. Il sert de secours, il est valable 10 minutes, et il n'est proposé que si l'envoi d'e-mails de Folio est configuré (**Paramètres → E-mail**).
11. Dans le même écran, chacun peut **régénérer ses codes de récupération** ou **désactiver** une méthode.

![Double authentification dans le profil](captures/profil-2fa.png)

*Quand quelqu'un perd son téléphone et ses codes*

12. **Paramètres → Utilisateurs**, action **Réinitialiser la 2FA** sur sa ligne, puis votre mot de passe. Folio retire ses méthodes, ferme ses sessions, l'en informe par e-mail, et la personne configure de nouveau sa double authentification à sa prochaine connexion. Vérifiez d'abord qui demande.
13. Pour un **propriétaire**, la réinitialisation se fait depuis la console du serveur : `docker compose exec web php artisan folio:reset-mfa adresse@exemple.dz`.

*Sessions et comptes*

14. **Paramètres → Sessions actives** liste les appareils connectés (navigateur, adresse IP, dernière activité). Vous pouvez révoquer une session, ou **Fermer mes autres sessions** si vous avez un doute.
15. Un compte qui ne doit plus servir se **désactive** : il est conservé pour l'historique, ses sessions sont fermées, il ne peut plus se connecter, et vous pouvez le **réactiver**. La suppression n'est possible que si le compte n'a laissé aucune trace dans le journal.
16. Un compte en lecture seule voit un bandeau en haut de chaque page : il peut tout consulter mais rien modifier ; il doit s'adresser au propriétaire pour un changement.

**Pièges**

- Sans code de l'application ni code de récupération, **personne ne peut vous rouvrir le compte** sans que le propriétaire (ou, pour le propriétaire, l'administrateur technique) réinitialise la double authentification. Chaque code de récupération ne sert qu'une fois : s'il vous en reste peu, régénérez-les depuis votre profil.
- Après plusieurs essais de connexion ratés, la connexion est bloquée quelques minutes : attendez avant de réessayer.
- Une session dure 8 heures ; passé ce délai, vous devez vous reconnecter.
- Vous recevez un e-mail d'alerte quand votre compte est ouvert depuis un nouvel appareil. Si ce n'est pas vous, changez de mot de passe et fermez les sessions inconnues dans **Paramètres → Sessions actives**.

- Un code par e-mail est **moins sûr** qu'une application : quiconque lit la boîte mail peut se connecter s'il connaît le mot de passe. Gardez l'application comme méthode principale, surtout pour un propriétaire.
- Les codes de récupération ne s'affichent qu'à la création : notez-les tout de suite.
- Les deux demandes de mot de passe (droit de facturation, réinitialisation) sont volontaires : elles empêchent qu'une session laissée ouverte serve à donner des droits.
- Le droit de facturation ne donne pas accès aux réglages, aux sauvegardes ni à l'export des données : ceux-ci restent réservés au propriétaire.
- Un compte qui a agi dans Folio ne peut pas être supprimé, seulement désactivé : c'est normal, l'historique reste lisible.
