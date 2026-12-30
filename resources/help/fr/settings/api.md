**À quoi ça sert**

L'API permet à un autre logiciel de lire vos clients, pour ne pas les ressaisir. Il peut aussi
préparer des brouillons, si vous l'autorisez. Folio reste la référence : l'autre logiciel ne supprime
que des missions et des tâches, et n'émet, n'envoie, n'accepte, n'encaisse ou ne supprime qu'avec des permissions prévues pour cela.

**Étapes**

*L'activer et créer un jeton*

Ouvrez **Paramètres -> API** (propriétaire seul).

1. **Activer l'API** (votre mot de passe est demandé). Elle est désactivée tant que vous ne le
   faites pas.
2. **Nouveau jeton** : un nom, les permissions dont le logiciel a vraiment besoin, une expiration
   (90 jours sauf autre choix, un an au plus) et, si vous les connaissez, les adresses IP depuis
   lesquelles il appelle.
3. Copiez le jeton et collez-le dans l'autre logiciel. Il n'est affiché qu'**une fois**. S'il est
   perdu, révoquez-le et créez-en un autre.

La liste montre la dernière utilisation de chaque jeton. **Révoquer** l'arrête aussitôt. Un jeton
est aussi révoqué définitivement si le compte qui l'a créé est désactivé ou n'est plus propriétaire.

*Ce qui est envoyé*

| Permission | Envoyé |
| --- | --- |
| Sociétés | raison sociale, langue, dates de création et de modification |
| Contacts | prénom et nom, fonction, e-mail principal |
| Contrats et missions | référence (contrats), titre, statut, dates, société ; les contrats en brouillon ne sont pas envoyés |
| Tâches des missions | titre, état, dates |
| Devis, avec les montants | numéro, objet, état, dates, société, total et lignes, brouillons compris |
| Factures, avec les montants et les règlements | numéro, objet, état (payée, partiellement payée, en retard), dates, société, total, montant payé et reste dû, lignes, brouillons compris |
| Détails des sociétés | forme juridique, adresse, NIF, RC, NIS |
| Détails des contacts | téléphone, signataire, contact de facturation, langue |
| Contrats, avec les montants | un contrat complet, brouillons compris |
| Paiements et avoirs | date, montant, mode, référence ; numéro, montant et motif d'un avoir |
| PDF des devis et des factures | le document tel que vous l'imprimez, brouillons compris |

Jamais envoyés : notes, fichiers joints, comptes utilisateurs, demandes entrantes. Attention : un
montant saisi dans un titre ou un objet part avec lui.

*Laisser un logiciel préparer des brouillons*

La permission **Préparer des brouillons (écriture)** n'est jamais cochée d'avance. Avec elle, le
logiciel peut :

- créer un **devis brouillon**, avec ou sans prix. Une ligne sans prix affiche « À compléter » : le
  devis ne peut être ni émis ni envoyé tant que vous ne l'avez pas saisi ;
- **préparer la mission** d'un devis. Vous la voyez sur la fiche du devis ; la mission et ses tâches
  sont créées quand vous déposez le devis signé ;
- changer l'**état des tâches** (à faire, en cours, faite) des missions préparées ainsi.

La permission **Préparer des factures brouillons (écriture)** est séparée. Le logiciel peut alors créer une
facture brouillon simple, ou l'acompte ou le solde d'un devis accepté, calculés par Folio. Le numéro n'est
attribué que lorsque vous émettez la facture.

Tout ce qu'il crée affiche « Créé par l'API » avec le nom du jeton, et figure au journal
d'activité. Si vous supprimez un brouillon, la même demande ne le fait pas revenir.

Si vous aviez déjà créé une mission à la main sur le devis, Folio n'en ajoute pas une deuxième :
choisissez **Créer la mission** ou **Supprimer la préparation** sur la fiche du devis.

*Laisser un logiciel écrire des tâches*

Avec **Ajouter et modifier des tâches (écriture)**, le logiciel peut ajouter des tâches à **toute** mission d'une société
partagée, même créée à la main, et modifier le titre, l'état, l'échéance et la date de fin de toutes ses tâches, y compris
celles que vous avez écrites. Une tâche ajoutée affiche le nom du jeton. Si vous la supprimez, la même demande ne la fait
pas revenir. Rien ne change sur une mission clôturée ou annulée.

*Laisser un logiciel gérer les missions*

