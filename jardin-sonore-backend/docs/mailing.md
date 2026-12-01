# Mailing

## Vue macro

Le module de mailing permet de preparer une newsletter dans le backoffice, de definir son audience a partir de l'annuaire, des comptes eligibles du portail et des abonnes libres confirmes, d'envoyer un test, puis de lancer un envoi reel cadence dans le temps.

L'architecture se decoupe en trois couches fonctionnelles :

1. la campagne stocke le contenu, les recommandations et les regles de ciblage ;
2. la resolution d'audience determine quels contacts sont eligibles ;
3. la livraison met en file, cadence et trace chaque envoi recipient par recipient.

Cette separation permet :

- de preparer une campagne sans envoyer immediatement ;
- de mesurer et verifier l'audience avant lancement ;
- de throttler les envois sur une fenetre glissante ;
- de reprendre un envoi sans recalculer toute la campagne ;
- d'isoler les erreurs par destinataire.

## Parcours fonctionnel

### 1. Creation

Une campagne est creee dans le backoffice avec un titre interne.

Etat initial :

- statut `draft` ;
- audience vide ;
- aucune queue d'envoi.

### 2. Edition du contenu

Le contenu comprend notamment :

- sujet d'e-mail ;
- titre public ;
- sous-titre ;
- texte principal ;
- image hero ;
- CTA ;
- recommandations associees.

Le rendu HTML et texte s'appuie directement sur ce contenu.

### 3. Configuration de l'audience

L'audience peut combiner :

- types d'etablissement ;
- secteurs ;
- tags ;
- regions ;
- departements ;
- communes ;
- rayon geographique autour d'un point.

Le point d'origine du rayon peut etre :

- le point maison configure par environnement ;
- une commune de depart ;
- un point personnalise.

### 4. Envoi test

L'envoi test sert a valider :

- le rendu HTML ;
- le rendu texte ;
- le transport SMTP ;
- les liens absolus ;
- le comportement du lien de desinscription.

Il ne peuple pas la table `mailing_delivery_recipient`.

### 5. Mise en file d'une campagne reelle

Quand l'utilisateur confirme l'envoi reel :

1. l'audience est resolue ;
2. la liste des recipients est figee dans `mailing_delivery_recipient` ;
3. chaque ligne est initialement en `pending`.

La campagne part ensuite sur cet instantane, pas sur un recalcul a chaque e-mail.

### 6. Dispatch par vagues

Un cron lance periodiquement la commande de dispatch :

```bash
php bin/console app:mailing:dispatch-pending-campaigns
```

La commande :

1. mesure la capacite disponible dans la fenetre glissante ;
2. reclame un lot limite de recipients `pending` ;
3. les passe en `processing` ;
4. publie un message Messenger par recipient.

### 7. Envoi unitaire par Messenger

Le worker Messenger consomme les messages.

Pour chaque recipient :

1. le consentement courant de l'adresse est relu directement en base, sans utiliser un contact ORM deja charge ;
2. si le contact est absent, inactif, non abonne ou desinscrit, la livraison passe en `cancelled`, sans rendu ni SMTP ;
3. sinon le rendu final est genere, le lien de desinscription personnalise est injecte et l'e-mail est envoye ;
4. le statut passe en `sent` ou `failed`. Une erreur de lecture du consentement reste une erreur reprise par Messenger, pas une annulation reussie.

Les livraisons envoyees et annulees participent a la meme finalisation de campagne : la derniere annulation termine la campagne, une campagne stoppee reste stoppee et une autre livraison en echec conserve l'etat d'echec. L'envoi de test manuel reste distinct.

Ce controle respecte les retraits intervenus apres la mise en file. Un retrait concurrent apres le dernier controle ne peut toutefois pas annuler un message deja accepte par le serveur SMTP.

### 8. Desinscription

Chaque e-mail embarque un token de desinscription.

Le lien appelle :

- `/newsletter/unsubscribe/{token}`

La route renseigne `unsubscribed_at` sur l'adresse concernee, ce qui l'exclut des campagnes futures.

## Regles metier importantes

### Contacts eligibles

La resolution d'audience ne retient que des e-mails :

- actifs ;
- opt-in newsletter ;
- non desinscrits ;
- avec token de desinscription ;
- rattaches a une entree active.

