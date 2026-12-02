# Articles publics et newsletter

## Intention éditoriale

Publier environ une réflexion par mois, signée par Emeric, à partir de sa pratique musicale auprès des tout-petits. Le premier brouillon, « Composer le temps d’une présence musicale », servira de cas de recette avec ses intertitres, sa citation, sa liste et ses références. Vérifier la citation et la source du passage sur le Babylab avant publication. Les comptes rendus et ressources propres à une structure restent privés dans son portail.

## Choix de conception proposé

Créer des articles dédiés dans Symfony, avec une date de publication, un type éditorial et des blocs ordonnés. Une page CMS générique conviendrait à un contenu permanent mais demanderait de recréer la sélection par date et par état pour les newsletters. Des articles stockés dans le code imposeraient un déploiement à chaque publication. Le modèle dédié permet de publier depuis le backoffice et de préparer le même contenu via MCP.

## Éditeur et liens

Choix recommandé : composer par blocs, avec du texte enrichi dans les paragraphes (gras, italique, liens). Un paragraphe long se rédige en continu. Un intertitre, une citation attribuée, une liste ou une image peuvent être insérés à leur place dans le texte. Le rendu HTML est produit par chaque support. Les liens entre une page métier et un article se décident indépendamment dans chaque sens selon leur intérêt pour le lecteur.

## Ordre de livraison

- **V1 — Articles.** Livrer la rédaction dans le backoffice, les blocs et sources de l’article, l’aperçu privé, la publication, la lecture publique et le référencement. Recetter le premier article sur téléphone et ordinateur.
- **Itération suivante — Newsletter.** Intégrer le sélecteur d’article et l’accroche libre, ajouter citation et liste aux mails, adapter les gabarits si nécessaire et vérifier le rendu des campagnes existantes.
- **Puis MCP.** Exposer les brouillons d’articles et leur sélection dans les brouillons de campagne. La publication passe par le backoffice après prévisualisation.

## Détail fonctionnel des trois livraisons

1. **Rédaction et cycle de vie.** Prévoir titre, résumé, type (article au lancement), auteur, image facultative, sources et blocs réordonnables. Gérer brouillon, aperçu privé, publication et dépublication. Fixer le slug à la première publication. Réserver la suppression définitive à une action confirmée dans la fiche. Signaler les campagnes liées avant retrait, car les mails envoyés conservent leur lien.
2. **Édition et présentation.** Reprendre les conventions de composition des mails pour texte enrichi avec liens, image et texte avec image. Ajouter citation avec attribution et listes aux deux supports. Prévoir des intertitres dans l’article et des références finales sous « Sources et liens », repliables avec un dépliant natif. Adapter le rendu au site et aux clients mail. Dans le backoffice, reprendre le tableau commun, les actions compactes nommées et le dialogue pour sélectionner un article. Vérifier au clavier et sur petit écran le déplacement des blocs, le focus, les libellés et les boutons de validation.
3. **Lecture publique.** Ajouter un lien HTML « Articles » dans « Découvrir », sur ordinateur et mobile. Servir une liste paginée par date décroissante et chaque article à une adresse stable sous /articles/. Afficher la pagination lorsque plusieurs pages existent, avec de vrais liens. Reprendre les couleurs et les caractères de la vitrine. Concevoir la lecture en une colonne sur téléphone, avec des images adaptatives, des citations lisibles et une largeur de texte confortable sur grand écran.
4. **Référencement.** Rendre le texte et les liens dans le HTML initial. Générer titre et description à partir du titre et du résumé, avec surcharge facultative. Fournir URL canonique, aperçu de partage et données structurées Article cohérentes avec la signature et la date visibles. Relier la signature à la présentation d’Emeric. Étendre le sitemap existant aux seuls articles publiés avec une date de modification fidèle. Vérifier que publication et retrait actualisent liste, détail et sitemap, y compris leurs caches. Ajouter des liens contextuels entre articles et pages métier lorsque le sujet s’y prête.
5. **Newsletter et MCP.** Permettre de chercher un article publié dans un dialogue et de le rattacher à un bloc. Laisser écrire une accroche spécifique au numéro. Prévoir un lien explicite et descriptif accessible même si le client mail ne rend pas toute la carte cliquable. Conserver le contenu composé dans la campagne. Exposer par MCP la recherche, la lecture, la préparation et la modification des brouillons ainsi que la sélection d’article dans un brouillon de campagne. Réutiliser les permissions, validations et contrôles de révision existants. La publication reste une action du backoffice.
6. **Recette.** Parcourir le chemin brouillon → aperçu → publication → sélection newsletter → aperçu du mail sur téléphone. Vérifier aussi dépublication, confidentialité des brouillons et ressources privées, navigation clavier, rendu du mail et absence de débordement. Après lancement, contrôler l’indexation du premier article puis suivre les requêtes, impressions et clics dans Search Console.

## Suite

Prévoir en V2 le RSS alimenté par les résumés, la recherche publique lorsque le volume le justifie et les futurs types « piste de lecture » et « nouvelle ». Conserver les liens déjà diffusés lors de ces évolutions.
