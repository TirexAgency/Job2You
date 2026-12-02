<?php

namespace Tests\Feature\Scheduler;

use App\Models\User;
use App\Services\Scheduler\SchedulerMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchedulerMonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_successful_task_is_reported_as_up_to_date(): void
    {
        $monitor = app(SchedulerMonitor::class);

        $monitor->recordSuccess('scrape-all-sources');

        $status = collect($monitor->status())->firstWhere('task', 'scrape-all-sources');

        $this->assertSame('ok', $status['state']);
        $this->assertSame('À jour', $status['state_label']);
        $this->assertNotNull($status['last_success_at']);
        $this->assertFalse($monitor->hasCriticalIssue($monitor->status()));
    }

    public function test_stale_task_is_reported_as_late(): void
    {
        $monitor = app(SchedulerMonitor::class);
        $monitor->recordSuccess('scrape-all-sources');

        $this->travel(3)->hours();

        $status = collect($monitor->status())->firstWhere('task', 'scrape-all-sources');

        $this->assertSame('late', $status['state']);
        $this->assertTrue($monitor->hasCriticalIssue($monitor->status()));
    }

    public function test_failure_after_success_marks_the_task_as_failed(): void
    {
        $monitor = app(SchedulerMonitor::class);
        $monitor->recordSuccess('expire-offers');

        $this->travel(1)->minute();

        $monitor->recordFailure('expire-offers', 'Erreur de test');

        $status = collect($monitor->status())->firstWhere('task', 'expire-offers');

        $this->assertSame('failed', $status['state']);
        $this->assertSame('Erreur de test', $status['last_error']);
    }

    public function test_task_with_only_a_failure_is_reported_as_failed(): void
    {
        $monitor = app(SchedulerMonitor::class);

        $monitor->recordFailure('data-cleanup', 'Première exécution en échec');

        $status = collect($monitor->status())->firstWhere('task', 'data-cleanup');

        $this->assertSame('failed', $status['state']);
        $this->assertTrue($monitor->hasCriticalIssue($monitor->status()));
    }

    public function test_monitor_command_succeeds_when_all_tasks_are_up_to_date(): void
    {
        $monitor = app(SchedulerMonitor::class);

        foreach (array_keys(SchedulerMonitor::TASKS) as $task) {
            $monitor->recordSuccess($task);
        }

        $this->artisan('scheduler:monitor')
            ->expectsOutputToContain('Jobs échoués sur 24 h')
            ->assertSuccessful();
    }

    public function test_monitor_command_fails_when_a_task_is_late(): void
    {
        $monitor = app(SchedulerMonitor::class);
        $monitor->recordSuccess('scrape-all-sources');

        $this->travel(3)->hours();

        $this->artisan('scheduler:monitor')
            ->expectsOutputToContain('En retard')
            ->assertExitCode(1);
    }

    public function test_monitor_command_fails_when_the_queue_is_congested(): void
    {
        $monitor = app(SchedulerMonitor::class);

        foreach (array_keys(SchedulerMonitor::TASKS) as $task) {
            $monitor->recordSuccess($task);
        }

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);

        $this->artisan('scheduler:monitor', ['--max-pending' => 0])
            ->expectsOutputToContain('Jobs en attente : 1')
            ->assertExitCode(1);
    }

    public function test_supervision_page_displays_the_scheduler_status(): void
    {
        $admin = User::factory()->admin()->create();
        app(SchedulerMonitor::class)->recordSuccess('scrape-all-sources');

        $response = $this->actingAs($admin)->get('/admin/logs');

        $response->assertOk();
        $response->assertSee('Tâches planifiées');
        $response->assertSee('Collecte des offres');
        $response->assertSee('À jour');
    }
}
