---
name: jardin-backoffice-review
description: Vérifier dans le navigateur les écrans Symfony du backoffice Jardin Sonore après une modification Twig, CSS, Stimulus ou de formulaire, sur mobile et ordinateur, y compris les dialogues et tableaux.
---

# Recette du backoffice

1. Identifier les écrans touchés depuis le diff ou la demande. Pour un composant commun, inclure une autre page représentative. Lire les repères d’interface des guidelines du projet et la skill agent-browser.
2. Repérer l’URL backend avec `make print-urls` et les services existants avec `docker compose ps`. Utiliser une session locale autorisée et des données de test. Ne pas démarrer un second serveur. Sans accès, faire la revue statique et signaler les essais manquants.
3. Tester au minimum un mobile (par exemple 375 × 812) et un ordinateur (1440 × 900). Reprendre un instantané après chaque changement de taille ou remplacement Turbo. Comparer largeur du document et largeur visible, puis inspecter les éléments tronqués et les zones défilantes. Vérifier visuellement les états ouverts.
4. Parcourir les interactions modifiées au clavier puis au pointeur. Vérifier selon l’écran les points suivants.
   - En-tête compact, action principale unique, icônes SVG nommées, cibles accessibles, libellés lisibles et aucun débordement.
   - Tableaux avec recherche, filtres, tri et ouverture de fiche au clic et au clavier. Une action interne ne doit pas ouvrir la ligne. Vérifier la présentation mobile.
   - Dialogues natifs au premier plan, focus visible et restauré à la fermeture. Tester séparément Échap, bouton et fond. Annuler et Enregistrer restent côte à côte sur mobile. Pour les popovers, vérifier clic extérieur et Échap.
   - Formulaires avec espace entre label et focus, y compris dans les fieldsets, cases alignées, cardinalité Tom Select et erreurs de validation lisibles.
5. Pour les actions destructives, contrôler la confirmation puis annuler. Ne pas envoyer de message ni modifier de données réelles. Ne conserver aucune capture contenant des données privées dans le dépôt.
6. Rendre un tableau par écran et format avec interaction, résultat observé et anomalie reproductible. Distinguer vérifié, anomalie et non testé. En revue seule, proposer les corrections sans les appliquer. Après correction demandée, rejouer les cas concernés.
