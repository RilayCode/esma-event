# Finitions avant la présentation du 16 décembre 2026

But : le système actuel, complet et très fluide. On soigne les animations, les états et les interactions.
Style : la maquette Figma validée. Rien ne doit ralentir le site ni gêner la lecture.

## Règles communes
- Animer seulement `transform` et `opacity`. Durées : 120 à 200 ms pour une réponse au toucher, 250 à 400 ms pour un déplacement.
- Une seule courbe (`--souple`), réglée dans `base.css`.
- Chaque action répond tout de suite : appuyé, en cours, réussi, raté.
- Avec « réduire les animations », tout reste utilisable sans mouvement.
- Après chaque lot : tests verts, essai sur ordinateur et téléphone, enregistrement dans git. On peut s'arrêter entre deux lots : le site reste présentable.

## Ce soir

### Lot 1. Retours du test sur téléphone
- [ ] Corriger les remarques de l'utilisateur : elles passent avant tout le reste.

### Lot 2. Galerie : les mouvements que tout le monde verra
- [ ] Passage d'une page à l'autre en fondu ; le dossier touché grandit et devient l'en-tête de l'événement (View Transitions ; les navigateurs qui ne l'ont pas changent de page normalement).
- [ ] Accueil : les dossiers arrivent l'un après l'autre, puis les étudiants montent du bas.
- [ ] Dossier : il s'enfonce un peu au toucher et les photos en sortent.
- [ ] Grille : chaque photo passe de sa couleur à l'image en douceur, au fil du défilement.
- [ ] Visionneuse : la photo s'ouvre depuis sa vignette et y retourne ; glisser vers le bas la ferme.

### Lot 3. Galerie : états et interactions
- [ ] Sélection : la coche rebondit, le compteur s'anime, la barre entre et sort en glissant ; appui long sur téléphone pour commencer.
- [ ] Téléchargement : le bouton passe à « Préparation… », puis « C'est parti », sans double clic possible.
- [ ] Photo qui ne charge pas : message et bouton « Réessayer » à la place du vide.
- [ ] Connexion perdue : petit bandeau, qui disparaît au retour du réseau.
- [ ] Filtres : changement d'école ou d'année sans saut en haut de page.
- [ ] Retrait : bouton en cours d'envoi, puis confirmation animée.
- [ ] États vides illustrés : aucun événement, aucun résultat, page introuvable.

### Lot 4. Admin
- [ ] Remplacer les boîtes grises du navigateur par de vraies fenêtres aux couleurs du site (supprimer une photo, repasser en brouillon, retirer un admin).
- [ ] Mettre à jour l'accueil sans recharger toute la page toutes les 10 secondes.
- [ ] Supprimer un événement : fenêtre de confirmation où l'on retape le titre, puis effacement des photos et des fichiers. Tests d'abord.
- [ ] Publier : moment de réussite, avec le lien de la page à copier.
- [ ] Demandes : la carte traitée s'en va en glissant et les compteurs suivent.
- [ ] Fichiers : le dossier s'ouvre quand on glisse des photos au-dessus ; fin d'envoi animée.
- [ ] Formulaires : erreur sous le champ dès qu'on le quitte, bouton en cours d'enregistrement.

### Lot 5. Vérification d'ensemble
- [ ] Vrai dossier de photos, de l'envoi jusqu'au téléchargement.
- [ ] 300 photos dans un événement : défilement fluide, mémoire stable sur téléphone.
- [ ] Parcours au clavier, contrastes, textes longs, petit écran (360 px).
- [ ] Relecture complète du code.

## Demain matin
- [ ] Ajustements après une nuit de recul, sans nouvelle fonction.
- [ ] Vraies écoles, contact de l'école, mot de passe de l'admin ; retrait de l'événement d'essai.
- [ ] Deux ou trois beaux événements déjà publiés pour la présentation.
- [ ] Répétition : démarrer avec XAMPP et `outils/lancer-travailleur.bat`, sans dépendre de Claude ni d'Internet.
- [ ] Copie de secours du dossier et de la base.

## Si le temps manque
L'ordre à garder : lot 1, lot 2, fenêtres et suppression d'un événement (lot 4), vérification (lot 5), puis le reste.

## Hors de ce plan
- Selfie et recherche par visage : accord de l'école et règles de l'ARTCI à régler avant de traiter des visages.
- Import des archives, hébergement définitif, rapport de budget.
