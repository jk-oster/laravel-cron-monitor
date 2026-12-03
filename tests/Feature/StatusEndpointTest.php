<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use JkOster\CronMonitor\Models\CronMonitor;
use JkOster\CronMonitor\Models\Enums\CronMonitorStatus;

uses(RefreshDatabase::class);

it('returns not found for an unknown status hash', function (): void {
    $response = $this->getJson('/cron-monitor/status/unknown-hash');

    $response->assertNotFound()
        ->assertJson(['message' => 'not found']);
});

it('returns the status for a known hash', function (): void {
    $monitor = CronMonitor::create([
        'name' => 'Status monitor',
        'frequency_in_minutes' => 10,
    ]);

    $response = $this->getJson("/cron-monitor/status/{$monitor->hash}");

    $response->assertOk()
        ->assertJson(['message' => CronMonitorStatus::UNKNOWN]);
});
