<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use JkOster\CronMonitor\Models\CronMonitor;

uses(RefreshDatabase::class);

it('creates a monitor', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::count())->toBe(1);
});

it('enables the monitor by default', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->enabled)->toBeTrue();
});

it('uses the default frequency', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->frequency_in_minutes)->toBe(60);
});

it('uses the default grace period', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->grace_period_in_minutes)->toBe(5);
});

it('uses the configured timezone', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->timezone)->toBe(config('cron-monitor.timezone'));
});

it('generates a hash', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->hash)->toBeString()->not->toBeEmpty();
});

it('calculates the next due date', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->next_due_date)->not->toBeNull();
});

it('stores the description', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--description' => 'Exports paid invoices',
    ])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->description)->toBe('Exports paid invoices');
});

it('stores the cron expression', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--cron' => '0 2 * * *',
    ])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->cron_expression)->toBe('0 2 * * *');
});

it('uses the provided timezone', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--timezone' => 'Europe/Vienna',
    ])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->timezone)->toBe('Europe/Vienna');
});

it('creates a disabled monitor', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--disabled' => true,
    ])->assertExitCode(0);

    expect(CronMonitor::firstOrFail()->enabled)->toBeFalse();
});

it('prints the ping url', function (): void {
    $this->artisan('cron-monitor:create', ['name' => 'Test monitor'])
        ->expectsOutputToContain('/cron-monitor/ping/')
        ->assertExitCode(0);
});

it('rejects an invalid cron expression', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--cron' => 'not a cron expression',
    ])->assertExitCode(1);

    expect(CronMonitor::count())->toBe(0);
});

it('rejects a non-positive frequency', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--frequency' => 0,
    ])->assertExitCode(1);

    expect(CronMonitor::count())->toBe(0);
});

it('rejects a negative grace period', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--grace' => -1,
    ])->assertExitCode(1);

    expect(CronMonitor::count())->toBe(0);
});

it('rejects an invalid timezone', function (): void {
    $this->artisan('cron-monitor:create', [
        'name' => 'Test monitor',
        '--timezone' => 'Not/AZone',
    ])->assertExitCode(1);

    expect(CronMonitor::count())->toBe(0);
});

it('rejects an empty name', function (): void {
    $this->artisan('cron-monitor:create', ['name' => '  '])->assertExitCode(1);

    expect(CronMonitor::count())->toBe(0);
});
