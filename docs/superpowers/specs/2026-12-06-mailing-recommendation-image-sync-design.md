# Synchroniser l’image des recommandations de campagne

## Intention

Quand l’image d’une recommandation du catalogue change, mettre à jour son image dans les copies liées aux campagnes tant que leur livraison n’a pas commencé. Le bug constaté vient d’une copie créée avant l’ajout de l’image dans le catalogue.

## Approches

- Synchroniser tous les champs du catalogue : écarté, car titre, texte et lien peuvent être personnalisés par campagne.
- Synchroniser uniquement l’image : choix retenu. La synchronisation est déclenchée par le cas d’usage de mise à jour du catalogue et ciblée par l’UUID source ; elle ne doit pas dépendre d’un listener Doctrine implicite. Une transaction couvre les deux écritures.
- Garder des copies indépendantes : préserverait le comportement actuel, mais laisserait l’image absente jusqu’à retrait/réajout manuel.

## Comportement

Après une modification du chemin d’image (nouvelle image ou suppression), mettre à jour `imagePath` des recommandations liées dans les campagnes éditables (`MailingCampaign::isEditable()`). Cela inclut les brouillons, campagnes prêtes au test et tests envoyés ; les campagnes dont la livraison a commencé restent inchangées. Enregistrer catalogue et copies de campagne dans une transaction commune ; si une écriture échoue, annuler les deux et supprimer le nouveau fichier importé. Ne pas modifier le titre, le tag, le texte, l’URL, ni les e-mails déjà envoyés.

Pas de migration. La correction concerne le code local ; aucune mutation ou livraison de campagne en production n’est incluse.

## Parcours des articles

Sur la page publique d’un article, afficher le fil d’Ariane Accueil → Articles → titre de l’article, avec les deux premiers éléments cliquables. Réutiliser le composant Breadcrumbs et son résolveur, en leur passant le titre dynamique de l’article. Ne pas ajouter ce fil à l’aperçu d’édition. Le menu public garde « Articles » dans « Découvrir ». Le menu du backoffice place déjà « Articles » au niveau principal ; conserver ce comportement.

## Vérification

Vérifier le flux de mise à jour catalogue, le filtrage par UUID source, la propagation d’un chemin et de `null`, et l’exclusion des campagnes non éditables, sans envoi réel.
