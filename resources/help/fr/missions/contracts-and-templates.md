**À quoi ça sert**

Ranger vos contrats, avenants et accords de confidentialité avec le bon client, suivre leur signature, et personnaliser les e-mails et documents de Folio.

**Étapes**

*Un contrat*

1. Rédigez votre contrat comme d'habitude (vous-même, votre conseil ou votre client), puis enregistrez-le en PDF.
2. Menu **Missions et documents → Contrats**, bouton de création : choisissez le type (contrat, avenant, accord de confidentialité), le client, éventuellement le devis lié, et joignez le PDF.
3. « Émettre » attribue le numéro CTR-AAAA-NNN (un avenant prend le numéro de son contrat suivi de -A1, -A2…). « Document » télécharge le PDF joint.
4. Une fois signé par les deux parties, « Déposer la version signée » (scan, date de signature). Le document signé est archivé tel quel.
5. Si le contrat prend fin avant d'être signé : « Annuler le contrat », avec un motif.

*Les conditions générales*

6. **Paramètres → Documents** : joignez vos propres conditions générales en PDF. Elles sont jointes à chaque devis envoyé, à la place du modèle « Conditions générales de prestation (exemple à adapter) ». Une copie est gardée avec chaque devis.

*Les modèles*

7. Menu **Missions et documents → Modèles** : chaque modèle (e-mail, document de mission ou brochure en blocs) a un nom, une langue, un sujet et un corps. Un modèle manquant ou ancien se recrée avec **Générer depuis mes activités** : Folio propose les modèles du kit à créer ou à remplacer (l'ancienne version reste dans l'historique). Les variables s'écrivent entre doubles accolades, par exemple `{{ entreprise.raison_sociale }}` ou `{{ facture.total }}` ; la liste disponible est indiquée dans l'écran de modification.
8. Utilisez l'aperçu avant d'enregistrer. Chaque enregistrement crée une **version** ; l'onglet des versions permet de revenir en arrière.
9. **Supprimer** (corbeille dans la liste, ou bouton de l'écran de modification) efface le modèle et son historique, définitivement. Un modèle dont des documents sont issus est conservé : désactivez-le. Si Folio se sert du modèle (envoi, document de mission, relance), la confirmation le dit : recréez-le avec **Générer depuis mes activités** avant d'utiliser la fonction.

**Pièges**

- Un contrat ne s'émet qu'avec son document joint. Un contrat émis ne se modifie plus ; un contrat signé est en lecture seule.
- Un modèle n'accepte que les variables autorisées : une variable inconnue ou une expression non permise fait échouer le rendu avec un message, sans rien casser.
- Modifier un modèle change les **prochains** documents ; ce qui a déjà été envoyé ne bouge pas.
- Faites vérifier vos contrats et conditions générales par un professionnel : Folio les range et les suit, il ne les rédige pas.
