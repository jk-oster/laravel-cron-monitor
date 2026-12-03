<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use JkOster\CronMonitor\Models\CronMonitor;
use JkOster\CronMonitor\Models\Enums\CronMonitorStatus;
use JkOster\CronMonitor\Notifications\Notifiable;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckFailed;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckRecovered;

uses(RefreshDatabase::class);

it('sends the failure notification when a monitor goes down', function (): void {
    Notification::fake();
    Queue::fake();

    $monitor = CronMonitor::create([
        'name' => 'Notification monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::UP,
    ]);

    $monitor->cronMonitorHasFailed();

    Notification::assertSentTo(
        app(Notifiable::class),
        CronCheckFailed::class,
        fn (CronCheckFailed $notification): bool => $notification->monitor->is($monitor)
    );
});

it('sends the recovery notification when a monitor comes back up', function (): void {
    Notification::fake();
    Queue::fake();

    $monitor = CronMonitor::create([
        'name' => 'Recovery monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::DOWN,
        'last_check_failed_date' => now()->subMinutes(10),
        'last_check_date' => now(),
    ]);

    $monitor->cronMonitorHasRecovered();

    Notification::assertSentTo(
        app(Notifiable::class),
        CronCheckRecovered::class,
        fn (CronCheckRecovered $notification): bool => $notification->monitor->is($monitor)
    );
});
