<?php

namespace App\Console\Commands;

use App\Jobs\ExpireSubscriptionsJob;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('subscriptions:expire')]
#[Description('Détecte les abonnements échus et rétrograde les utilisateurs vers la formule gratuite')]
class ExpireSubscriptionsCommand extends Command
{
    /**
     * Exécute l'expiration des abonnements.
     */
    public function handle(ExpireSubscriptionsJob $job, SubscriptionService $subscriptionService): int
    {
        $count = $job->handle($subscriptionService);

        $this->info("Abonnements expirés : {$count}.");

        return self::SUCCESS;
    }
}
