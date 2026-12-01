# Formulaire DTO et transport e-mails Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Adopter les formulaires sur DTO et isoler/fiabiliser les messages d'envoi d'e-mails avec les outils Symfony 8.2.

**Architecture:** Champ décrit par attributs sur le DTO applicatif ; FormType de compatibilité pour le bouton et le préfixe. Transport Doctrine emails séparé du PDF, worker dédié, transaction commune pour revendication et insertion groupée des messages d'une vague.

**Tech Stack:** Symfony 8.2, Form, Messenger, Doctrine DBAL/ORM, Docker Compose, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-30-symfony82-forms-messenger-design.md`, approuvée par l'utilisateur, avec demande de tests renforcés.

## Global Constraints

- Pas d'envoi SMTP réel ni de hausse des quotas/fenêtres/taille de vague.
- Notifications hors quota de campagne : aucune limitation globale sur emails ; tester fenêtre campagne pleine et notification toujours distribuable, sans consommation du quota.
- Conserver l'envoi SMTP dans le handler métier, avec `mailer.message_bus: false` explicite pour empêcher une seconde mise en file.
- Transport emails Doctrine sur default ; préserver les messages historiques dans async et failed.
- Pas de suppression de fichier, commit ou déploiement dans ce lot sans demande explicite ultérieure.
- Travailler dans le checkout actuel sur une branche dédiée selon la préférence déjà donnée.

## Review Focus

- Échec pendant/après insertion du lot : rollback des messages, des revendications et de l'état de campagne.
- Quotas, répétition de commande, campagnes arrêtées et lots partiellement valides : aucun doublon ou dépassement.
- Vieux messages async et messages réessayés depuis failed : consommation sans nouveau routage inattendu.
- Refus/éligibilité modifiés après distribution : garder les contrôles existants avant SMTP.
- Mailer doit envoyer avant que le handler marque sent ; PDF ne doit pas dépendre des pauses e-mails.

### Task 1: Formulaire DTO sans régression HTML

**Files:** `src/Application/Form/Model/OutreachSettingsFormModel.php`, `src/Application/Form/OutreachSettingsType.php`, `tests/Functional/Application/Form/OutreachSettingsTypeTest.php` (sous jardin-sonore-backend).

- [x] Ajouter un test DTO direct, type entier déduit et validation des bornes 0/520, valeurs invalides, champ vide et texte non numérique ; voir échouer la création du type DTO.
- [x] Déclarer AsFormType et FormField ; conserver le FormType comme enfant du type DTO pour save et outreach_settings.
- [x] Vérifier noms HTML, options traduites, contraintes et erreurs sur le champ avec les vrais services Form/Validator ; exécuter aussi les tests de préparation de campagne.

### Task 2: Transport e-mails et exploitation

**Files:** `config/packages/messenger.php`, `config/packages/mailer.php`, `docker-compose.yml`, `docs/mailing.md`, `scripts/deploy-backend.sh`, `scripts/check-email-worker-cron.sh`, `scripts/tests/email-worker-cron.test.mjs`, `.env`/paramètres uniquement si nécessaire ; nouveaux tests d'intégration routage et cooldown.

- [x] Tester routage des trois messages e-mail vers emails, PDF vers async, transport failed conservé ; voir le test échouer avant configuration.
- [x] Configurer emails Doctrine/default, queue_name emails, retries explicitement conservés et cooldown 5 échecs / 1 seconde / multiplicateur 2 / plafond 60 secondes.
- [x] Conserver les transports in-memory en test et ajouter des tests avec transport Doctrine réel séparés.
- [x] Configurer mailer.message_bus false et vérifier qu'un envoi métier n'est pas remis en file comme SendEmailMessage.
- [x] Déclarer workers locaux distincts async/emails ; documenter les commandes de production après inspection de l'exploitation existante. Ne pas démarrer les nouveaux services automatiquement.
- [x] Tester les pauses avec horloge simulée et indépendance du PDF, ainsi que les messages historiques et retentatives, sans SMTP.

### Task 3: Distribution par lot atomique

**Files:** `src/Application/Command/DispatchPendingMailingCampaignsCommand.php`, nouveau test d'intégration de cette commande.

- [x] Ajouter une fixture en transaction test et un bus réel utilisant DoctrineSender sur la même connexion ; compter les insertions Messenger avec les données de debug Doctrine.
- [x] Voir échouer le test de lot multi-destinataires et le test d'échec après écriture : destinataires doivent redevenir pending, messages absents, campagne restaurée.
- [x] Injecter MailingCampaignDeliveryTransactionInterface ; une transaction par vague comprenant transition conditionnelle, revendication et BatchDispatcher.
- [x] Décrémenter capacité et journaliser uniquement après succès. Préserver ordre, identifiants, limite et verrou existants.
- [x] Couvrir fenêtre pleine, lot limité, deux exécutions sans doublon, campagne arrêtée, échec de préparation, échec transport et préservation des vagues précédemment validées.
- [x] Mesurer le nombre d'INSERT d'un lot multi-destinataires et vérifier l'identité des messages conservés.

### Task 4: Vérification et bilan

- [x] Suite complète backend avec memory_limit=1G ; PHPStan, style, lint conteneur/Twig/YAML, configuration Compose, cache prod et assets.
- [x] Revue indépendante finale et correction des risques concrets ; aucun test réel d'envoi.
- [x] Mettre à jour ROADMAP avec résultats, limites de la mesure (vague à 1 : aucun gain SQL) et procédures de bascule/reprise.
- [x] Rapport local et messages de commit proposés, sans commit ni livraison automatique.

## Journal d'exécution

Branche `feat/symfony82-forms-email-transport`, checkout actuel selon choix déjà donné. Cadrage et exécution directe approuvés, notifications explicitement hors quota.

- Formulaire : création du type DTO vue en erreur avant attributs ; DTO et FormType de compatibilité ensuite verts. Les champs entiers non nullables de Symfony 8.2 utilisent 0 pour une saisie vide ; le test conserve ce comportement et le champ HTML reste requis.
- Transport : tests rouges sur l'absence de `emails` et de la stratégie de pause, puis verts sur routage, reprise depuis l'ancien nom, envoi synchrone dans le handler et fonctionnement du PDF pendant la pause.
- Lots : tests rouges sur 3 INSERT au lieu d'un, revendications conservées après échec et message restant après échec de préparation ; corrigés par transaction commune et BatchDispatcher. Les tests rejouent ensuite la vague annulée avec succès.
- Ruling: rafraîchir le statut de campagne avant chaque vague via le repository existant — le test de deux distributions successives détectait un statut Doctrine conservé en cache ; cela préserve aussi une décision récente d'arrêt.
- Ruling: ajouter un contrôle préalable de crontab au déploiement — l'inspection réelle confirme que le worker prod ne consomme que async ; éviter une livraison silencieuse qui remplirait emails sans consommateur. Test shell via Node sans réseau ni crontab réelle. Le contrôle ne remplace pas la vérification du processus après livraison.
- SMTP réel et consommateurs de production : aucune mutation et aucun envoi. Pas de lancement de service local supplémentaire.

### Constats de revue et corrections

- Contrat HTML : le guesser de type retirait required malgré la propriété int ; test de la vue observé en échec puis option required explicite sur le DTO.
- Arrêt entre lecture et revendication : test rouge reproduisant une vague malgré STOPPED ; lecture verrouillée `findForDeliveryDispatch` dans la transaction, quel que soit l’état de départ. Un second test avec deux connexions réelles vérifie qu'un arrêt concurrent attend la fin de la vague puis réussit après libération.
- SMTP : test renforcé avec bus attendant zéro dispatch de SendEmailMessage ; retrait temporaire de message_bus=false observé en échec, configuration restaurée.
- Reprise réelle : tests de la commande Symfony failed:retry, pour origine async/emails et mode immédiat/redispatch. Documentation corrigée : redispatch utilise le routage actuel.
- Déploiement : crons rattachés au checkout cible ; tests sur deux ordres de files, options intercalées, --all, verrous partagés, autre checkout. Les fichiers README et runbook précisent la séparation et le vrai comptage SQL avant retour arrière (stats masque les retries différés/réservations).

## Bilan final local

- Suite complète : **865 tests PHP / 4 594 assertions**, sans échec, 2 dépréciations et 16 notices préexistantes.
- **13 tests Node** du contrôle de crontab, tous verts (autre checkout, verrous partagés, deux ordres de files, options intercalées et --all compris).
- PHPStan : zéro erreur ; PHP-CS-Fixer : zéro fichier à corriger ; conteneur et 170 templates Twig valides ; Compose valide ; syntaxe shell valide ; cache prod reconstruit et 86 assets compilés.
- Tests de transport : Doctrine réel sur table temporaire de base `_test`, sans SMTP ; défauts vus en rouge avant correction. Concurrence testée avec deux connexions indépendantes. Notification effectivement distribuée par sa commande malgré une fenêtre de campagne pleine, sans consommation du quota.
- Revue indépendante : constats sur required, verrou de campagne, contrôle du checkout/consommateurs, preuve d’absence de double mise en file et reprise failed traités ; sa session a atteint une limite d’usage avant un rapport final global. Chaque correctif est ensuite couvert par les tests et la suite complète. Aucune nouvelle revue indépendante prétendue après corrections.
- Aucun commit, push, déploiement, changement de crontab ou lancement d’un nouveau service ; aucune migration et aucun envoi SMTP réel.

Commandes exécutées : `docker compose exec -T php php -d memory_limit=1G ./bin/phpunit` (avec filtres pendant le développement, puis suite complète), `composer run stan`, `composer run cs-fix`, `composer run cs-check`, `php bin/console lint:container`, `php bin/console lint:twig templates`, `php bin/console cache:clear --env=prod --no-debug`, `php bin/console asset-map:compile --env=prod --no-debug` dans le conteneur PHP ; `docker compose config --quiet`, `node --test scripts/tests/email-worker-cron.test.mjs`, `bash -n scripts/deploy-backend.sh scripts/check-email-worker-cron.sh`, `git diff --check`. Inspection SSH limitée à la lecture des crons pertinents ; aucune édition distante.

Préparation d'une future livraison : installer le consommateur emails du bon checkout avec son propre verrou, conserver le worker async, puis vérifier les processus et les files. Le préflight bloque maintenant le script de livraison si la crontab ne correspond pas au format documenté. La présence d’un cron ne prouve pas son exécution. Aucun gain SQL n’est attendu avec une taille de vague égale à 1 ; la mesure sur 3 destinataires donne 1 INSERT au lieu de 3.

Messages de commit proposés : `refactor(form): define outreach settings on its DTO` puis `feat(messenger): isolate email delivery and dispatch atomic batches`.

### Fichiers du lot

- `ROADMAP.md`
- `docker-compose.yml`
- `docs/superpowers/plans/2026-11-30-symfony82-forms-messenger.md`
- `docs/superpowers/specs/2026-11-30-symfony82-forms-messenger-design.md`
- `jardin-sonore-backend/README.md`
- `jardin-sonore-backend/config/packages/mailer.php`
- `jardin-sonore-backend/config/packages/messenger.php`
- `jardin-sonore-backend/docs/mailing.md`
- `jardin-sonore-backend/src/Application/Command/DispatchPendingMailingCampaignsCommand.php`
- `jardin-sonore-backend/src/Application/Form/Model/OutreachSettingsFormModel.php`
- `jardin-sonore-backend/src/Application/Form/OutreachSettingsType.php`
- `jardin-sonore-backend/src/Domain/Repository/MailingCampaignRepositoryInterface.php`
- `jardin-sonore-backend/src/Infrastructure/Doctrine/Repository/MailingCampaignDoctrineRepository.php`
- `jardin-sonore-backend/tests/Functional/Application/Form/OutreachSettingsTypeTest.php`
- `jardin-sonore-backend/tests/Integration/Infrastructure/Mailing/EmailTransportTest.php`
- `jardin-sonore-backend/tests/Integration/Infrastructure/Mailing/MailingBatchDispatchTest.php`
- `jardin-sonore-backend/tests/Integration/Infrastructure/Mailing/MailingExecutionLockTest.php`
- `jardin-sonore-backend/tests/Integration/Infrastructure/Session/SessionNotificationDeliveryTest.php`
- `scripts/check-email-worker-cron.sh`
- `scripts/deploy-backend.sh`
- `scripts/tests/email-worker-cron.test.mjs`

## Préparation de la livraison du 1er décembre 2026

Mise en production explicitement demandée. Relance des tests et contrôles sur le même lot ; préparation du commit, fusion dans main, tag `deploy-dto-email-transport-20261201-01` et push avant livraison. Aucune migration nécessaire ni prévue.

Précontrôle production : table Messenger vide (y compris messages réservés/différés), 972 destinataires de campagne et 2 notifications tous sent. Consommateur async existant, aucun consommateur emails. Bascule prévue : sauvegarder la crontab, préparer une cible ne modifiant aucune ligne existante et ajoutant uniquement le worker emails avec verrou et journal dédiés, suspendre temporairement les tâches du checkout backend et arrêter proprement les workers, déployer, vérifier puis rétablir la crontab cible. Les tâches étrangères au projet restent actives. Les messages ne sont ni supprimés ni transférés.

Contrôles du 1er décembre : 865 tests / 4 595 assertions sans échec, 2 dépréciations et 16 notices connues ; PHPStan, style, conteneur, 170 templates Twig, Compose, syntaxe shell et 13 tests Node valides. Crontab sauvegardée sous `var/releases/deploy-dto-email-transport-20261201-01/` en production ; cible préparée à neuf lignes contre huit auparavant, sans installation à ce stade.

## Livraison réalisée le 1er décembre 2026

Commit `ac62e7a2` (`feat: adopt DTO forms and isolate email delivery`), fusion fast-forward dans main. Main et tag `deploy-dto-email-transport-20261201-01` poussés avant `CPANEL_BACKEND_RUN_MIGRATIONS=0 make deploy-backend`. Préflight des workers accepté. Installation Composer sans modification des dépendances, 86 assets compilés, cache prod reconstruit, signal de renouvellement des workers envoyé. Aucune migration exécutée.

Crontab d’origine sauvegardée sous `/home/riem3079/repositories/jardin-sonore-backend/var/releases/deploy-dto-email-transport-20261201-01/original.cron`, permissions privées. Cible : les huit lignes d’origine plus le seul worker emails. Suspension temporaire des tâches du checkout backend via garde de pause, arrêt gracieux des consommateurs et absence de processus métier avant la copie ; tâches étrangères au projet préservées. Après vérification du code, restauration de la cible. Comparaison indépendante ligne par ligne à la demande de l’utilisateur : 0 ligne manquante, contenu et ordre des huit lignes inchangés, cible exacte, une seule ligne ajoutée. Aucune crontab écrasée depuis une version périmée : comparaison avec l’état attendu avant chaque installation. Les instantanés original/cible/pause sont conservés pour audit ; la garde temporaire n’est plus présente dans les lignes actives.

Les deux consommateurs PHP `async` et `emails` ont été observés après déclenchement du cron, avec verrous distincts ; journal de démarrage emails présent. Vérifications de production : conteneur valide, SMTP dans le handler confirmé (`debug:config mailer message_bus` → false), routage des trois messages d’e-mail vers emails et PDF vers async. Empreintes SHA-256 de la configuration Mailer/Messenger, du distributeur, du DTO et du repository verrouillé identiques au code local tagué.

Site et connexion backend HTTP 200. Relevés SQL agrégés avant et après reprise : aucune entrée Messenger, y compris réservée ou différée ; 972 destinataires de campagne et 2 notifications tous sent, sans variation. Aucun corps de message consulté et aucun envoi réel de recette. Les contrôles lecture seule initiaux ont nécessité un alias SQL non réservé MariaDB et la compatibilité Python 3.6 pour l’outil de crontab ; ces ajustements n’ont modifié aucune donnée métier.

Outil ponctuel de bascule local : `/tmp/jardin-email-release-cron.py` ; journal de déploiement : `/tmp/jardin-email-transport-deploy-20261201.log`. Les tâches de production sont toutes rétablies et la livraison est terminée.
