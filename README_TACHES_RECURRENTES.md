# Job2You — Tâches récurrentes (S9)

Ce document décrit toutes les tâches planifiées de Job2You : leur rôle, leur fréquence, les jobs associés, le monitoring et les commandes d’exploitation.

La planification est définie dans [`routes/console.php`](routes/console.php). Toutes les heures sont exprimées en **UTC**, fuseau horaire de l’application.

---

## 1. Vue d’ensemble

| # | Commande planifiée | Nom interne | Fréquence | Rôle | File / job |
|---|---|---|---|---|---|
| 1 | `scraping:run --all` | `scrape-all-sources` | Toutes les 2 h | Collecte les offres des sources actives | Queue `scraping` → `ScrapeAllSourcesJob` → `ScrapeSourceJob` |
| 2 | `offers:expire` | `expire-offers` | Tous les jours à 02:00 | Marque les offres dont la date de fin est dépassée comme expirées | `ExpireOffersJob` |
| 3 | `scraping:cleanup --archive=6 --deduplicate` | `scraping-cleanup` | Tous les jours à 03:00 | Archive les offres de plus de 6 mois et déduplique par fingerprint | `ScrapingService` |
| 4 | `matches:compute` | `compute-matches` | Tous les jours à 04:00 | Recalcule les matchings candidat ↔ offre | `MatchingService` |
| 5 | `sms:reset-quotas` | `sms-reset-quotas` | Tous les jours à 00:05 | Réinitialise les quotas SMS mensuels des abonnements payants | `SmsQuotaService` |
| 6 | `subscriptions:expire` | `subscriptions-expire` | Tous les jours à 00:10 | Détecte les abonnements échus et rétrograde vers la formule gratuite | `ExpireSubscriptionsJob` |
| 7 | `data:cleanup` | `data-cleanup` | Tous les jours à 04:30 | Nettoie les données techniques obsolètes sans toucher aux données métier | `CleanupObsoleteDataJob` |
| 8 | `scheduler:monitor` | `scheduler-monitor` | Toutes les 15 min | Contrôle les tâches, les files d’attente et les seuils d’alerte | `SchedulerMonitor` |

---

## 2. Déroulement d’une collecte

La collecte est asynchrone :

1. `scraping:run --all` dispatche `ScrapeAllSourcesJob` sur la file `scraping`.
2. `ScrapeAllSourcesJob` dispatche un `ScrapeSourceJob` par source active.
3. Chaque nouvelle offre persistée dispatche un `MatchNewOfferJob` sur la file `matching`.
4. Si le score dépasse le seuil d’alerte et que le candidat a activé les alertes SMS, `SmsAlertService` dispatche un `SendSmsJob` sur la file `sms`.

En production, un worker doit donc tourner pour les files `scraping`, `matching`, `sms` et `default`.

---

## 3. Détail des tâches

### 3.1 Collecte périodique des offres

- **Commande** : `php artisan scraping:run --all`
- **Fréquence** : toutes les 2 heures
- **Nom planifié** : `scrape-all-sources`
- **Queue** : `scraping`
- **Rôle** : récupérer les offres des sources actives, les normaliser, les dédupliquer et les enregistrer.
- **Effets associés** : création des matchings pour les nouvelles offres et envoi automatique des alertes SMS si les conditions sont remplies.
- **Protection** : `withoutOverlapping(20)` et `onOneServer()`.

### 3.2 Expiration des offres

- **Commande** : `php artisan offers:expire`
- **Fréquence** : tous les jours à 02:00
- **Nom planifié** : `expire-offers`
- **Job** : `App\Jobs\ExpireOffersJob`
- **Rôle** : passer au statut `expired` les offres `active` dont `expires_at` est dépassé.
- **Protection** : `withoutOverlapping(30)` et `onOneServer()`.

### 3.3 Nettoyage des offres

- **Commande** : `php artisan scraping:cleanup --archive=6 --deduplicate`
- **Fréquence** : tous les jours à 03:00
- **Nom planifié** : `scraping-cleanup`
- **Rôle** :
  - archiver les offres publiées depuis plus de 6 mois ;
  - supprimer les doublons détectés par fingerprint en conservant une occurrence.