### Personnes et organisations

Une personne peut etre incluse a travers son organisation.

Consequence :

- les filtres d'organisation et de geographie peuvent faire remonter des personnes rattachees ;
- les campagnes ne ciblent pas seulement les e-mails directement portes par des organisations.

### Audience invalide

Certaines combinaisons de filtres geographiques sont refusees, par exemple :

- rayon actif sans point d'origine exploitable ;
- commune de depart sans code INSEE ;
- point personnalise sans latitude/longitude ;
- point maison non configure dans l'environnement.

## Vue technique

### Points d'entree code

- `src/Application/Controller/MailingController.php`
  Porte la creation, l'edition du contenu, l'audience, la preview, l'envoi test et l'envoi reel.
- `src/Application/Controller/NewsletterController.php`
  Porte la route publique de desinscription.
- `templates/mailing/*.html.twig`
  Ecrans backoffice du module.
- `templates/mailing/email/default.html.twig`
- `templates/mailing/email/default.txt.twig`
  Templates d'e-mail.

### Composants et formulaires

- `src/Application/Twig/Component/MailingAudience.php`
  Live component de configuration de l'audience.
- `src/Application/Form/MailingAudienceType.php`
  Formulaire des filtres de ciblage.
- `src/Application/Form/Model/MailingAudienceFormModel.php`
  Conversion formulaire <-> domaine.
- `src/Application/Form/*Mailing*.php`
  Autres formulaires du module.

### Domaine et cas d'usage

- `src/Domain/Model/Mailing/MailingCampaign.php`
  Aggregate principal de campagne.
- `src/Domain/Model/Mailing/NewsletterAudienceFilter.php`
  Valeur metier des regles de ciblage.
- `src/Application/Mailing/SendMailingCampaign.php`
  Fige l'audience et cree la queue d'envoi reel.
- `src/Application/Mailing/SendMailingCampaignTest.php`
  Enfile l'envoi test via Messenger.
- `src/Application/Mailing/UpdateMailingCampaignAudience.php`
  Met a jour les regles de ciblage.

### Infrastructure

- `src/Infrastructure/Mailing/DoctrineNewsletterAudienceResolver.php`
  Traduit `NewsletterAudienceFilter` en requetes SQL Doctrine DBAL et dedoublonne les destinataires par adresse.
- `src/Infrastructure/Mailing/DoctrineNewsletterAudienceOptionsProvider.php`
  Fournit les choix de formulaire pour tags, regions, departements et communes.
- `src/Infrastructure/Mailing/TwigNewsletterRenderer.php`
  Construit les versions HTML et texte et injecte le placeholder de desinscription.
- `src/Infrastructure/Mailing/MailingDeliveryRecipientStore.php`
  Gere la queue d'envoi et les transitions de statuts.
- `src/Infrastructure/Mailer/SymfonyNewsletterMailSender.php`
  Envoi effectif via Symfony Mailer.

### Messenger et livraison

- `src/Application/Mailing/MessageHandler/SendMailingCampaignRecipientMessageHandler.php`
  Envoi reel recipient par recipient.
- `src/Application/Mailing/MessageHandler/SendMailingCampaignTestMessageHandler.php`
  Envoi test.
- `src/Application/Command/DispatchPendingMailingCampaignsCommand.php`
  Ouvre les vagues d'envoi selon la capacite disponible.

Variables de cadence importantes :

- `MAILING_WINDOW_LIMIT`
- `MAILING_WINDOW_MINUTES`
- `MAILING_DISPATCH_BATCH_SIZE`
- `MAILING_HOME_LATITUDE`
- `MAILING_HOME_LONGITUDE`

### Tables et donnees

#### `mailing_campaign`

Contient notamment :

- le contenu de la campagne ;
- le statut global ;
- `audience_filter`, stocke sous forme de structure serialisee Doctrine.

#### `mailing_recommendation`

Porte les recommandations integrees a la newsletter.

#### `mailing_delivery_recipient`

File d'attente technique de l'envoi reel.

Champs importants :

- `campaign_uuid` ;
- `email_address` ;
- `unsubscribe_token` ;
- `status` ;
- `queued_at` ;
- `dispatched_at` ;
- `sent_at` ;
- `failed_at` ;
- `last_error`.

