<?php

namespace App\Jobs;

use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Détecte les abonnements échus, rétrograde les candidats et notifie les
 * utilisateurs concernés.
 */
class ExpireSubscriptionsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 300;

    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('default');
    }

    /**
     * Exécute l'expiration et retourne le nombre d'abonnements traités.
     */
    public function handle(SubscriptionService $subscriptionService): int
    {
        $count = $subscriptionService->expireDueSubscriptions();

        Log::info('ExpireSubscriptionsJob: Terminé', [
            'expired_subscriptions' => $count,
        ]);

        return $count;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('ExpireSubscriptionsJob: Échec définitif', [
            'error' => $exception?->getMessage(),
        ]);
    }

    public function uniqueId(): string
    {
        return 'expire-subscriptions';
    }

    /**
     * @return array<int, string>
     */
    public function tags(): array
    {
        return ['subscriptions', 'expiration'];
    }
}
