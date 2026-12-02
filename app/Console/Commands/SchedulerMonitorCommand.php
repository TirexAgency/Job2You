<?php

namespace App\Console\Commands;

use App\Services\ActivityLogger;
use App\Services\Scheduler\SchedulerMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scheduler:monitor {--json : Afficher le rapport au format JSON} {--max-failed=10 : Nombre maximal de jobs échoués sur 24 h} {--max-pending=100 : Nombre maximal de jobs en attente}')]
#[Description('Contrôle l’exécution des tâches planifiées et l’état des files d’attente')]
class SchedulerMonitorCommand extends Command
{
    /**
     * Exécute le contrôle de supervision.
     */
    public function handle(SchedulerMonitor $monitor, ActivityLogger $activityLogger): int
    {
        $status = $monitor->status();
        $queue = $monitor->queueSummary();
        $maxFailed = max((int) $this->option('max-failed'), 0);
        $maxPending = max((int) $this->option('max-pending'), 0);

        $critical = $monitor->hasCriticalIssue($status)
            || $queue['failed_jobs_24h'] > $maxFailed
            || $queue['pending_jobs'] > $maxPending;

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'healthy' => ! $critical,
                'tasks' => $status,
                'queue' => $queue,
                'thresholds' => [
                    'max_failed_jobs_24h' => $maxFailed,
                    'max_pending_jobs' => $maxPending,
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->renderReport($status, $queue, $maxFailed, $maxPending);
        }

        $this->alertOperators($status, $queue, $maxFailed, $maxPending, $activityLogger);

        $monitor->recordMonitorHeartbeat();

        return $critical ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<int, array<string, mixed>>  $status
     * @param  array{failed_jobs_24h: int, pending_jobs: int}  $queue
     */
    private function renderReport(array $status, array $queue, int $maxFailed, int $maxPending): void
    {
        $this->table(
            ['Tâche', 'État', 'Dernière réussite', 'Fréquence max', 'Échecs'],
            collect($status)->map(fn (array $task): array => [
                $task['label'],
                $task['state_label'],
                $task['last_success_at']?->format('d/m/Y H:i') ?? '—',
                $this->formatDuration((int) $task['max_age_minutes']),
                $task['failures'],
            ])->all(),
        );

        $this->newLine();
        $this->line("Jobs échoués sur 24 h : {$queue['failed_jobs_24h']} (seuil {$maxFailed})");
        $this->line("Jobs en attente : {$queue['pending_jobs']} (seuil {$maxPending})");
    }

    /**
     * @param  array<int, array<string, mixed>>  $status
     * @param  array{failed_jobs_24h: int, pending_jobs: int}  $queue
     */
    private function alertOperators(
        array $status,
        array $queue,
        int $maxFailed,
        int $maxPending,
        ActivityLogger $activityLogger,
    ): void {
        foreach ($status as $task) {
            if (! in_array($task['state'], ['late', 'failed'], true)) {
                continue;
            }

            $activityLogger->schedulerAlert(
                "Tâche planifiée {$task['state_label']} : {$task['label']}",
                [
                    'tache' => $task['task'],
                    'etat' => $task['state'],
                    'derniere_reussite' => $task['last_success_at']?->toIso8601String(),
                    'derniere_erreur' => $task['last_error'],
                ],
            );
        }

        if ($queue['failed_jobs_24h'] > $maxFailed) {
            $activityLogger->schedulerAlert('Trop de jobs en échec sur les dernières 24 heures', [
                'jobs_echoues' => $queue['failed_jobs_24h'],
                'seuil' => $maxFailed,
            ]);
        }

        if ($queue['pending_jobs'] > $maxPending) {
            $activityLogger->schedulerAlert('File d’attente encombrée', [
                'jobs_en_attente' => $queue['pending_jobs'],
                'seuil' => $maxPending,
            ]);
        }
    }

    private function formatDuration(int $minutes): string
    {
        if ($minutes >= 1440) {
            return intdiv($minutes, 1440).' j';
        }

        if ($minutes >= 60) {
            return intdiv($minutes, 60).' h';
        }

        return $minutes.' min';
    }
}
