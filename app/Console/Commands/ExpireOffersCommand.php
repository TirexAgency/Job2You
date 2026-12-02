<?php

namespace App\Console\Commands;

use App\Jobs\ExpireOffersJob;
use App\Services\ActivityLogger;
use App\Services\Scraping\ScrapingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('offers:expire')]
#[Description('Marque comme expirées les offres dont la date de fin est dépassée')]
class ExpireOffersCommand extends Command
{
    /**
     * Exécute l'expiration des offres.
     */
    public function handle(
        ExpireOffersJob $job,
        ScrapingService $scrapingService,
        ActivityLogger $activityLogger,
    ): int {
        $count = $job->handle($scrapingService, $activityLogger);

        $this->info("Offres expirées : {$count}.");

        return self::SUCCESS;
    }
}
