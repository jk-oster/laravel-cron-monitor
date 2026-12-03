<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use JkOster\CronMonitor\CronMonitorRepository;
use JkOster\CronMonitor\Events\CronCheckFailedEvent;
use JkOster\CronMonitor\Events\IncomingPingReceivedEvent;
use JkOster\CronMonitor\Models\CronMonitor;
use JkOster\CronMonitor\Models\Enums\CronMonitorStatus;

uses(RefreshDatabase::class);

it('adds the configured grace period to the next due date', function (): void {
    Carbon::setTestNow('2026-01-01 12:00:00');

    try {
        $monitor = new CronMonitor([
            'frequency_in_minutes' => 10,
            'grace_period_in_minutes' => 7,
            'timezone' => 'UTC',
        ]);

        $dueDate = $monitor->calculateNextDueDateWithGracePeriod();

        expect($dueDate->format('Y-m-d H:i:s'))->toBe('2026-01-01 12:17:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('uses the configured timezone as the default monitor timezone', function (): void {
    config()->set('cron-monitor.timezone', 'Europe/Vienna');

    $monitor = CronMonitor::create([
        'name' => 'Timezone monitor',
        'frequency_in_minutes' => 10,
    ]);

    expect($monitor->timezone)->toBe('Europe/Vienna');
});

it('calculates cron due dates in the monitor timezone', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC'));

    try {
        $monitor = new CronMonitor([
            'cron_expression' => '0 2 * * *',
            'last_check_date' => Carbon::now('UTC'),
            'frequency_in_minutes' => 60,
            'timezone' => 'Europe/Vienna',
        ]);

        $dueDate = $monitor->calculateNextDueDate();

        expect($dueDate->getTimezone()->getName())->toBe('Europe/Vienna')
            ->and($dueDate->format('Y-m-d H:i:s'))->toBe('2026-01-01 02:00:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('falls back to the configured timezone when calculating due dates', function (): void {
    config()->set('cron-monitor.timezone', 'Europe/Vienna');

    $monitor = new CronMonitor([
        'frequency_in_minutes' => 10,
    ]);

    $dueDate = $monitor->calculateNextDueDate();

    expect($dueDate->getTimezone()->getName())->toBe('Europe/Vienna');
});

it('computes the next due date when creating a monitor without one', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 12, 0, 0, 'UTC'));

    try {
        $monitor = CronMonitor::create([
            'name' => 'Computed due date monitor',
            'frequency_in_minutes' => 10,
            'grace_period_in_minutes' => 5,
            'timezone' => 'Europe/Vienna',
        ]);

        expect($monitor->timezone)->toBe('Europe/Vienna')
            ->and($monitor->next_due_date?->format('Y-m-d H:i:s'))->toBe('2026-01-01 13:15:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('recalculates the next due date when a scheduling field changes', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 12, 0, 0, 'UTC'));

    try {
        $monitor = CronMonitor::create([
            'name' => 'Rescheduled monitor',
            'frequency_in_minutes' => 10,
            'grace_period_in_minutes' => 5,
            'timezone' => 'UTC',
            'next_due_date' => Carbon::create(2026, 1, 1, 9, 0, 0, 'UTC'),
        ]);

        $monitor->update(['frequency_in_minutes' => 20]);

        expect($monitor->next_due_date?->format('Y-m-d H:i:s'))->toBe('2026-01-01 12:25:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('respects an explicitly supplied next due date on create', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 12, 0, 0, 'UTC'));

    try {
        $monitor = CronMonitor::create([
            'name' => 'Explicit due date monitor',
            'frequency_in_minutes' => 10,
            'grace_period_in_minutes' => 5,
            'timezone' => 'UTC',
            'next_due_date' => Carbon::create(2030, 1, 1, 0, 0, 0, 'UTC'),
        ]);

        expect($monitor->next_due_date?->format('Y-m-d H:i:s'))->toBe('2030-01-01 00:00:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('keeps an explicitly supplied next due date when the schedule changes', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 1, 1, 12, 0, 0, 'UTC'));

    try {
        $monitor = CronMonitor::create([
            'name' => 'Explicit update monitor',
            'frequency_in_minutes' => 10,
            'grace_period_in_minutes' => 5,
            'timezone' => 'UTC',
            'next_due_date' => Carbon::create(2026, 1, 1, 9, 0, 0, 'UTC'),
        ]);

        $monitor->update([
            'frequency_in_minutes' => 20,
            'next_due_date' => Carbon::create(2031, 1, 1, 0, 0, 0, 'UTC'),
        ]);

        expect($monitor->next_due_date?->format('Y-m-d H:i:s'))->toBe('2031-01-01 00:00:00');
    } finally {
        Carbon::setTestNow();
    }
});

it('returns only monitors that are due for an uptime check', function (): void {
    $due = CronMonitor::create([
        'name' => 'Due monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::UP,
        'next_due_date' => now()->subMinute(),
    ]);

    CronMonitor::create([
        'name' => 'Not due monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::UP,
        'next_due_date' => now()->addMinute(),
    ]);

    CronMonitor::create([
        'name' => 'Down monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::DOWN,
        'next_due_date' => now()->subMinute(),
    ]);

    CronMonitor::create([
        'name' => 'Disabled monitor',
        'frequency_in_minutes' => 10,
        'enabled' => false,
        'status' => CronMonitorStatus::UP,
        'next_due_date' => now()->subMinute(),
    ]);

    $monitors = CronMonitorRepository::getForUptimeCheck();

    expect($monitors->pluck('id')->all())->toBe([$due->id]);
});

it('dispatches the incoming ping event without an ip when the request has none', function (): void {
    Event::fake([IncomingPingReceivedEvent::class]);

    $monitor = CronMonitor::create([
        'name' => 'Ping monitor',
        'frequency_in_minutes' => 10,
    ]);

    $monitor->cronMonitorStatusReceived('success', new Request);

    Event::assertDispatched(
        IncomingPingReceivedEvent::class,
        fn (IncomingPingReceivedEvent $event): bool => $event->ip === null && $event->requestData === []
    );
});

it('marks an expired monitor down during the health check without a request', function (): void {
    Event::fake([CronCheckFailedEvent::class]);

    $monitor = CronMonitor::create([
        'name' => 'Expired monitor',
        'frequency_in_minutes' => 10,
        'status' => CronMonitorStatus::UP,
        'last_check_date' => now()->subHour(),
        'next_due_date' => now()->subMinute(),
    ]);

    $status = $monitor->checkHealthStatus();

    expect($status)->toBe(CronMonitorStatus::DOWN)
        ->and($monitor->fresh()?->status)->toBe(CronMonitorStatus::DOWN);

    Event::assertDispatched(
        CronCheckFailedEvent::class,
        fn (CronCheckFailedEvent $event): bool => $event->requestData === null
    );
});
