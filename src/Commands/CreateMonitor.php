<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Commands;

use Cron\CronExpression;
use DateTimeZone;
use Exception;
use JkOster\CronMonitor\CronMonitorRepository;
use JkOster\CronMonitor\Data\NewCronMonitor;

class CreateMonitor extends BaseCommand
{
    protected $signature = 'cron-monitor:create
                            {name : Name of the cron monitor}
                            {--d|description= : Optional description}
                            {--f|frequency=60 : Minutes between successful pings}
                            {--g|grace=5 : Grace period in minutes}
                            {--c|cron= : Cron expression for calendar schedules}
                            {--t|timezone= : Timezone for the monitor, defaults to the config}
                            {--disabled : Create the monitor disabled}';

    protected $description = 'Create a cron monitor';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));

        if ($name === '') {
            $this->error('The monitor name must not be empty.');

            return self::FAILURE;
        }

        $frequency = filter_var($this->option('frequency'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($frequency === false) {
            $this->error('The frequency must be a positive integer.');

            return self::FAILURE;
        }

        $grace = filter_var($this->option('grace'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);

        if ($grace === false) {
            $this->error('The grace period must be a non-negative integer.');

            return self::FAILURE;
        }

        $cronExpression = $this->option('cron');
        $cronExpression = is_string($cronExpression) && $cronExpression !== '' ? $cronExpression : null;

        if ($cronExpression !== null && ! CronExpression::isValidExpression($cronExpression)) {
            $this->error("The cron expression `{$cronExpression}` is invalid.");

            return self::FAILURE;
        }

        $timezone = (string) ($this->option('timezone') ?: config('cron-monitor.timezone', 'UTC'));

        try {
            new DateTimeZone($timezone);
        } catch (Exception) {
            $this->error("The timezone `{$timezone}` is invalid.");

            return self::FAILURE;
        }

        $description = $this->option('description');

        $monitor = CronMonitorRepository::create(new NewCronMonitor(
            name: $name,
            description: is_string($description) ? $description : null,
            enabled: ! $this->option('disabled'),
            frequencyInMinutes: $frequency,
            gracePeriodInMinutes: $grace,
            timezone: $timezone,
            cronExpression: $cronExpression,
        ));

        $this->info("Cron monitor `{$monitor->name}` created.");
        $this->line("Hash: {$monitor->hash}");
        $this->line('Ping URL: '.url(config('cron-monitor.api.prefix').'/ping/'.$monitor->hash));

        if ($monitor->next_due_date !== null) {
            $this->line('Next due: '.$monitor->next_due_date->toDateTimeString());
        }

        if (! config('cron-monitor.api.enabled')) {
            $this->warn('The API routes are disabled. Enable cron-monitor.api.enabled before using the ping URL.');
        }

        return self::SUCCESS;
    }
}