Cette table est la source de verite pour suivre l'execution d'une campagne reelle.

## Statuts

### Statut de campagne

Le module manipule un statut global de campagne pour verrouiller les actions incompatibles avec un envoi deja engage.

### Statut de recipient

Les statuts principaux de `mailing_delivery_recipient` sont :

- `pending` ;
- `processing` ;
- `sent` ;
- `failed` ;
- `cancelled`.

## Commandes et verifications utiles

Exemples :

```bash
php bin/console app:mailing:dispatch-pending-campaigns
php bin/console messenger:consume emails
```

Avant un changement de flux mailing :

- verifier le rendu des templates Twig ;
- verifier l'audience resolue sur une campagne de test ;
- verifier le cycle test -> queue -> dispatch -> envoi unitaire ;
- verifier la route publique de desinscription.

Lecture pratique :

- `pending` : pas encore remis a Messenger ;
- `processing` : pris par une vague ;
- `sent` : succes final ;
- `failed` : echec final pour ce recipient ;
- `cancelled` : recipient annule avant envoi.

## Ciblage geographique

Le ciblage geographique supporte deux familles de filtres :

- des filtres administratifs : region, departement, commune ;
- un filtre de rayon.

Le rayon repose sur des coordonnees.

Sources possibles :

- `MAILING_HOME_LATITUDE` / `MAILING_HOME_LONGITUDE` pour le point favori ;
- les coordonnees de la commune choisie ;
- les coordonnees saisies dans le formulaire.

Sans coordonnees valides, le rayon ne peut pas etre calcule.

## Type d'etablissement `test`

Le type `test` existe pour isoler des destinataires techniques sans polluer les audiences reelles.

Usage recommande :

- cibler `Types d'etablissement = Test mailing` ;
- ajouter si besoin une contrainte geographique ou un tag ;
- ne jamais le melanger a des campagnes de production reelles.

La migration `Version20260630213000` cree 4 organisations de test a Cornimont avec des e-mails invalides :

- `test-cornimont-01@jardinsonore-mailing-test.invalid`
- `test-cornimont-02@jardinsonore-mailing-test.invalid`
- `test-cornimont-03@jardinsonore-mailing-test.invalid`
- `test-cornimont-04@jardinsonore-mailing-test.invalid`

Objectif :

- en local, Mailpit recupere les envois pour verifier le rendu ;
- en production, le SMTP doit produire des retours d'erreur sans toucher de vraies boites.

## Throttling

Le debit d'envoi reel repose sur une fenetre glissante.

Variables :

- `MAILING_WINDOW_LIMIT`
  Nombre maximal d'e-mails que la commande a le droit de dispatcher dans la fenetre.
- `MAILING_WINDOW_MINUTES`
  Duree de la fenetre glissante en minutes.
- `MAILING_DISPATCH_BATCH_SIZE`
  Taille maximale d'une vague publiee dans Messenger a chaque execution.

Exemple prudent pour tests :

```dotenv
MAILING_WINDOW_LIMIT=1
MAILING_WINDOW_MINUTES=60
MAILING_DISPATCH_BATCH_SIZE=1
```

Exemple plus rapide :

```dotenv
MAILING_WINDOW_LIMIT=1
MAILING_WINDOW_MINUTES=1
MAILING_DISPATCH_BATCH_SIZE=1
```

Conseils :

- le cron peut tourner toutes les minutes ;
- si la fenetre est pleine, la commande ne dispatchera rien ;
- pour un debit strictement maitrise, garder `MAILING_DISPATCH_BATCH_SIZE <= MAILING_WINDOW_LIMIT`.

## Variables d'environnement

## Minimum vital

```dotenv
APP_ENV=prod
APP_SECRET=...
DATABASE_URL=...
MAILER_DSN=...
MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
DEFAULT_URI=https://admin.jardinsonore.fr
DEFAULT_CONTACT=contact@jardinsonore.fr
MAILING_FROM_NAME=Jardin Sonore
MAILING_WINDOW_LIMIT=1
MAILING_WINDOW_MINUTES=60
MAILING_DISPATCH_BATCH_SIZE=1
MAILING_HOME_LATITUDE=...
MAILING_HOME_LONGITUDE=...
```

