**À quoi ça sert**

Accompagner le devis d'un document de plusieurs pages qui explique **pourquoi et comment** : la situation du client, ce que vous proposez, le planning, le prix. Le client ne reçoit qu'un PDF, à vos couleurs.

**Étapes**

1. Réglez une fois votre charte : menu **Paramètres → Identité**, section « Apparence des documents ». Logo (PNG, JPG ou SVG), couleur principale, couleur d'accent, thème (« Cabinet » ou « Atelier technique »), pied de page.
2. Sur la fiche d'un devis, cliquez sur « Générer la proposition », choisissez le modèle et le titre. Un **brouillon** s'ouvre.
3. À gauche, les **blocs** du document : couverture, textes, chiffres clés, encadré, tableau des phases, jalons, à propos, tarifs, signatures. Vous pouvez en ajouter, en retirer, les réordonner et modifier leur texte. Le bloc « Tarifs du devis » reprend seul les lignes et le total du devis.
4. À droite, l'**aperçu** montre le vrai PDF, page par page. Il se met à jour environ deux secondes après votre dernière saisie. L'onglet « Variables » insère une donnée du devis ou du client, par exemple `{{ entreprise.raison_sociale }}`.
5. Les passages entre crochets, comme `[date]`, sont **à compléter** : ils sont surlignés en jaune dans l'aperçu, et leur nombre est affiché au-dessus.
6. Quand il ne reste aucun champ à compléter et que le devis est émis, cliquez sur « Finaliser ». Le PDF est généré, rangé et verrouillé, avec sa date et son empreinte.
7. « Envoyer par e-mail » ouvre un message prérempli à relire. Le client reçoit la proposition et le devis en pièces jointes.
8. Pour corriger après coup : « Créer une nouvelle version ». Le document repasse en brouillon ; à la finalisation suivante il devient la version 2. Les versions précédentes restent consultables en bas de la fiche.

**Pièges**

- « Finaliser » est refusé tant qu'il reste un `[...]`, ou si le devis est encore en brouillon.
- Une version finalisée ne se modifie plus et ne se supprime pas : c'est ce que le client a reçu.
- Si vous modifiez le devis après la finalisation, l'envoi est refusé : créez une nouvelle version pour que la proposition et le devis disent la même chose.
- « Commencer sur une nouvelle page », dans un bloc, évite qu'une section démarre en bas de page. Vérifiez dans l'aperçu qu'aucune page ne reste presque vide.
- Le thème et les couleurs viennent de la charte : les changer modifie les prochains PDF, jamais ceux déjà finalisés.
