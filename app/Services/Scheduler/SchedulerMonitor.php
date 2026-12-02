<?php

namespace App\Services\Scheduler;

use App\Services\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Suit l'exécution des tâches planifiées et expose leur état de santé.
 *
 * Chaque tâche enregistre un battement de cœur dans le cache après son
 * exécution. Le monitoring compare ensuite la dernière réussite à la
 * fréquence attendue pour détecter une tâche qui ne tourne plus.
 */
class SchedulerMonitor
{
    /**
     * Tâches suivies et délai maximal attendu entre deux exécutions.
     *
     * @var array<string, array{label: string, max_age_minutes: int}>
     */
    public const TASKS = [
        'scrape-all-sources' => [
            'label' => 'Collecte des offres',
            'max_age_minutes' => 150,
        ],
        'expire-offers' => [
            'label' => 'Expiration des offres',
            'max_age_minutes' => 1500,
        ],
        'scraping-cleanup' => [
            'label' => 'Nettoyage des offres',
            'max_age_minutes' => 1500,
        ],
        'compute-matches' => [
            'label' => 'Calcul des matchings',
            'max_age_minutes' => 1500,
        ],
        'sms-reset-quotas' => [
            'label' => 'Réinitialisation des quotas SMS',
            'max_age_minutes' => 1500,
        ],
        'subscriptions-expire' => [
            'label' => 'Expiration des abonnements',
            'max_age_minutes' => 1500,
        ],
        'data-cleanup' => [
            'label' => 'Nettoyage des données techniques',
            'max_age_minutes' => 1500,
        ],
        'scheduler-monitor' => [
            'label' => 'Surveillance du planificateur',
            'max_age_minutes' => 30,
        ],
    ];

    private const CACHE_PREFIX = 'scheduler:heartbeat:';

    private const CACHE_TTL_DAYS = 30;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Enregistre une exécution réussie.
     *
     * @param  array<string, mixed>  $context
     */
    public function recordSuccess(string $task, array $context = []): void
    {
        $heartbeat = $this->heartbeat($task);

        $heartbeat['last_success_at'] = now()->toIso8601String();
        $heartbeat['runs'] = ((int) ($heartbeat['runs'] ?? 0)) + 1;
        $heartbeat['last_context'] = $context;

        $this->store($task, $heartbeat);

        Log::debug('Scheduler: tâche réussie', [
            'task' => $task,
            'context' => $context,
        ]);
    }

    /**
     * Enregistre un échec d'exécution.
     */
    public function recordFailure(string $task, string $reason = 'Échec de la tâche planifiée'): void
    {
        $heartbeat = $this->heartbeat($task);

        $heartbeat['last_failure_at'] = now()->toIso8601String();
        $heartbeat['last_error'] = $reason;
        $heartbeat['failures'] = ((int) ($heartbeat['failures'] ?? 0)) + 1;

        $this->store($task, $heartbeat);

        $label = self::TASKS[$task]['label'] ?? $task;

        Log::error('Scheduler: tâche en échec', [
            'task' => $task,
            'label' => $label,
            'reason' => $reason,
        ]);

        $this->activityLogger->schedulerTaskFailed($label, $reason);
    }

    /**
     * Retourne l'état de chaque tâche suivie.
     *
     * @return array<int, array{
     *     task: string,
     *     label: string,
     *     state: string,
     *     state_label: string,
     *     last_success_at: ?Carbon,
     *     last_failure_at: ?Carbon,
     *     last_error: ?string,
     *     age_minutes: ?int,
     *     max_age_minutes: int,
     *     runs: int,
     *     failures: int
     * }>
     */
    public function status(): array
    {
        $now = now();
        $statuses = [];

        foreach (self::TASKS as $task => $definition) {
            $heartbeat = $this->heartbeat($task);
            $lastSuccess = $this->parseDate($heartbeat['last_success_at'] ?? null);
            $lastFailure = $this->parseDate($heartbeat['last_failure_at'] ?? null);

            $state = $this->resolveState($lastSuccess, $lastFailure, $definition['max_age_minutes'], $now);

            $statuses[] = [
                'task' => $task,
                'label' => $definition['label'],
                'state' => $state,
                'state_label' => $this->stateLabel($state),
                'last_success_at' => $lastSuccess,
                'last_failure_at' => $lastFailure,
                'last_error' => $heartbeat['last_error'] ?? null,
                'age_minutes' => $lastSuccess ? (int) $lastSuccess->diffInMinutes($now) : null,
                'max_age_minutes' => $definition['max_age_minutes'],
                'runs' => (int) ($heartbeat['runs'] ?? 0),
                'failures' => (int) ($heartbeat['failures'] ?? 0),
            ];
        }

        return $statuses;
    }

    /**
     * Indique si au moins une tâche est en retard ou en échec.
     *
     * @param  array<int, array{state: string}>  $status
     */
    public function hasCriticalIssue(array $status): bool
    {
        return collect($status)->contains(
            fn (array $task): bool => in_array($task['state'], ['late', 'failed'], true)
        );
    }

    /**
     * Retourne un résumé technique des files d'attente.
     *
     * @return array{failed_jobs_24h: int, pending_jobs: int}
     */
    public function queueSummary(): array
    {
        $failedJobs = 0;
        $pendingJobs = 0;

        try {
            $failedJobs = DB::table('failed_jobs')
                ->where('failed_at', '>=', now()->subDay())
                ->count();
        } catch (Throwable $exception) {
            Log::warning('SchedulerMonitor: impossible de lire failed_jobs', [
                'error' => $exception->getMessage(),
            ]);
        }

        try {
            $pendingJobs = DB::table('jobs')->count();
        } catch (Throwable $exception) {
            Log::warning('SchedulerMonitor: impossible de lire jobs', [
                'error' => $exception->getMessage(),
            ]);
        }

        return [
            'failed_jobs_24h' => $failedJobs,
            'pending_jobs' => $pendingJobs,
        ];
    }

    /**
     * Enregistre le battement de cœur du monitoring lui-même.
     */
    public function recordMonitorHeartbeat(): void
    {
        $this->recordSuccess('scheduler-monitor');
    }

    private function resolveState(
        ?Carbon $lastSuccess,
        ?Carbon $lastFailure,
        int $maxAgeMinutes,
        Carbon $now,
    ): string {
        if ($lastSuccess === null) {
            return $lastFailure === null ? 'never' : 'failed';
        }

        if ($lastFailure !== null && $lastFailure->greaterThan($lastSuccess)) {
            return 'failed';
        }

        if ($lastSuccess->lte($now->copy()->subMinutes($maxAgeMinutes))) {
            return 'late';
        }

        return 'ok';
    }

    private function stateLabel(string $state): string
    {
        return match ($state) {
            'ok' => 'À jour',
            'late' => 'En retard',
            'failed' => 'En échec',
            default => 'Jamais exécutée',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function heartbeat(string $task): array
    {
        try {
            $heartbeat = Cache::get(self::CACHE_PREFIX.$task);

            return is_array($heartbeat) ? $heartbeat : [];
        } catch (Throwable $exception) {
            Log::warning('SchedulerMonitor: impossible de lire le battement de cœur', [
                'task' => $task,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $heartbeat
     */
    private function store(string $task, array $heartbeat): void
    {
        try {
            Cache::put(
                self::CACHE_PREFIX.$task,
                $heartbeat,
                now()->addDays(self::CACHE_TTL_DAYS),
            );
        } catch (Throwable $exception) {
            Log::warning('SchedulerMonitor: impossible d’enregistrer le battement de cœur', [
                'task' => $task,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
