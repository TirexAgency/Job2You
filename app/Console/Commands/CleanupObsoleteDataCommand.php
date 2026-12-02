<?php

namespace App\Console\Commands;

use App\Jobs\CleanupObsoleteDataJob;
use App\Services\ActivityLogger;
use App\Services\Maintenance\ObsoleteDataCleaner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('data:cleanup {--days=30 : Rétention en jours pour les jobs échoués, lots et jetons} {--dry-run : Simuler le nettoyage sans supprimer de données}')]
#[Description('Nettoie les données techniques obsolètes (jobs échoués, sessions, cache, jetons) sans toucher aux données métier')]
class CleanupObsoleteDataCommand extends Command
{
    /**
     * Exécute le nettoyage des données techniques.
     */
    public function handle(
        ObsoleteDataCleaner $cleaner,
        ActivityLogger $activityLogger,
    ): int {
        $retentionDays = max((int) $this->option('days'), 1);
        $dryRun = (bool) $this->option('dry-run');

        $job = new CleanupObsoleteDataJob($retentionDays, $dryRun);
        $stats = $job->handle($cleaner, $activityLogger);

        $this->newLine();
        $this->table(
            ['Données cibles', 'Entrées'],
            collect($stats)
                ->map(fn (int $count, string $target): array => [
                    ObsoleteDataCleaner::TARGETS[$target] ?? $target,
                    $count,
                ])
                ->values()
                ->all(),
        );

        $action = $dryRun ? 'Simulation terminée' : 'Nettoyage terminé';
        $this->info("{$action} : ".array_sum($stats).' entrée(s) concernée(s).');

        return self::SUCCESS;
    }
}
