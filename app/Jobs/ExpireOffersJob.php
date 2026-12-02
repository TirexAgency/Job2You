<?php

namespace App\Jobs;

use App\Services\ActivityLogger;
use App\Services\Scraping\ScrapingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Marque comme expirées les offres dont la date de fin est dépassée.
 */
class ExpireOffersJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 120;

    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('default');
    }

    /**
     * Exécute l'expiration et retourne le nombre d'offres mises à jour.
     */
    public function handle(ScrapingService $scrapingService, ActivityLogger $activityLogger): int
    {
        $count = $scrapingService->markExpiredOffers();

        $activityLogger->offersExpired($count);

        Log::info('ExpireOffersJob: Terminé', [
            'expired_offers' => $count,
        ]);

        return $count;
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('ExpireOffersJob: Échec définitif', [
            'error' => $exception?->getMessage(),
        ]);
    }

    public function uniqueId(): string
    {
        return 'expire-offers';
    }

    /**
     * @return array<int, string>
     */
    public function tags(): array
    {
        return ['offers', 'expiration'];
    }
}