- **Missions en entier, avec le taux journalier** : contact, devis et contrat liés, taux et temps saisi.
- **Créer et modifier des missions (écriture)** : le logiciel crée une mission depuis un devis ou un contrat, et change le
  titre, l'état, les dates et le taux de toute mission d'une société partagée. Si vous l'avez modifiée après sa lecture
  par le logiciel, sa modification est refusée : la vôtre reste.
- **Supprimer des missions (définitif)** : la mission disparaît avec ses tâches, ses checklists et le **temps saisi**. Une
  mission qui a un relevé, un rapport, un PV, une fiche ou une facture ne peut pas être supprimée.
- **Supprimer des tâches (définitif)** : le temps saisi reste sur la mission.

*Laisser un logiciel écrire des sociétés et des contacts*

Avec **Créer et modifier des sociétés (écriture)** et **Créer et modifier des contacts (écriture)**, le logiciel peut
ajouter des fiches et modifier celles de **toutes** les sociétés partagées, y compris celles que vous avez saisies. Si
vous avez modifié une fiche après sa lecture par le logiciel, sa modification est refusée : la vôtre reste. Les notes, le
choix de partage et les factures émises ne sont jamais touchés. Le journal d'activité montre le jeton et les champs
modifiés.

**Préparer des contrats brouillons (écriture)** crée des brouillons : vous joignez le document et émettez le contrat.

*Actions définitives*

Certaines permissions portent la mention **(définitif)** : émettre ou refuser un devis, l'envoyer, l'accepter avec le
document signé, émettre une facture, enregistrer un paiement, supprimer une mission ou une tâche. Ce qu'elles font ne se reprend pas ; une facture émise ne
se corrige que par un avoir. Accordez-les une par une, seulement à un logiciel de confiance, et indiquez son adresse IP.

- Le logiciel doit annoncer le total attendu : si Folio en trouve un autre, rien n'est émis.
- Un devis n'est envoyé qu'à son propre contact, avec votre modèle.
- **Plafond quotidien** : 50 actions définitives par jeton et par jour. Modifiez-le sur la page API. Quand un jeton
  l'atteint, les actions suivantes attendent le lendemain et vous recevez un e-mail.

*Quelles sociétés*

Les clients seulement, sauf autre choix : une société est partagée dès sa première facture émise, son premier devis
accepté, contrat signé (un accord de confidentialité ne compte pas) ou sa première mission. Chaque
fiche société a un champ **Partage avec l'API** : Automatique, Toujours ou Jamais.
Choisissez Toujours pour laisser un logiciel préparer un premier devis pour un prospect.

Pour partager tous vos prospects d'un coup, utilisez **Partager toutes les sociétés** sur la page API (votre mot de
passe est demandé). Les sociétés réglées sur Jamais restent masquées. Une société créée par un logiciel est réglée sur
Toujours.
Une société devenue cliente reste partagée, même si la mission ou le contrat est ensuite annulé :
choisissez Jamais pour arrêter. Les
suppressions, les retraits et les anonymisations sont signalés au logiciel pour qu'il mette sa
copie à jour.

*Après une restauration ou une remise à zéro*

Les jetons sont détruits et l'API désactivée. Vérifiez vos données (une restauration ramène les
contacts anonymisés après la sauvegarde), réactivez l'API et créez de nouveaux jetons. Le logiciel
doit alors tout relire. Un déménagement de Folio sur un autre serveur demande aussi de nouveaux
jetons.

*Données personnelles (loi 18-07)*

Celui qui lit vos contacts par l'API est un destinataire de données personnelles. Mettez à jour le
registre des traitements (**Paramètres -> Registre des traitements**) : destinataires, finalité,
durée. Si le logiciel ou son hébergeur est hors d'Algérie, le registre ne doit plus indiquer qu'il
n'y a aucun transfert ; vérifiez quelle autorisation est requise avant d'activer l'API.

**Pièges**

| Réponse | Signification |
| --- | --- |
| 404 partout | L'API est désactivée |
| 401 | Jeton absent, faux, expiré ou révoqué |
| 403 | Adresse non autorisée, ou permission manquante |
| 409 | L'état du document ne permet pas la demande |
| 410 | Vous avez supprimé ce brouillon : le logiciel doit utiliser une nouvelle référence |
| 422 | Un champ est incorrect : le message le nomme |
| 429 | Trop de requêtes : attendez le nombre de secondes indiqué |

`/api/v1/status` affiche l'adresse que Folio voit pour l'appelant : utile quand une restriction
par IP refuse un appel derrière un reverse proxy.