- **Politique de données** : les offres expirées ne sont plus supprimées automatiquement. La suppression définitive reste une action manuelle.
- **Protection** : `withoutOverlapping(60)` et `onOneServer()`.

### 3.4 Recalcul des matchings

- **Commande** : `php artisan matches:compute`
- **Fréquence** : tous les jours à 04:00
- **Nom planifié** : `compute-matches`
- **Service** : `App\Services\MatchingService`
- **Rôle** : recalculer les scores pour chaque profil candidat contre les offres actives et mettre à jour la table `matches`.
- **Protection** : `withoutOverlapping(120)` et `onOneServer()`.

### 3.5 Réinitialisation des quotas SMS

- **Commande** : `php artisan sms:reset-quotas`
- **Fréquence** : tous les jours à 00:05
- **Nom planifié** : `sms-reset-quotas`
- **Service** : `App\Services\Sms\SmsQuotaService`
- **Rôle** : réinitialiser le quota SMS des abonnements payants dont le cycle mensuel est terminé.
- **Protection** : `withoutOverlapping()` et `onOneServer()`.

### 3.6 Expiration des abonnements

- **Commande** : `php artisan subscriptions:expire`
- **Fréquence** : tous les jours à 00:10
- **Nom planifié** : `subscriptions-expire`
- **Job** : `App\Jobs\ExpireSubscriptionsJob`
- **Rôle** :
  - passer les abonnements actifs échus au statut `inactive` ;
  - rétrograder l’utilisateur vers la formule gratuite s’il n’a plus d’abonnement actif ;
  - envoyer la notification d’expiration.
- **Protection** : `withoutOverlapping()` et `onOneServer()`.

### 3.7 Nettoyage des données techniques

- **Commande** : `php artisan data:cleanup`
- **Fréquence** : tous les jours à 04:30
- **Nom planifié** : `data-cleanup`
- **Job** : `App\Jobs\CleanupObsoleteDataJob`
- **Service** : `App\Services\Maintenance\ObsoleteDataCleaner`
- **Rôle** : supprimer uniquement les données techniques obsolètes :
  - `failed_jobs` ;
  - `job_batches` terminés ;
  - `sessions` expirées ;
  - `password_reset_tokens` anciens ;
  - `cache` expiré ;
  - `cache_locks` expirés.
- **Données métier** : offres, utilisateurs, abonnements, paiements, SMS et matchings ne sont jamais ciblés.
- **Options** :
  - `--days=30` : durée de rétention pour les jobs échoués, lots et jetons ;
  - `--dry-run` : simule le nettoyage sans supprimer de données.
- **Protection** : `withoutOverlapping(60)` et `onOneServer()`.

Exemple de simulation :

```bash
php artisan data:cleanup --days=30 --dry-run
```

### 3.8 Supervision du planificateur

- **Commande** : `php artisan scheduler:monitor`
- **Fréquence** : toutes les 15 minutes
- **Nom planifié** : `scheduler-monitor`
- **Rôle** :
  - vérifier la dernière réussite de chaque tâche ;
  - détecter les tâches `late` ou `failed` ;
  - compter les jobs échoués sur 24 h et les jobs en attente ;
  - écrire des alertes dans le journal d’activité ;
  - enregistrer son propre heartbeat.
- **Options** :
  - `--json` : rapport JSON ;
  - `--max-failed=10` : seuil de jobs échoués sur 24 h ;
  - `--max-pending=100` : seuil de jobs en attente.
- **Code de sortie** : `1` si une anomalie est détectée, sinon `0`.
- **Protection** : `withoutOverlapping(10)` et `onOneServer()`.

Exemples :

```bash
php artisan scheduler:monitor
php artisan scheduler:monitor --json
php artisan scheduler:monitor --max-failed=20 --max-pending=50
```

---

## 4. Monitoring et états

Chaque tâche enregistre un heartbeat dans le cache après son exécution. Ces informations sont visibles :

- dans le terminal avec `scheduler:monitor` ;
- dans l’administration, sur la page **`/admin/logs`**, section **« Tâches planifiées »** ;
- dans les logs d’activité pour les alertes et les échecs.

Les états possibles sont :

