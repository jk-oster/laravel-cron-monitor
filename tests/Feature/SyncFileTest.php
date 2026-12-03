<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use JkOster\CronMonitor\Models\CronMonitor;

uses(RefreshDatabase::class);

function cronMonitorJsonFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'cron-monitor-sync-');

    if ($path === false) {
        throw new RuntimeException('Could not create a temporary monitor file.');
    }

    file_put_contents($path, $contents);

    return $path;
}

it('preserves the hash supplied in the sync file', function (): void {
    $hash = '6f1c2f7a-0000-0000-0000-000000000000';
    $path = cronMonitorJsonFile(json_encode([[
        'hash' => $hash,
        'name' => 'Synced monitor',
        'frequency_in_minutes' => 10,
    ]]));

    try {
        $this->artisan('cron-monitor:sync-file', ['path' => $path])->assertExitCode(0);
        $this->artisan('cron-monitor:sync-file', ['path' => $path])->assertExitCode(0);

        $monitors = CronMonitor::where('hash', $hash)->get();

        expect($monitors)->toHaveCount(1)
            ->and($monitors->first()?->hash)->toBe($hash);
    } finally {
        @unlink($path);
    }
});

it('generates a hash when the sync file entry has none', function (): void {
    $path = cronMonitorJsonFile(json_encode([[
        'name' => 'Generated hash monitor',
        'frequency_in_minutes' => 10,
    ]]));

    try {
        $this->artisan('cron-monitor:sync-file', ['path' => $path])->assertExitCode(0);

        $monitor = CronMonitor::firstOrFail();

        expect($monitor->hash)->toBeString()
            ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/');
    } finally {
        @unlink($path);
    }
});

it('does not delete monitors when the sync file contains invalid json', function (): void {
    $monitor = CronMonitor::create([
        'name' => 'Existing monitor',
        'frequency_in_minutes' => 10,
    ]);

    $path = cronMonitorJsonFile('{"name": "broken"');

    try {
        $this->artisan('cron-monitor:sync-file', ['path' => $path, '--delete-missing' => true])
            ->expectsOutputToContain('Could not parse')
            ->assertExitCode(1);

        expect(CronMonitor::count())->toBe(1)
            ->and($monitor->fresh())->not->toBeNull();
    } finally {
        @unlink($path);
    }
});
