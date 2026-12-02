<?php

namespace Tests\Feature\Scheduler;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduledTasksTest extends TestCase
{
    public function test_all_recurring_tasks_are_registered_with_their_frequency(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $expected = [
            'scraping:run --all' => '0 */2 * * *',
            'offers:expire' => '0 2 * * *',
            'scraping:cleanup --archive=6 --deduplicate' => '0 3 * * *',
            'matches:compute' => '0 4 * * *',
            'sms:reset-quotas' => '5 0 * * *',
            'subscriptions:expire' => '10 0 * * *',
            'data:cleanup' => '30 4 * * *',
            'scheduler:monitor' => '*/15 * * * *',
        ];

        foreach ($expected as $command => $expression) {
            $event = $this->eventFor($command);

            $this->assertSame($expression, $event->expression, "Fréquence incorrecte pour {$command}.");
        }
    }

    private function eventFor(string $command): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, $command));

        $this->assertNotNull($event, "La tâche planifiée {$command} est absente.");

        return $event;
    }
}