## Role de chaque variable

- `DATABASE_URL`
  Base de donnees application et transport Messenger Doctrine.
- `MAILER_DSN`
  Transport SMTP reel.
- `MESSENGER_TRANSPORT_DSN`
  Transport de queue Messenger.
- `DEFAULT_URI`
  Base absolue utilisee pour les liens comme la desinscription.
- `DEFAULT_CONTACT`
  Contact public utilise par les templates.
- `MAILING_FROM_NAME`
  Nom expediteur visible.
- `MAILING_WINDOW_LIMIT`
  Quota d'e-mails dispatchables sur la fenetre.
- `MAILING_WINDOW_MINUTES`
  Duree de la fenetre glissante.
- `MAILING_DISPATCH_BATCH_SIZE`
  Taille max d'une vague par passage du cron.
- `MAILING_HOME_LATITUDE`
- `MAILING_HOME_LONGITUDE`
  Point par defaut du ciblage geographique.

## Points d'attention

- `DEFAULT_URI` doit etre public et correct ;
- les coordonnees home sont obligatoires pour la carte et le rayon depuis le point favori ;
- `MAILER_DSN` doit correspondre au fournisseur reel ;
- `MESSENGER_TRANSPORT_DSN` doit etre partage entre l'application et le worker.

## Cron et worker

Le mailing reel a besoin de deux mecanismes separes.

### 1. Worker Messenger

Il doit tourner en continu pour consommer les messages d'envoi.

Sans lui :

- le cron peut publier des messages ;
- aucun e-mail ne partira effectivement.

### 2. Cron de dispatch

Commande :

```bash
php bin/console app:mailing:dispatch-pending-campaigns
```

Frequence recommandee :

- toutes les minutes.

Avec `1 mail / 60 minutes`, le cron peut quand meme tourner chaque minute. La commande n'enverra rien tant que la fenetre reste pleine.

## Logs et supervision

Le channel Monolog dedie est `mailing_delivery`.

Fichiers utiles :

- `var/log/*/mailing_delivery.log`
- logs Messenger du worker ;
- logs cron de dispatch.

Evenements a surveiller :

- campagne mise en file ;
- lot reclame ;
- recipient marque `sent` ;
- recipient marque `failed` ;
- campagne terminee ;
- saturation durable de la fenetre ;
- backlog `pending` anormalement long.

## Compatibilite base de donnees

Le module manipule des UUID binaires dans plusieurs tables.

Point important :

- ne pas supposer la disponibilite de fonctions SQL specifiques a MySQL 8 comme `BIN_TO_UUID()` ;
- preferer une lecture binaire brute suivie d'une conversion cote PHP quand le code doit rester compatible MariaDB.

Le correctif de juin 2026 sur `DoctrineNewsletterAudienceOptionsProvider` vient de cette contrainte : la page de ciblage prod cassait parce que MariaDB n'exposait pas `BIN_TO_UUID()`.

## Procedure d'exploitation

### Avant premiere utilisation en prod

1. Verifier les migrations.
2. Verifier les variables d'environnement mailing.
3. Verifier `DEFAULT_URI`.
4. Verifier le worker Messenger.
5. Verifier le cron de dispatch.
6. Verifier le SMTP reel.
7. Ouvrir une campagne de test ciblee sur le type `test`.

### Avant une campagne reelle

1. Previsualiser HTML et texte.
2. Envoyer un test manuel.
3. Verifier l'audience estimee.
4. Verifier le throttling.
5. Verifier que la fenetre de debit est adaptee.
6. Lancer seulement ensuite l'envoi reel.

### Pendant l'envoi

1. Suivre les logs de dispatch.
2. Suivre les logs Messenger.
3. Observer l'evolution des statuts `pending`, `processing`, `sent`, `failed`.

### Apres l'envoi

1. Verifier qu'il ne reste pas de `pending` ou `processing` inattendus.
2. Quantifier les `failed`.
3. Verifier les desinscriptions eventuelles.

## Depannage

### La page audience renvoie 500 en prod mais pas en local

Verifier en priorite :

- compatibilite SQL entre local et prod ;
- variables `MAILING_HOME_LATITUDE` / `MAILING_HOME_LONGITUDE` ;
- disponibilite des coordonnees de communes ;
- logs PHP / Symfony ;
- logs Apache.

