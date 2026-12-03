<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use JkOster\CronMonitor\Facades\CronMonitor as CronMonitorFacade;
use JkOster\CronMonitor\Models\CronMonitor;

uses(RefreshDatabase::class);

it('resolves the facade and finds a monitor by hash', function (): void {
    $monitor = CronMonitor::create([
        'name' => 'Facade monitor',
        'frequency_in_minutes' => 10,
    ]);

    $found = CronMonitorFacade::getByHash($monitor->hash);

    expect($found)->toBeInstanceOf(CronMonitor::class)
        ->and($found?->is($monitor))->toBeTrue();
});
