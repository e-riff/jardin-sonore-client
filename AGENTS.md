# Jardin Sonore

## Références

- Lire et respecter les [conventions du projet](.codex/jardin-sonore-guidelines.md) avant toute modification importante. Elles regroupent les règles front, PHP, Symfony, backoffice, tests et déploiement.
- Pour une reprise, consulter [ROADMAP.md](ROADMAP.md). Elle seule porte les priorités et le point de reprise. Les plans datés conservent les décisions historiques.

## Environnement

- Front Next.js dans `jardin-sonore-client/`, API Symfony, backoffice, portail et traitements métier dans `jardin-sonore-backend/`.
- Piloter Docker Compose depuis la racine. Utiliser `make print-urls` pour les adresses locales. Réutiliser le client sur http://localhost:3000 sans lancer de serveur parallèle.

## Vérification et livraison

- Suivre la checklist des conventions du projet. Pour la suite backend complète, utiliser `docker compose exec -T php php -d memory_limit=1G ./bin/phpunit`.
- Pour une modification visuelle significative du backoffice, appliquer [jardin-backoffice-review](.agents/skills/jardin-backoffice-review/SKILL.md) et préciser les écrans, formats et interactions testés ou indisponibles.
- Pour préparer ou effectuer une mise en ligne, appliquer [jardin-release](.agents/skills/jardin-release/SKILL.md). Respecter les accords requis pour le commit, les migrations et le déploiement. Vérifier le commit, le tag et les deux push avant livraison, sauf demande explicite contraire.