Cas reel rencontre le 30 juin 2026 :

- prod en MariaDB ;
- code utilisant `BIN_TO_UUID(uuid)` dans le provider des tags ;
- resultat : 500 sur `/mailing/{uuid}/audience`.

### Le cron tourne mais rien ne part

Verifier :

- worker Messenger actif ;
- `MESSENGER_TRANSPORT_DSN` partage ;
- fenetre de throttling non saturee ;
- recipients toujours en `pending`.

### Les tests partent mais pas les campagnes reelles

Verifier :

- remplissage de `mailing_delivery_recipient` ;
- execution du cron de dispatch ;
- consommation du transport Messenger ;
- statut des recipients en base.

### Le lien de desinscription est faux

Verifier :

- `DEFAULT_URI` ;
- la route publique `/newsletter/unsubscribe/{token}` ;
- l'environnement utilise par le renderer.

## Fichiers clefs

- `src/Application/Controller/MailingController.php`
- `src/Application/Controller/NewsletterController.php`
- `src/Application/Twig/Component/MailingAudience.php`
- `src/Application/Form/MailingAudienceType.php`
- `src/Application/Form/Model/MailingAudienceFormModel.php`
- `src/Application/Command/DispatchPendingMailingCampaignsCommand.php`
- `src/Application/Mailing/SendMailingCampaign.php`
- `src/Application/Mailing/SendMailingCampaignTest.php`
- `src/Application/Mailing/MessageHandler/SendMailingCampaignRecipientMessageHandler.php`
- `src/Application/Mailing/MessageHandler/SendMailingCampaignTestMessageHandler.php`
- `src/Infrastructure/Mailing/DoctrineNewsletterAudienceResolver.php`
- `src/Infrastructure/Mailing/DoctrineNewsletterAudienceOptionsProvider.php`
- `src/Infrastructure/Mailing/MailingDeliveryRecipientStore.php`
- `src/Infrastructure/Mailing/TwigNewsletterRenderer.php`
- `src/Infrastructure/Mailer/SymfonyNewsletterMailSender.php`


## Abonnés libres et inscription publique

Dans l’audience d’une campagne, « Inclure les abonnés libres » est désactivé par défaut. Cette option reste enregistrée dans le filtre, les masques, duplications et extensions. Les abonnés libres confirmés sont ajoutés sans critères de structure, avec déduplication par adresse ; le consentement courant reste revérifié avant SMTP.

Dans Mailing → Abonnés, l’ajout ou la réinscription demande d’attester qu’un accord explicite a déjà été recueilli. Le consentement suit l’adresse e-mail partagée entre ses fiches. Le retrait désinscrit toutes les fiches qui utilisent cette adresse ; une adresse désactivée pour rejet définitif reste bloquée. Les états « Inscription libre », « Annuaire » et « Sans fiche » décrivent les liens et l’origine, indépendamment du consentement.

Une adresse n’est pas remplacée dans E-mails : ajouter l’adresse corrigée avec son propre consentement et retirer l’ancienne séparément. La correction d’un lien de l’annuaire crée un autre contact sans reprendre le consentement de l’ancien. Les dates/origines historiques et les autres liens restent attachés à l’adresse concernée.

Le footer public vérifie ALTCHA dans Next puis appelle Symfony avec le secret BFF côté serveur. Une demande crée ou réutilise le contact sans activer le consentement. Symfony persiste uniquement le SHA-256 du jeton dans `newsletter_subscription_request`, envoie le mail après validation de la transaction et utilise `app.portal.public_base_url` pour le lien. Le GET affiche l’état sans activation ; le bouton effectue le POST explicite. Validité 48 heures, délai entre mails 60 secondes, cinq demandes/minute/IP et trois/heure/adresse ; réponse d’inscription générique.

Un renvoi remplace le jeton précédent. Une confirmation est consommée une seule fois. Tout retrait depuis le backoffice, le portail ou le lien public invalide les demandes en attente ; une nouvelle inscription volontaire reste possible. Les verrous suivent l’ordre contact puis demande pour éviter les courses entre confirmation, renvoi et retrait.

