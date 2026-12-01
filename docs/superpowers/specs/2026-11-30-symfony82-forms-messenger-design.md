# Premières adoptions Symfony 8.2 : formulaire DTO et Messenger

## Intention

Utiliser les nouveautés 8.2 déjà installées pour réduire la répétition d'un formulaire et fiabiliser/optimiser la distribution des vagues de mailing. Aucun changement de contenu envoyé, d'audience ou de quotas.

## Formulaire DTO

Déclarer `AsFormType` sur `OutreachSettingsFormModel`, et `FormField` sur `weeks`, sans type explicite pour utiliser la déduction depuis `int`. Déplacer options de champ et domaine de traduction sur le DTO applicatif. Conserver `OutreachSettingsType` comme petit enfant du type DTO : il porte le bouton `save` et préserve le préfixe HTML `outreach_settings`. Garder valeur initiale 6, bornes de validation 0–520, CSRF, traductions et rendu Twig existants.

Approches : suppression complète du FormType avec bouton Twig et nom de formulaire explicite (moins de classes, plus de changements HTML), ou héritage du type DTO avec adaptateur conservé (diff plus petit, contrat existant préservé). Recommandation : seconde approche pour ce premier essai. Aucun fichier à supprimer.

## Vagues Messenger

Le transport courant est Doctrine sur la connexion `default`. La file métier revendique les destinataires et les marque en traitement avant leur envoi vers Messenger. Relire et verrouiller la campagne, puis entourer transition conditionnelle de campagne, revendication et `BatchDispatcher` d'une transaction commune via `MailingCampaignDeliveryTransactionInterface` existante. Envoyer un lot par vague et campagne. Comptabiliser et journaliser la vague après l'envoi réussi. Si la préparation ou l'écriture du lot échoue, restaurer les états et les messages par rollback. Les autres campagnes déjà validées restent conservées.

Conserver verrou global de distribution, quotas/fenêtre, taille maximale de vague, états permis et identité de chaque message. Pas de hausse du débit ni de la taille des lots. Le gain SQL est nul pour une vague d'un seul destinataire ; mesurer un lot multi-destinataires dans un test d'intégration sur le transport Doctrine réel. Cette atomicité repose sur la connexion commune : réexaminer ce choix avant un changement de transport ou de connexion.

Approches : simple remplacement de la boucle par BatchDispatcher (insuffisant pour éviter des revendications sans message), ou transaction commune et BatchDispatcher. Recommandation : transaction commune.

## Transport Messenger dédié aux e-mails — proposition après échange

Séparer les messages métier d'envoi (destinataires de campagne, tests de campagne, notifications de séance) dans un transport `emails`, avec une queue Doctrine `emails` sur la même connexion `default`. Conserver la génération des PDF sur `async`. Chaque transport possède ses paramètres de reprise et de pause. Prévoir un worker consacré à `emails` et un worker consacré à `async` : une limite de débit Messenger peut bloquer tout un worker, donc un worker unique consommant les deux files ne suffit pas à garantir l'isolation.

Configurer sur `emails` une cooldown_strategy après 5 échecs consécutifs : délai initial 1 000 ms, multiplicateur 2, plafond 60 000 ms. Les PDF restent consommables par leur propre worker pendant une panne SMTP. Les retries ont leur propre délai, distinct du délai de mise en attente volontaire et de la limite de débit. Conserver les quotas métier du mailing dans ce lot. Les notifications restent hors quota de campagne : elles ne consomment pas la fenêtre MAILING_WINDOW et une fenêtre pleine ne bloque pas leur distribution. Aucun rate_limiter global sur le transport emails, car il limiterait aussi les notifications. La pause sur panne SMTP est distincte du quota et peut affecter les deux types partageant emails.

Router les messages métier existants pour conserver le suivi du destinataire jusqu'à l'acceptation SMTP et l'enregistrement de l'état. Ne pas ajouter dans ce lot un second passage asynchrone global via `SendEmailMessage`, qui ferait terminer le handler métier avant l'envoi réel. Les autres e-mails actuellement synchrones (confirmation newsletter, accès portail, etc.) demandent une décision séparée avant d'être placés en file. En cas de généralisation future, séparer les campagnes des e-mails transactionnels prioritaires pour qu'une vague marketing ne retarde pas une réinitialisation de mot de passe.

Exploitation : adapter Compose et les consommateurs de production après inspection de leur lancement réel. Préserver les messages déjà présents dans `async` : ils doivent être consommés avec leurs anciens handlers jusqu'à épuisement, sans réécriture ou suppression en masse. Vérifier le rôle du transport d'échec et la reprise depuis les deux files. Aucune nouvelle table n'est attendue avec Doctrine : queues distinguées par `queue_name` dans la table Messenger existante. Confirmer le schéma et les options avant livraison.

Approches discutées : pause de la file partagée (simple, mais retarde aussi PDF et notifications), ou file e-mails et workers dédiés (réglages indépendants et exploitation à adapter). La seconde est proposée à la suite de la suggestion de l'utilisateur ; son cadrage remplace la question précédente sur la pause partagée.

## Vérification

Formulaire : tester DTO direct, déduction du champ entier, soumission des bornes et erreurs, nom HTML, bouton et traduction via le FormType conservé. Messenger : tester les quotas et les campagnes arrêtées, l'absence de doublon sur deux distributions, l'échec de préparation et l'échec du transport sans destinataire abandonné en traitement. Avec transport Doctrine réel, vérifier plusieurs messages dans une insertion groupée et le rollback lors d'un échec après écriture du lot. Vérifier le routage e-mails/PDF et les deux workers, la consommation des anciens messages, le branchement de la stratégie et sa réaction aux échecs/succès avec une horloge simulée, sans attendre réellement.

Suite backend, PHPStan, style, conteneur, Twig et cache/assets. Aucun envoi SMTP réel, aucune migration prévue. Ce lot sera préparé localement ; commit et livraison selon demande explicite ultérieure.
