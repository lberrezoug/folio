**À quoi ça sert**

Donner à vos devis, proformas, factures et avoirs l'apparence voulue (logo, couleur, ordre des blocs, taille du texte), sans changer ce qu'ils disent. Un modèle change **la présentation seulement** : les montants facturés, les coordonnées du client et les mentions légales restent toujours sur le document.

**Étapes**

1. Menu **Paramètres → Modèles de documents**, bouton de création. Donnez un nom et choisissez un **style de départ** : **Par défaut** (le style utilisé quand vous ne choisissez rien : logo à gauche, vos coordonnées alignées à droite dans la marge haute de la première page), Variante 1, Variante 2, Variante 3 ou **Libre** (voir « Dessiner sa propre page » plus bas).
2. Réglez les options. Chaque liste commence par « Selon le style », qui garde l'apparence du style choisi :
   - **Présentation** : couleur (vide = couleur de votre identité), position et taille du logo, numérotation des lignes, cadre de signature sur les devis, texte du pied de page.
   - **En-tête** : cochez ou décochez l'activité, l'adresse, le téléphone, l'e-mail et le site web, et changez le **libellé** devant le téléphone, l'e-mail, le site web, la carte auto-entrepreneur et le NIF (par exemple « Carte AE » ou « N° fiscal »). Libellé vide : le libellé habituel. Le nom, le numéro de carte et le NIF sont toujours imprimés.
   - **Cachet et signature** : emplacement (pas de cachet, en bas à gauche, au centre ou à droite du document) et taille. L'image elle-même se choisit dans **Paramètres → Identité**.
   - **Disposition des blocs** : alignement des coordonnées, du titre et des dates, numéro dans le titre ou avec les dates, position et libellé du bloc client, dates en tableau, montant en lettres à côté ou sous le total, ordre paiement et mentions.
   - **Mise en page** : taille du texte, marges, espacement et largeur de la colonne désignation.
3. L'**aperçu** à côté se met à jour à chaque changement. Il montre un document fictif : rien n'est enregistré et aucun numéro n'est utilisé. Choisissez le type de document et la langue pour vérifier chaque cas.
4. Dans « Par défaut pour », cochez les types qui doivent utiliser ce modèle (devis, proforma, facture, avoir). Il y a **un seul modèle par défaut par type** : le choisir ici le retire du précédent.
5. Pour utiliser un autre modèle sur un seul document, ouvrez le devis, la proforma, la facture ou l'avoir et cliquez sur **Modèle**, puis choisissez-le (« Modèle par défaut du type » pour revenir en arrière). Le PDF et les e-mails suivent ce choix. Une facture émise et verrouillée peut aussi être changée : seule l'apparence change, et le choix est noté dans le journal d'activité.
6. Pour partir d'un modèle existant, utilisez **Dupliquer** dans la liste, puis modifiez la copie.

**Dessiner sa propre page (style Libre)**

Avec le style **Libre**, vous placez vous-même chaque élément sur une page A4, au lieu de choisir des options. Il faut un écran d'ordinateur : sur un petit écran, l'éditeur est remplacé par un message.

1. Choisissez un **modèle de départ** (Page vide, Lettre ou Bandeau) ou gardez la page vide. Un modèle de départ remplace toute la page ; Ctrl+Z ramène la précédente. **Revenir à la version ouverte** restaure la page telle qu'elle était à l'ouverture du modèle.
2. **Ajoutez un élément** avec la barre d'outils : texte, champ de données (nom du client, objet, coordonnées de l'émetteur, etc.), logo, **cachet / signature** (l'image de Paramètres → Identité, à placer au millimètre), trait horizontal ou vertical, rectangle. Il y a toujours un seul **tableau des lignes** et un seul bloc **totaux**.
3. Glissez un élément pour le déplacer et ses poignées pour le redimensionner. Les flèches le déplacent (Maj : 5 mm, Alt : taille), Suppr le retire, Ctrl+Z / Ctrl+Y annulent et rétablissent. La **grille** cale les positions ; saisissez des valeurs exactes dans **Position et taille (mm)**.
4. **Apparence de l'élément** : police, taille, gras, italique, alignement, interligne, couleur du texte, fond, bordure. **Réinitialiser l'apparence** revient aux valeurs par défaut. Les marges se règlent dans **Marges de la page (mm)**.
5. L'aperçu et le PDF utilisent le vrai document : le tableau des lignes démarre là où vous l'avez placé et continue sur les pages suivantes quand il y a beaucoup de lignes ; ce que vous placez dessous suit la dernière ligne. Un élément placé entièrement dans la marge haute ou basse est répété sur chaque page.

Certains éléments sont **obligatoires** (numéro du document, mentions légales, totaux, tableau des lignes) : on ne peut pas les supprimer, et le modèle ne s'enregistre pas s'ils seraient illisibles, cachés sous un autre élément ou coupés. Le panneau **Vérifications** liste ces points bloquants et les autres avertissements (texte qui ne tient pas dans sa case, chevauchements, élément sur une marge, contraste faible) ; cliquez sur l'un d'eux pour montrer l'élément. Les vérifications utilisent les textes les plus longs des quatre documents dans les deux langues.

**Pièges**

- Seul le propriétaire crée et modifie les modèles ; le bouton « Modèle » d'un document est ouvert à qui peut modifier ce document, même verrouillé.
- Un modèle n'est **pas figé** à l'émission : si vous le modifiez plus tard, les documents déjà émis prennent la nouvelle apparence à la prochaine génération du PDF.
- Supprimer un modèle ne touche à aucun contenu : les documents qui l'utilisaient reprennent le modèle par défaut de leur type, ou l'apparence d'origine s'il n'y en a pas.
- Avec un grand texte, des marges larges et un espacement aéré, un document court peut passer sur une deuxième page. Choisissez une taille plus petite ou des marges étroites pour le garder sur une page.
- Aucun HTML ni CSS n'est saisissable : les options sont des listes fermées.
- Style Libre : la page est enregistrée sous forme de données validées, jamais de HTML. Les textes sont imprimés tels que saisis ; il n'y a pas de champ personnalisé en dehors de la liste proposée, et la page se modifie sur ordinateur seulement.
- Style Libre : un texte plus large que sa case est coupé dans le PDF, et la largeur à l'écran peut différer d'environ 1 % de celle du PDF. Gardez un peu de marge et lisez les avertissements.
- Le cachet et la signature sont une **seule image PNG à fond transparent** (Paramètres → Identité) : sans fond transparent, elle cache ce qui se trouve dessous. Elle est ré-encodée à l'enregistrement et réduite si elle est très grande.
- Le cachet est imprimé **à la fin du document**, après le cadre de signature d'un devis. S'il ne reste pas assez de place sur la page, il passe seul sur la page suivante : choisissez une taille plus petite, ou des marges plus étroites. Dans le style Libre, placez l'élément à l'endroit exact voulu.
- **Taille du texte** et **saut de ligne de l'identité** règlent le bloc de coordonnées de l'en-tête : par défaut « Réduite » et « Très réduit » ; choisissez « Normale » et « Normal » pour revenir à l'ancien aspect. La première ligne (votre nom) se règle dans **Paramètres → Identité**, champ « Nom affiché en tête des documents ».  **Logo par rapport au texte** choisit entre le haut (comme sur une lettre à en-tête) et le centre.
