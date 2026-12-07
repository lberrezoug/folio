**À quoi ça sert**

Réclamer le paiement d'une prestation. Folio gère quatre cas : la facture simple, l'**acompte** (une part payée d'avance), le **solde** (le reste, acomptes déduits), et l'**avoir** (qui corrige une facture émise).

**Étapes**

*Acompte et solde depuis un devis accepté*

1. Ouvrez le devis accepté, puis « Créer la facture d'acompte » et indiquez le pourcentage (de 1 à 99 %). Une facture d'acompte **brouillon** est créée.
2. Plus tard, « Créer la facture de solde » : elle reprend les lignes du devis et déduit chaque acompte déjà émis.

*Émettre une facture*

3. Menu **Ventes et facturation → Factures**. Ouvrez le brouillon, vérifiez le client, les lignes, le délai de paiement et les mentions complémentaires (modifiables tant que c'est un brouillon).
4. Cliquez sur « Émettre » et confirmez. Le numéro FAC-AAAA-NNN est attribué et l'échéance fixée.
5. « PDF » télécharge la facture, avec le RIB et la référence à indiquer dans le virement.

*Corriger une facture émise : l'avoir*

6. Sur la facture émise, cliquez sur « Émettre un avoir ». Indiquez le montant de l'avoir et le motif. L'avoir reçoit un numéro AV-AAAA-NNN et se retrouve dans l'onglet des avoirs de la facture.
7. Si besoin, émettez ensuite une nouvelle facture correcte.

![Fiche d'une facture émise](captures/facture-emise.png)

**Pièges**

- **Une facture émise ne se modifie pas et ne se supprime pas.** C'est voulu : c'est une pièce comptable, conservée 10 ans. Sur la capture, vous voyez qu'il n'y a plus de bouton « Modifier ». Vérifiez tout **avant** de cliquer sur « Émettre ».
- Pour une erreur, la seule voie est l'**avoir**. Il ne peut pas dépasser le restant dû sur la facture.
- Les numéros se suivent sans trou ni doublon et repartent de 001 au 1er janvier.
- Un acompte émis est déduit automatiquement du solde : ne le déduisez pas à la main sur les lignes.
- Une facture « En retard » est recalculée chaque jour par Folio : elle peut passer à ce statut le lendemain de l'échéance.
- Créer, émettre ou annuler une facture, un avoir ou un paiement demande le droit de facturation (case « Peut gérer les factures », voir « Utilisateurs et sécurité ») : un comptable ou un commercial sans ce droit les consulte seulement ou n'y a pas accès.
