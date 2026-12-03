# Articles dans les newsletters et accès MCP

## Décisions validées

- Les campagnes MCP choisissent explicitement `campaignType: newsletter | outreach` ; la newsletter conserve son masque réservé.
- Le mail peut référencer un article publié, avec une introduction libre mise en forme, une couverture facultative et un lien explicite. Le sélecteur backoffice et le MCP utilisent la même résolution serveur.
- Ajouter les blocs citation et liste aux mails, en conservant les anciens blocs et les rendus HTML/texte.
- Le MCP peut rechercher/lire les articles, créer et modifier des brouillons, ajouter des images JPEG/PNG/WebP et dépublier. Toute modification d’un article publié est refusée. Aucun outil ne publie ni ne supprime.
- Conserver blocs ordonnés, HTML filtré, sources avec ou sans URL, auteur, catégorie et référencement. Les révisions évitent d’écraser une modification concurrente ; une relance de création ne doit pas dupliquer l’article.

## Exécution

- [x] Étendre les blocs métier et les rendus des mails ; résoudre les références publiées et gérer le retrait avant envoi.
- [x] Ajouter le sélecteur d’article et les champs adaptés dans le backoffice, avec présentation mobile et dialogues communs.
- [x] Exposer les mêmes blocs à la création/modification MCP d’une campagne, y compris les images.
- [x] Ajouter les opérations MCP articles, validations, révisions et protection de la publication.
- [x] Relire et appliquer en local/test la migration technique d’idempotence si nécessaire ; vérifier le schéma.
- [x] Vérifier les droits, conflits, reprises, HTML/texte, formulaires, types de campagne et compatibilité des anciens contenus.
- [x] Mettre à jour la documentation du connecteur et la roadmap ; consigner les contrôles réellement effectués.

## Contrôles effectués

- Suite backend `docker compose exec -T php php -d memory_limit=1G ./bin/phpunit` : 904 tests / 4 786 assertions sans échec, 2 dépréciations et 17 notices. Une notice nouvelle du resolver a été corrigée (attentes explicites du mock), son contrôle ciblé repasse sans notice.
- Après ajout de la compatibilité des blocs backoffice relus par MCP : 21 tests ciblés / 128 assertions sans échec ; puis resolver seul 2 tests / 11 assertions sans notice.
- `composer stan`, `composer cs-check`, `lint:container`, `lint:twig templates` (176 templates), `lint:yaml translations` (17 fichiers), `node --check` et `git diff --check` réussis. `asset-map:compile` : 88 assets.
- Front : `npm run lint` sans erreur (2 avertissements image déjà présents), `npm run build -- --webpack` réussi à la seconde tentative après le rappel de sécurité Next connu. Aucune mise à niveau de dépendance dans ce lot.
- Navigateur sur fixture du vrai formulaire rendue par Symfony avec les assets réels : sélection article, recherche, retour du titre, largeur 390 px sans débordement (dialogue 350 px) et 1280 px sans débordement. Pas de soumission de campagne ni d’envoi. Fermeture Échap rendue explicite avec Stimulus pour éviter que le champ recherche ne consomme la touche.
- Migration `Version20261202140941` exécutée seule avec `doctrine:migrations:execute --up --no-interaction`, en local et `--env=test`. SQL et retour arrière relus. `doctrine:schema:update --dump-sql` local : aucun écart. La base test conserve des écarts historiques hors articles (tables tags, colonnes adresse, notification MCP) : aucun SQL hors périmètre n’a été appliqué.
- Documentation : [guide éditorial MCP](../../mcp-editorial-tools.md), plus descriptions et exemples intégrés aux schémas `tools/list` (HTML, couleurs exactes, images, champs requis et limites).

Livraison autorisée le 3 décembre : nouvelle suite complète 905 tests / 4 794 assertions sans échec, 2 dépréciations et 16 notices existantes. Revue indépendante sans blocage critique ou important. Précontrôle production : schéma synchronisé, aucune migration en attente avant transfert. Le verrou `MCP_ARTICLE_WRITE_ENABLED` est désactivé par défaut dans le code ; son activation en production accompagne cette livraison autorisée.

## Périmètre ultérieur

RSS et révisions éditoriales d’articles publiés restent différés. La publication se fait dans le backoffice après relecture humaine.