Configuration requise : `PORTAL_API_BASE_URL` et `PORTAL_BFF_SHARED_SECRET` dans le serveur Next, même secret côté Symfony, URL publique du portail et transport Mailer corrects. La migration `Version20261001101645` a été validée en développement/test ; son état en production n'a pas été revérifié le 5 octobre. Les logs applicatifs masquent les jetons. Le lien de confirmation place le jeton dans un fragment ; le clic envoie le jeton dans le corps d'un POST à chemin constant. Contrôler les journaux d'accès de l'hébergeur lors d'une recette de production. ALTCHA conserve son stockage anti-rejeu existant en mémoire, à partager si plusieurs instances Next sont déployées.

Recette locale du 1er octobre : 311 tests backend / 1 706 assertions, 14 tests Node, style/PHPStan/conteneur/Twig/YAML et lint/build réussis. Mailpit et navigateur ont validé footer, confirmation explicite, mobile/clavier, ajout/retrait administrateur et inclusion dans l’audience. Lot livré sous `deploy-newsletter-footer-20261001-01`, puis présentation de la confirmation corrigée sous les tags `deploy-newsletter-confirmation-layout-20261001-01` et `deploy-newsletter-confirmation-layout-20261001-02`. État courant et points ouverts : [ROADMAP.md](../../ROADMAP.md).


## Recommandations : texte lié et historique

Les descriptions du catalogue et de ses copies dans les campagnes acceptent 420 caractères visibles. Le bouton « Lien » s’applique au texte sélectionné et ne conserve que des adresses HTTP(S). Le compteur, la validation des formulaires et les écritures MCP ignorent les balises et les adresses des liens ; le libellé affiché et les retours à la ligne restent comptés. Le collage dans le petit éditeur insère du texte brut pour éviter des mises en forme étrangères. Le rendu des mails filtre le HTML ; la version texte conserve les adresses entre parenthèses.

L’historique affiché provient des utilisations enregistrées, retrouvées par UUID binaire. Aucun rapprochement approximatif ou date déduite n’est ajouté. Le catalogue affiche la date de création et trie par défaut les créations les plus récentes en premier. Les copies de campagne restent indépendantes des modifications du catalogue.

Les images des recommandations et des blocs avec image latérale utilisent un alignement vertical au milieu de leur cellule, par attribut HTML et style inline, pour les logiciels de messagerie. Les blocs latéraux conservent leur empilement sur mobile.


## Transports séparés et premières adoptions Symfony 8.2

Les destinataires de campagne, les tests de campagne et les notifications de séance sont routés vers `emails`. Les générations de PDF restent sur `async`. Le transport `emails` utilise la même connexion Doctrine `default` et la table Messenger existante, avec `queue_name=emails` et `auto_setup=0`. Une nouvelle table ou migration n'est pas nécessaire.

### Quotas, attente et erreurs

- Les notifications restent **hors quota de campagne**. `MAILING_WINDOW_LIMIT`, `MAILING_WINDOW_MINUTES` et `MAILING_DISPATCH_BATCH_SIZE` ne s'appliquent qu'au distributeur des campagnes. Une fenêtre pleine ne bloque pas leur mise en file et elles ne consomment pas cette fenêtre.
- Aucun rate limiter global n'est appliqué au transport `emails`. Les délais de retry concernent uniquement les messages qui échouent : 3 retries, délai initial 1 seconde, multiplicateur 2 et jitter 10 %, comme les paramètres Symfony précédents.
- Après 5 échecs consécutifs, chaque worker e-mails suspend ses lectures pendant 1 seconde, puis jusqu'à 60 secondes par doublement ; un succès remet le compteur à zéro. Cette pause peut aussi retarder les notifications en cas de panne du service SMTP partagé. Elle ne bloque pas le worker PDF.
- `failed` reste le transport d'échec commun. Il se consulte et se relance manuellement ; aucun worker normal ne doit consommer `failed` ou utiliser `--all`.
- Les confirmations d'inscription, invitations et autres e-mails actuellement synchrones le restent. `mailer.message_bus=false` évite une deuxième mise en file après le handler métier : celui-ci enregistre le succès seulement après le retour SMTP. Une acceptation SMTP suivie d'un échec d'enregistrement reste une incertitude métier, pas une promesse de livraison exactement une fois.

