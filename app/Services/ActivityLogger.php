<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Logger d'activité métier - messages lisibles par des non-développeurs.
 * Écrit dans le canal 'activity' (fichier storage/logs/activity.log)
 */
class ActivityLogger
{
    /**
     * Récupère le logger d'activité de façon sécurisée.
     */
    private function getLogger(): ?LoggerInterface
    {
        try {
            return Log::channel('activity')->getLogger();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Log le début d'une collecte pour une source.
     */
    public function scrapingStarted(string $sourceName, string $collectorType): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info('Collecte démarrée', [
                'action' => 'scraping_started',
                'source' => $sourceName,
                'type_collecteur' => $this->collectorLabel($collectorType),
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log la fin d'une collecte avec résultats.
     */
    public function scrapingCompleted(
        string $sourceName,
        int $created,
        int $updated,
        int $skipped,
        int $errors
    ): void {
        $message = "Collecte terminée : {$created} nouvelle(s), {$updated} mise(s) à jour, {$skipped} doublon(s), {$errors} erreur(s)";
        if ($errors > 0) {
            $message = "Collecte terminée avec erreurs : {$created} nouvelle(s), {$updated} mise(s) à jour, {$skipped} doublon(s), {$errors} erreur(s)";
        } elseif ($created === 0 && $updated === 0 && $skipped === 0) {
            $message = 'Collecte terminée : aucune nouvelle offre trouvée';
        }

        $logger = $this->getLogger();
        if ($logger) {
            $logger->info($message, [
                'action' => 'scraping_completed',
                'source' => $sourceName,
                'nouvelles' => $created,
                'mises_a_jour' => $updated,
                'doublons' => $skipped,
                'erreurs' => $errors,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log qu'aucune offre n'a été trouvée.
     */
    public function scrapingEmpty(string $sourceName): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info('Aucune offre trouvée pour cette source', [
                'action' => 'scraping_empty',
                'source' => $sourceName,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log une erreur de collecte.
     */
    public function scrapingFailed(string $sourceName, string $reason): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->error("Échec de la collecte : {$reason}", [
                'action' => 'scraping_failed',
                'source' => $sourceName,
                'raison' => $reason,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log qu'un collecteur n'est pas configuré.
     */
    public function collectorMissing(string $sourceName, string $collectorKey): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->warning("Collecteur non configuré : '{$collectorKey}' pour la source « {$sourceName} »", [
                'action' => 'collector_missing',
                'source' => $sourceName,
                'cle_collecteur' => $collectorKey,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log le nettoyage des offres expirées.
     */
    public function cleanupExpired(int $count): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Nettoyage : {$count} offre(s) marquée(s) comme expirée(s)", [
                'action' => 'cleanup_expired',
                'nombre' => $count,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log la suppression définitive des offres expirées.
     */
    public function cleanupDeleted(int $count): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Suppression : {$count} offre(s) expirée(s) supprimée(s) de la base", [
                'action' => 'cleanup_deleted',
                'nombre' => $count,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log l'archivage des vieilles offres.
     */
    public function cleanupArchived(int $count, int $months): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Archivage : {$count} offre(s) de plus de {$months} mois archivée(s)", [
                'action' => 'cleanup_archived',
                'nombre' => $count,
                'mois' => $months,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log la déduplication.
     */
    public function cleanupDeduplicated(int $count): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Déduplication : {$count} doublon(s) supprimé(s)", [
                'action' => 'cleanup_deduplicated',
                'nombre' => $count,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log l'expiration des offres arrivées à échéance.
     */
    public function offersExpired(int $count): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Expiration : {$count} offre(s) marquée(s) comme expirée(s)", [
                'action' => 'offers_expired',
                'nombre' => $count,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log le nettoyage des données techniques obsolètes.
     *
     * @param  array<string, int>  $counts
     */
    public function obsoleteDataCleaned(array $counts, bool $dryRun = false): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $total = array_sum($counts);
            $prefix = $dryRun ? 'Simulation de nettoyage' : 'Nettoyage';

            $logger->info("{$prefix} des données techniques : {$total} entrée(s)", [
                'action' => 'obsolete_data_cleaned',
                'simulation' => $dryRun,
                'details' => $counts,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log l'échec d'une tâche planifiée.
     */
    public function schedulerTaskFailed(string $label, string $reason): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->error("Tâche planifiée en échec : {$label}", [
                'action' => 'scheduler_task_failed',
                'tache' => $label,
                'raison' => $reason,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log une alerte de supervision du planificateur.
     *
     * @param  array<string, mixed>  $context
     */
    public function schedulerAlert(string $message, array $context = []): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->warning($message, array_merge([
                'action' => 'scheduler_alert',
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ], $context));
        }
    }

    /**
     * Label lisible pour le type de collecteur.
     */
    private function collectorLabel(string $key): string
    {
        return match ($key) {
            'rss' => 'Flux RSS',
            'api' => 'API REST',
            default => $key,
        };
    }

    /**
     * Log générique d'action admin.
     */
    public function adminAction(string $action, string $details = ''): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info("Action admin : {$action}".($details ? " — {$details}" : ''), [
                'action' => 'admin_action',
                'details' => $details,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log l'activation d'un abonnement.
     */
    public function subscriptionActivated(Subscription $subscription): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info('Abonnement activé', [
                'action' => 'subscription_activated',
                'utilisateur' => $subscription->user?->email,
                'plan' => $subscription->plan?->name,
                'debut' => $subscription->starts_at?->format('d/m/Y H:i'),
                'fin' => $subscription->ends_at?->format('d/m/Y H:i'),
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }

    /**
     * Log l'expiration d'un abonnement et la rétrogradation éventuelle.
     */
    public function subscriptionExpired(Subscription $subscription, ?Plan $fallbackPlan = null): void
    {
        $logger = $this->getLogger();
        if ($logger) {
            $logger->info('Abonnement expiré', [
                'action' => 'subscription_expired',
                'utilisateur' => $subscription->user?->email,
                'plan' => $subscription->plan?->name,
                'plan_retrograde' => $fallbackPlan?->name,
                'horodatage' => now()->format('d/m/Y H:i:s'),
            ]);
        }
    }
}
