**À quoi ça sert**

Faire partir de Folio vos devis, factures, propositions, relances et comptes rendus, depuis **votre** adresse, et recevoir en retour les demandes de vos clients. Tant que le compte d'envoi n'est pas renseigné, **aucun e-mail réel ne part** : un bandeau vous le rappelle sur le tableau de bord.

**Étapes**

*Configurer l'envoi*

1. **Paramètres → E-mail**. Renseignez le serveur SMTP de votre messagerie (serveur, port, chiffrement, identifiant, mot de passe), puis l'adresse et le nom affichés de l'expéditeur. Votre hébergeur de messagerie donne ces valeurs ; le chiffrement est STARTTLS (port 587) ou SSL/TLS (port 465).
2. Confirmez avec votre mot de passe Folio, puis enregistrez. Le mot de passe du compte d'envoi est chiffré et n'est jamais réaffiché ; laissé vide à la modification, l'ancien est conservé.
3. Cliquez **Envoyer un e-mail de test** : Folio écrit à votre adresse et vous dit si l'envoi a réussi.

![Réglages de l'envoi des e-mails](captures/parametres-email.png)

*Ce que Folio envoie*

4. Devis, proformas, factures et avoirs (avec le PDF), propositions commerciales, relances, mises à jour de mission et comptes rendus de rendez-vous : toujours depuis un bouton **Envoyer** qui ouvre un brouillon que vous relisez. Les relances ne partent qu'après votre validation.
5. Vos clients répondent à l'adresse de contact de votre identité (**Paramètres → Identité**).
6. Pour l'équipe : les invitations de compte, le code de connexion par e-mail (double authentification) et les alertes (échec de sauvegarde, réinitialisation de la double authentification).
7. La langue d'un e-mail suit la langue du client (documents et e-mails clients) ou celle de la personne (e-mails internes).

*Recevoir*

8. **Paramètres → E-mail entrant** : Folio relève une boîte toutes les 5 minutes et en fait des demandes entrantes. Voir le sujet « Demandes entrantes ».

**Pièges**

- Sans compte d'envoi, rien ne part, y compris le code de connexion par e-mail : la double authentification par e-mail ne peut pas être activée tant que l'envoi n'est pas configuré. L'application d'authentification, elle, fonctionne toujours.
- Une adresse d'expéditeur qui n'appartient pas à votre serveur de messagerie risque d'être classée en courrier indésirable : utilisez l'adresse du compte SMTP.
- Faites le test d'envoi avec une vraie boîte, puis regardez aussi le dossier des indésirables.
- Un e-mail envoyé ne se rappelle pas : relisez le brouillon (destinataire, objet, texte) avant de valider.