### Lots et transactions

Une vague d'une campagne est revendiquée puis insérée dans Messenger dans une transaction commune via `BatchDispatcher`. Un échec de préparation, d'insertion ou après écriture du lot annule la vague : les destinataires redeviennent disponibles et les messages ne restent pas en file. Une vague validée précédemment reste conservée. Les journaux et compteurs de distribution ne sont mis à jour qu'après le succès de cette opération.

L'atomicité dépend de la connexion Doctrine commune entre le transport e-mails et la file métier. Réexaminer ce contrat avant tout changement de connexion ou de broker. Les limites existantes ne sont pas augmentées : avec une vague d'un destinataire, aucun gain SQL n'est attendu ; un lot de trois destinataires est vérifié avec une seule insertion Messenger dans les tests sur Doctrine réel.

### Workers locaux

Compose déclare `messenger-worker` pour `async` et `messenger-email-worker` pour `emails`. Le nouveau service n'est pas lancé automatiquement par les vérifications du lot. À la bascule locale, recréer ces services pour charger les commandes séparées ; un ancien conteneur démarré avec `--all` ne doit pas rester consommateur normal.

### Bascule en production

Inspection du 30 novembre : la production possède un cron `messenger:consume async`, protégé par `/tmp/jardin-sonore-messenger.lock`, avec une durée de 240 secondes. Un cron distinct est nécessaire pour `emails` ; les transports partagent les classes métier existantes et les anciens messages de la file `async` peuvent donc finir normalement sur le worker historique.

Avant livraison, sauvegarder la crontab puis ajouter le consommateur dédié ci-dessous en conservant le consommateur `async` et les autres tâches. Coordonner l'ajout avec le déploiement : le code ancien ne connaît pas encore le transport `emails` et cette commande peut échouer jusqu'au chargement de la nouvelle configuration. Ne pas laisser ce court état transitoire sans terminer ou annuler la livraison.

```cron
* * * * * flock -n /tmp/jardin-sonore-email-messenger.lock sh -lc 'cd /home/riem3079/repositories/jardin-sonore-backend && /opt/alt/php85/usr/bin/php bin/console messenger:consume emails --env=prod --time-limit=240 --memory-limit=256M' >> /home/riem3079/logs/jardin-sonore-email-messenger.log 2>&1
```

Le déploiement backend contrôle maintenant la présence de consommateurs `async` et `emails` avec des verrous distincts **avant toute copie des fichiers**. Il refuse un consommateur `--all` ou une crontab ne contenant que l'ancien worker. Ce contrôle est un prérequis de configuration, pas une preuve que le cron s'exécute : après livraison, vérifier aussi le démarrage réel du worker et ses logs.

Après installation : vérifier `debug:messenger`, `messenger:stats async emails failed`, le démarrage des deux consommateurs et l'absence de boucle d'erreur. Le script de déploiement envoie le signal de renouvellement aux workers après reconstruction du cache. Les messages déjà présents dans `async` et `failed` ne doivent être ni supprimés ni réécrits en masse. Une reprise `messenger:failed:retry <id> --force` traite le message immédiatement en conservant son origine, y compris `async` pour les anciens messages. L’option `--redispatch` le remet au contraire sur son routage actuel : un ancien e-mail provenant de `async` rejoint donc `emails`. Les deux modes sont couverts par des tests utilisant la vraie commande Symfony ; choisir explicitement le mode et inspecter les identifiants concernés avant une reprise réelle.

Pour un retour arrière, arrêter la production de nouveaux messages, laisser finir les traitements en cours et conserver la définition/consommation de `emails` jusqu'à épuisement réel de sa file. `messenger:stats` ne suffit pas : les messages réservés et les retries différés peuvent être absents du compteur affiché. Vérifier sans lire les corps :

```sql
SELECT COUNT(*) AS remaining_email_messages
FROM messenger_messages
WHERE queue_name = 'emails';
```

Attendre zéro après arrêt des producteurs et fin des traitements en cours. Ne pas rétablir brutalement un code ignorant `emails` alors qu'elle contient encore des messages ; préparer la compatibilité des transports ou vider la file par consommation normale avant ce retour. Aucun transfert SQL automatique entre files n'est prévu.