| État | Signification |
|---|---|
| `ok` | Dernière exécution réussie et récente |
| `late` | Dernière réussite trop ancienne |
| `failed` | Dernier échec plus récent que la dernière réussite |
| `never` | Tâche jamais exécutée |

Délais maximaux avant de considérer une tâche en retard :

| Tâche | Délai maximal |
|---|---|
| `scrape-all-sources` | 150 minutes |
| `expire-offers` | 1500 minutes |
| `scraping-cleanup` | 1500 minutes |
| `compute-matches` | 1500 minutes |
| `sms-reset-quotas` | 1500 minutes |
| `subscriptions-expire` | 1500 minutes |
| `data-cleanup` | 1500 minutes |
| `scheduler-monitor` | 30 minutes |

Les heartbeats sont conservés 30 jours dans le cache.

---

## 5. Exécution manuelle

### 5.1 Lister les tâches

```bash
php artisan schedule:list
```

### 5.2 Lancer une tâche planifiée complète

Utiliser `schedule:test` pour exécuter la tâche avec son nom planifié. Cette méthode déclenche aussi les callbacks de succès/échec et met à jour le monitoring.

```bash
php artisan schedule:test --name="scraping:run --all"
php artisan schedule:test --name="offers:expire"
php artisan schedule:test --name="scraping:cleanup --archive=6 --deduplicate"
php artisan schedule:test --name="matches:compute"
php artisan schedule:test --name="sms:reset-quotas"
php artisan schedule:test --name="subscriptions:expire"
php artisan schedule:test --name="data:cleanup"
php artisan schedule:test --name="scheduler:monitor"
```

### 5.3 Lancer la commande seule

Les commandes suivantes exécutent la logique métier, mais ne déclenchent pas les callbacks de planification ni les heartbeats :

```bash
php artisan scraping:run --all
php artisan offers:expire
php artisan scraping:cleanup --archive=6 --deduplicate
php artisan matches:compute
php artisan sms:reset-quotas
php artisan subscriptions:expire
php artisan data:cleanup
php artisan scheduler:monitor
```

---

## 6. Exploitation en production

### 6.1 Cron du planificateur

Ajouter une entrée cron qui exécute le planificateur chaque minute :

```cron
* * * * * cd /chemin/vers/job2you && php artisan schedule:run >> /dev/null 2>&1
```

### 6.2 Workers de queue

Les tâches asynchrones nécessitent des workers :

```bash
php artisan queue:work --queue=scraping,matching,sms,default --tries=3
```

En production, superviser les workers avec un gestionnaire de processus (Supervisor, systemd, Horizon si installé).

### 6.3 Cache partagé

Les protections `onOneServer()` et `withoutOverlapping()` reposent sur le cache. En cas de déploiement multi-serveurs, utiliser un cache partagé (Redis ou base de données), et non un cache local par serveur.

---

## 7. Fichiers concernés

| Élément | Emplacement |
|---|---|
| Planification | `routes/console.php` |
| Monitoring | `app/Services/Scheduler/SchedulerMonitor.php` |
| Commande de supervision | `app/Console/Commands/SchedulerMonitorCommand.php` |
| Nettoyage technique | `app/Services/Maintenance/ObsoleteDataCleaner.php` |
| Commande de nettoyage | `app/Console/Commands/CleanupObsoleteDataCommand.php` |
| Expiration des offres | `app/Jobs/ExpireOffersJob.php`, `app/Console/Commands/ExpireOffersCommand.php` |
| Expiration des abonnements | `app/Jobs/ExpireSubscriptionsJob.php`, `app/Console/Commands/ExpireSubscriptionsCommand.php` |
| Nettoyage des données | `app/Jobs/CleanupObsoleteDataJob.php` |
| Journal d’activité | `app/Services/ActivityLogger.php` |
| Écran de supervision | `resources/views/admin/logs/index.blade.php` |

---

## 8. Tests

Les tests couvrent l’enregistrement des tâches, les fréquences, le monitoring, les seuils de file d’attente, l’expiration des offres et le nettoyage techniques :

```bash
php artisan test --compact tests/Feature/Scheduler
php artisan test --compact tests/Feature/Maintenance
```

Suite complète :

```bash
php artisan test --compact
```
