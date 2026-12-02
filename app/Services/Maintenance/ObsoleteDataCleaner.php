<?php

namespace App\Services\Maintenance;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Supprime uniquement les données techniques devenues inutiles.
 *
 * Les données métier (offres, utilisateurs, abonnements, paiements, SMS,
 * matchings) ne sont jamais ciblées par ce nettoyage.
 */
class ObsoleteDataCleaner
{
    /**
     * Libellés des cibles affichés dans les commandes et les logs.
     *
     * @var array<string, string>
     */
    public const TARGETS = [
        'failed_jobs' => 'Jobs en échec',
        'job_batches' => 'Lots de jobs terminés',
        'sessions' => 'Sessions expirées',
        'password_reset_tokens' => 'Jetons de réinitialisation',
        'cache' => 'Entrées de cache expirées',
        'cache_locks' => 'Verrous de cache expirés',
    ];

    /**
     * Nettoie les tables techniques et retourne le nombre de lignes affectées.
     *
     * @return array<string, int>
     */
    public function clean(int $retentionDays = 30, bool $dryRun = false): array
    {
        $retentionDays = max($retentionDays, 1);
        $cutoff = now()->subDays($retentionDays);
        $sessionCutoff = now()->subMinutes(max((int) config('session.lifetime', 120), 1));
        $cacheCutoff = now()->timestamp;

        return [
            'failed_jobs' => $this->prune(
                'failed_jobs',
                fn (Builder $query) => $query->where('failed_at', '<', $cutoff),
                $dryRun,
            ),
            'job_batches' => $this->prune(
                'job_batches',
                fn (Builder $query) => $query
                    ->whereNotNull('finished_at')
                    ->where('finished_at', '<', $cutoff->timestamp),
                $dryRun,
            ),
            'sessions' => $this->prune(
                'sessions',
                fn (Builder $query) => $query->where('last_activity', '<', $sessionCutoff->timestamp),
                $dryRun,
            ),
            'password_reset_tokens' => $this->prune(
                'password_reset_tokens',
                fn (Builder $query) => $query
                    ->whereNotNull('created_at')
                    ->where('created_at', '<', $cutoff),
                $dryRun,
            ),
            'cache' => $this->prune(
                'cache',
                fn (Builder $query) => $query
                    ->where('expiration', '>', 0)
                    ->where('expiration', '<', $cacheCutoff),
                $dryRun,
            ),
            'cache_locks' => $this->prune(
                'cache_locks',
                fn (Builder $query) => $query
                    ->where('expiration', '>', 0)
                    ->where('expiration', '<', $cacheCutoff),
                $dryRun,
            ),
        ];
    }

    /**
     * Compte ou supprime les lignes correspondant à une contrainte.
     */
    private function prune(string $table, Closure $constraint, bool $dryRun): int
    {
        try {
            if (! Schema::hasTable($table)) {
                return 0;
            }

            $query = DB::table($table);
            $constraint($query);

            return $dryRun ? $query->count() : $query->delete();
        } catch (Throwable $exception) {
            // Une table absente ou un schéma différent ne doit pas bloquer
            // le nettoyage des autres cibles.
            Log::warning('ObsoleteDataCleaner: cible ignorée', [
                'table' => $table,
                'error' => $exception->getMessage(),
            ]);

            return 0;
        }
    }
}
