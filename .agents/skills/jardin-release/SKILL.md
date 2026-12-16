---
name: jardin-release
description: Préparer, contrôler ou exécuter une livraison de Jardin Sonore sur cPanel, du choix client ou backend jusqu’au tag, au push et à la vérification en production.
---

# Livraison Jardin Sonore

Distinguer préparation et mise en ligne. Une demande de préparation seule s’arrête au bilan des contrôles. Respecter les autorisations de l’utilisateur pour le commit, les migrations et la production. Ne jamais afficher les secrets du fichier de déploiement.

## Préparer depuis la racine

1. Lire AGENTS.md, les guidelines et le Makefile. Examiner `git status --short --branch`, les diffs indexé et non indexé, les fichiers non suivis, la branche distante et les derniers tags. Délimiter le lot demandé, sans embarquer de travaux tiers.
2. Choisir le périmètre. Client Next.js → `make lint` et `make app-build`. Backend Symfony → `make backend-lint`, `make backend-cs-check`, `make backend-stan` et `docker compose exec -T php php -d memory_limit=1G ./bin/phpunit`. Pour une interface métier, appliquer jardin-backoffice-review. Signaler tout contrôle indisponible.
3. Pour Doctrine, lire la skill symfony:doctrine-migrations. Vérifier les migrations en attente, le SQL, le retour arrière, le diff de schéma et l’exécution locale autorisée. Garder l’historique de production intact. Vérifier le statut distant en lecture seule si accessible. Le script backend active les migrations par défaut. Si une migration est en attente, obtenir l’accord spécifique pour la base concernée avant exécution. Si le statut est inconnu, suspendre la livraison backend. Ne pas désactiver silencieusement les migrations.
4. Vérifier les scripts de livraison et leurs exclusions. Ils synchronisent les fichiers locaux. Contrôler aussi les fichiers ignorés potentiellement transférés et les suppressions distantes prévues. Bloquer si le contenu livré diverge du lot vérifié ou si une suppression exige une confirmation.

## Livrer sur demande

- Arrêter à la première étape en échec. Après accord, indexer explicitement le lot, relire le diff indexé et créer le commit conventionnel si nécessaire. Vérifier son SHA et créer un tag libre selon la convention `deploy-<sujet>-AAAAMMJJ-NN`. Ne jamais déplacer un tag existant.
- Pousser la branche et le tag séparément. Vérifier avec `git ls-remote` que branche et tag (déréférencé si annoté) correspondent au SHA local. Recontrôler le contenu à synchroniser.
- Utiliser uniquement la cible demandée, `make deploy-client`, `make deploy-backend` ou `make deploy` pour les deux. En cas de livraison partielle, identifier ce qui est déjà en ligne avant toute reprise.
- Vérifier les routes concernées sans écriture, les erreurs applicatives et, si pertinent, le statut Doctrine et les workers. Ne jamais déclencher d’envoi réel pour tester.
- Rapporter périmètre, contrôles, SHA, tag, état des deux push, migrations, état réel de chaque service et limites. Ne pas annoncer une livraison sur la seule réussite du push.
