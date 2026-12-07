**À quoi ça sert**

Renseigner une fois pour toutes ce qui se retrouve sur vos devis, factures et contrats : votre identité, vos coordonnées bancaires, vos délais habituels. Ces réglages se trouvent sur la page **Paramètres** : ouvrez le menu de votre compte (vos initiales, en haut à droite), puis **Paramètres**. La page se divise en « Réglages généraux » (Entreprise, Utilisateurs et sécurité, E-mail, Données et conformité) et « Réglages des modules » (Prospection, Ventes et facturation, Missions et documents) ; « ‹ Paramètres » ramène à la liste.

![Tableau de bord](captures/tableau-de-bord.png)

**Étapes**

1. **Identité** : prénom, nom, activité, adresse, téléphone, e-mail, site web, n° de carte auto-entrepreneur, NIF, banque, RIB, logo (PNG, JPG ou SVG, 2 Mo au plus, avec une variante pour le mode sombre), couleur principale et couleur d'accent, pied de page et mentions complémentaires. Vous pouvez aussi envoyer une image **cachet et signature** (un PNG à fond transparent) : chaque modèle de document choisit où l'imprimer. Déclarez aussi vos **activités** (liste officielle ANAE) : elles servent à proposer les modèles et les prestations types adaptés. Enregistrez.
2. **Fiscalité** : plafond annuel de chiffre d'affaires encaissé (5 000 000 DA par défaut), taux d'IFU et minimum annuel d'IFU.
3. **Documents** : préfixes de numérotation (DEV, PRO, FAC, AV, CTR), validité des devis, délai de paiement, pourcentage d'acompte, et l'e-mail d'envoi des devis (modèle « envoi-devis »). Ce sont les valeurs proposées par défaut sur chaque nouveau document.
4. **Missions** : nombre d'heures par jour facturé, et les points des checklists de lancement et de clôture.
5. **Étapes du pipeline** : libellés, ordre et couleur des colonnes de suivi des prospects.
6. **Relances** : le calendrier des relances d'impayés (voir « Gérer les relances »).
7. **Échéances fiscales** : vos rappels (intitulé, jour, mois, préavis en jours).
8. **Conservation des données** : durée sans échange avant qu'un prospect soit signalé « À anonymiser » (3 ans par défaut).

**Pièges**

- Le NIF et le RIB sont chiffrés dans la base : pour cela le serveur garde une clé secrète (`APP_KEY`). Sans cette clé, ces champs seraient perdus. Votre installateur doit en garder une copie hors du serveur.
- Modifier l'identité change aussi l'apparence des documents **déjà émis** la prochaine fois qu'on les imprime : l'identité (nom, adresse, NIF, RIB) n'est pas figée à l'émission. Seules les coordonnées du client le sont. Soignez-la avant d'émettre.
- Folio n'applique aucune TVA : la mention « TVA non applicable — auto-entrepreneur soumis à l'IFU » est ajoutée d'office.
- Ne changez le plafond ou l'IFU que si la réglementation change : ces valeurs pilotent les alertes du tableau de bord.
