<?php

use App\Services\Scheduler\SchedulerMonitor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Planification des tâches récurrentes (CRON).
 * Exécute: php artisan schedule:run (via cron système toutes les minutes),
 * ou php artisan schedule:work en développement.
 *
 * La collecte, le matching et les SMS sont asynchrones : un worker doit
 * tourner en production pour traiter les queues scraping, matching et sms.
 */
$markSuccess = static fn (string $task): Closure => static function () use ($task): void {
    app(SchedulerMonitor::class)->recordSuccess($task);
};

$markFailure = static fn (string $task): Closure => static function () use ($task): void {
    app(SchedulerMonitor::class)->recordFailure($task);
};

// Collecte périodique des offres : dispatche ScrapeAllSourcesJob sur la queue "scraping".
Schedule::command('scraping:run --all')
    ->name('scrape-all-sources')
    ->everyTwoHours()
    ->withoutOverlapping(20)
    ->onOneServer()
    ->onSuccess($markSuccess('scrape-all-sources'))
    ->onFailure($markFailure('scrape-all-sources'));

// Expiration des offres dont la date de fin est dépassée.
Schedule::command('offers:expire')
    ->name('expire-offers')
    ->dailyAt('02:00')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->onSuccess($markSuccess('expire-offers'))
    ->onFailure($markFailure('expire-offers'));

// Archivage et déduplication des offres. Les offres expirées sont conservées
// pour l'historique ; la suppression reste une action manuelle.
Schedule::command('scraping:cleanup --archive=6 --deduplicate')
    ->name('scraping-cleanup')
    ->dailyAt('03:00')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->onSuccess($markSuccess('scraping-cleanup'))
    ->onFailure($markFailure('scraping-cleanup'));

// Recalcul quotidien des matchings après la collecte.
Schedule::command('matches:compute')
    ->name('compute-matches')
    ->dailyAt('04:00')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->onSuccess($markSuccess('compute-matches'))
    ->onFailure($markFailure('compute-matches'));

// Réinitialisation mensuelle des quotas SMS des formules payantes.
Schedule::command('sms:reset-quotas')
    ->name('sms-reset-quotas')
    ->dailyAt('00:05')
    ->withoutOverlapping()
    ->onOneServer()
    ->onSuccess($markSuccess('sms-reset-quotas'))
    ->onFailure($markFailure('sms-reset-quotas'));

// Détection quotidienne des abonnements arrivés à échéance.
Schedule::command('subscriptions:expire')
    ->name('subscriptions-expire')
    ->dailyAt('00:10')
    ->withoutOverlapping()
    ->onOneServer()
    ->onSuccess($markSuccess('subscriptions-expire'))
    ->onFailure($markFailure('subscriptions-expire'));

// Nettoyage des données techniques obsolètes, sans toucher aux données métier.
Schedule::command('data:cleanup')
    ->name('data-cleanup')
    ->dailyAt('04:30')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->onSuccess($markSuccess('data-cleanup'))
    ->onFailure($markFailure('data-cleanup'));

// Surveillance des tâches et des files d'attente. La commande enregistre
// elle-même son battement de cœur : une anomalie détectée ne doit pas être
// confondue avec un échec du monitoring.
Schedule::command('scheduler:monitor')
    ->name('scheduler-monitor')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
