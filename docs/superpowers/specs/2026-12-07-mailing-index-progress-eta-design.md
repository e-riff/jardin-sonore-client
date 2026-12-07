# Index des mailings et suivi des envois

## Intention

Rendre l'index des campagnes rapide et indiquer, avant et pendant un envoi, la progression réelle et la date estimée du dernier lot à dispatcher. Les informations de l'index se mettent à jour au rechargement de la page, comme demandé.

## Constat

L'index charge toutes les campagnes comme objets métier complets et relance une résolution d'audience pour chacune, avant même la recherche et le tri. La production contient actuellement sept campagnes : le nombre de lignes seul n'explique donc pas la lenteur. La file enregistre déjà l'état de chaque destinataire et la date de dispatch. Le cron partage `MAILING_WINDOW_LIMIT`, `MAILING_WINDOW_MINUTES` et `MAILING_DISPATCH_BATCH_SIZE` entre les campagnes.

## Approches

1. **Retenue : liste légère et chiffres calculés à la demande.** Lire seulement les champs nécessaires à l'index et agréger en une requête les états des destinataires des campagnes déjà lancées. Garder la résolution détaillée de l'audience sur la page d'audience et la page de confirmation. L'index indique « Audience configurée » pour un brouillon et le nombre figé de destinataires en file pour une campagne lancée. L'estimation est calculée côté serveur au chargement de la page. Aucun rafraîchissement automatique ni migration.
2. Garder le décompte dynamique dans l'index et le mettre en cache. Cela conserve exactement le libellé actuel, mais ajoute une invalidation délicate quand les contacts ou les filtres changent et ne supprime pas le travail de résolution à froid.

## Affichage

- Avant confirmation de l'envoi : montrer sur la page d'envoi une date indicative pour le dispatch du dernier lot, à partir du nombre de destinataires et des paramètres actifs du quota.
- Après mise en file : sur l'index et la page d'envoi, montrer `envoyés / total` et le pourcentage correspondant. Distinguer les messages en attente, en traitement, en échec ou incertains si ces états existent.
- Pour une campagne active avec des destinataires en attente : afficher « Dernier lot prévu le … à … », en heure locale. La date tient compte du quota global déjà consommé dans la fenêtre glissante, de la taille des vagues, de la cadence du cron et des campagnes en attente avant celle-ci.
- La date est une estimation du **dispatch du dernier lot**, pas une garantie de réception SMTP. La masquer ou l'indiquer comme indisponible lorsque la campagne est arrêtée, que la file est bloquée, ou que la cadence réelle ne peut pas être déduite avec assez de fiabilité. Une autre campagne, une erreur ou un worker lent peut décaler la fin.
- Les valeurs sont recalculées au rechargement de la page. Aucun envoi supplémentaire n'est déclenché par la consultation.

## Vérification

Mesurer séparément le temps de préparation de l'index avant et après sur des données comparables. Tester les calculs avec fenêtres pleines, quota partagé, plusieurs lots, états d'erreur et changement de configuration. Vérifier la page d'envoi, l'index, le lint/style et la suite backend adaptée. Aucun test ne doit envoyer de vrai courriel.
