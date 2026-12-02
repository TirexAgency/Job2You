<?php

namespace Tests\Feature\Maintenance;

use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CleanupObsoleteDataCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_removes_only_obsolete_technical_data(): void
    {
        $this->travelTo('2026-01-15 12:00:00');

        $ids = $this->seedObsoleteRows();
        $user = User::factory()->create();
        $offer = Offer::factory()->create();

        $this->artisan('data:cleanup', ['--days' => 30])
            ->expectsOutputToContain('Nettoyage terminé')
            ->assertSuccessful();

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $ids['old_failed_job']]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $ids['new_failed_job']]);

        $this->assertDatabaseMissing('job_batches', ['id' => 'old-batch']);
        $this->assertDatabaseHas('job_batches', ['id' => 'new-batch']);
        $this->assertDatabaseHas('job_batches', ['id' => 'running-batch']);

        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'new-session']);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'old@example.com']);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'new@example.com']);

        $this->assertDatabaseMissing('cache', ['key' => 'old-cache']);
        $this->assertDatabaseHas('cache', ['key' => 'new-cache']);

        $this->assertDatabaseMissing('cache_locks', ['key' => 'old-lock']);
        $this->assertDatabaseHas('cache_locks', ['key' => 'new-lock']);

        $this->assertModelExists($user);
        $this->assertModelExists($offer);
    }

    public function test_dry_run_reports_changes_without_deleting_anything(): void
    {
        $this->travelTo('2026-01-15 12:00:00');

        $this->seedObsoleteRows();

        $this->artisan('data:cleanup', ['--days' => 30, '--dry-run' => true])
            ->expectsOutputToContain('Simulation terminée')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('failed_jobs')->count());
        $this->assertSame(2, DB::table('sessions')->count());
        $this->assertSame(2, DB::table('password_reset_tokens')->count());
        $this->assertSame(2, DB::table('cache')->count());
        $this->assertSame(2, DB::table('cache_locks')->count());
        $this->assertSame(3, DB::table('job_batches')->count());
    }

    /**
     * @return array{old_failed_job: string, new_failed_job: string}
     */
    private function seedObsoleteRows(): array
    {
        $old = now()->subDays(40);
        $new = now()->subDay();
        $oldFailedJob = (string) Str::uuid();
        $newFailedJob = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            [
                'uuid' => $oldFailedJob,
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'Ancienne erreur',
                'failed_at' => $old,
            ],
            [
                'uuid' => $newFailedJob,
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'Erreur récente',
                'failed_at' => $new,
            ],
        ]);

        DB::table('job_batches')->insert([
            [
                'id' => 'old-batch',
                'name' => 'Ancien lot',
                'total_jobs' => 1,
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => $old->timestamp,
                'finished_at' => $old->timestamp,
            ],
            [
                'id' => 'new-batch',
                'name' => 'Lot récent',
                'total_jobs' => 1,
                'pending_jobs' => 0,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => $new->timestamp,
                'finished_at' => $new->timestamp,
            ],
            [
                'id' => 'running-batch',
                'name' => 'Lot en cours',
                'total_jobs' => 1,
                'pending_jobs' => 1,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => $new->timestamp,
                'finished_at' => null,
            ],
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'old-session',
                'user_id' => null,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => '',
                'last_activity' => now()->subDay()->timestamp,
            ],
            [
                'id' => 'new-session',
                'user_id' => null,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
        ]);

        DB::table('password_reset_tokens')->insert([
            ['email' => 'old@example.com', 'token' => 'old-token', 'created_at' => $old],
            ['email' => 'new@example.com', 'token' => 'new-token', 'created_at' => $new],
        ]);

        DB::table('cache')->insert([
            ['key' => 'old-cache', 'value' => 'old', 'expiration' => now()->subMinute()->timestamp],
            ['key' => 'new-cache', 'value' => 'new', 'expiration' => now()->addHour()->timestamp],
        ]);

        DB::table('cache_locks')->insert([
            ['key' => 'old-lock', 'owner' => 'owner', 'expiration' => now()->subMinute()->timestamp],
            ['key' => 'new-lock', 'owner' => 'owner', 'expiration' => now()->addHour()->timestamp],
        ]);

        return [
            'old_failed_job' => $oldFailedJob,
            'new_failed_job' => $newFailedJob,
        ];
    }
}
