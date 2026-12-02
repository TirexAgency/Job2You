<?php

namespace Tests\Feature\Scheduler;

use App\Models\Offer;
use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpireOffersCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_marks_only_past_due_offers_as_expired(): void
    {
        $this->travelTo('2026-01-15 12:00:00');

        $source = Source::factory()->create(['collector_key' => 'rss']);

        $expiredOffer = Offer::factory()->active()->forSource($source)->create([
            'expires_at' => now()->subDay(),
        ]);
        $futureOffer = Offer::factory()->active()->forSource($source)->create([
            'expires_at' => now()->addDay(),
        ]);
        $alreadyExpired = Offer::factory()->expired()->forSource($source)->create();

        $this->artisan('offers:expire')
            ->expectsOutputToContain('Offres expirées : 1.')
            ->assertSuccessful();

        $this->assertSame('expired', $expiredOffer->fresh()->status);
        $this->assertSame('active', $futureOffer->fresh()->status);
        $this->assertSame('expired', $alreadyExpired->fresh()->status);
    }
}
