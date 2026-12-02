<?php

namespace App\Jobs;

use App\Services\ActivityLogger;
use App\Services\Maintenance\ObsoleteDataCleaner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Nettoie les données techniques obsolètes sans toucher aux données métier.
 */
class CleanupObsoleteDataJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 120;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(
        public int $retentionDays = 30,
        public bool $dryRun = false,
    ) {
        $this->onQueue('default');
    }

    /**
     * Exécute le nettoyage et retourne les compteurs par cible.
     *
     * @return array<string, int>
     */
    public function handle(ObsoleteDataCleaner $cleaner, ActivityLogger $activityLogger): array
    {
        $stats = $cleaner->clean($this->retentionDays, $this->dryRun);

        $activityLogger->obsoleteDataCleaned($stats, $this->dryRun);

        Log::info('CleanupObsoleteDataJob: Terminé', [
            'dry_run' => $this->dryRun,
            'retention_days' => $this->retentionDays,
            'stats' => $stats,
        ]);

        return $stats;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('CleanupObsoleteDataJob: Échec définitif', [
            'error' => $exception?->getMessage(),
        ]);
    }

    public function uniqueId(): string
    {
        return 'cleanup-obsolete-data-'.$this->retentionDays.'-'.($this->dryRun ? 'dry' : 'live');
    }

    /**
     * @return array<int, string>
     */
    public function tags(): array
    {
        return ['maintenance', 'cleanup'];
    }
}
