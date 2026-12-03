<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Commands;

use Cron\CronExpression;
use Illuminate\Support\Collection;
use JkOster\CronMonitor\Exceptions\CannotSaveMonitor;
use JkOster\CronMonitor\Models\CronMonitor;
use JsonException;

class SyncFile extends BaseCommand
{
    protected $signature = 'cron-monitor:sync-file
                            {path : Path to JSON file with monitors}
                            {--delete-missing : Delete monitors from the database if they\'re not found in the monitors file}';

    protected $description = 'One way sync monitors from JSON file to database';

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Monitor file `{$path}` does not exist or is not readable.");

            return self::FAILURE;
        }

        $json = file_get_contents($path);

        if ($json === false) {
            $this->error("Could not read monitor file `{$path}`.");

            return self::FAILURE;
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error("Could not parse `{$path}` as JSON: {$exception->getMessage()}");

            return self::FAILURE;
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            $this->error("The monitor file `{$path}` must contain a top-level JSON array of monitor objects.");

            return self::FAILURE;
        }

        foreach ($decoded as $monitorAttributes) {
            if (! is_array($monitorAttributes)) {
                $this->error("Every entry in `{$path}` must be a JSON object.");

                return self::FAILURE;
            }
        }

        $monitorsInFile = collect($decoded);

        $this->validateMonitors($monitorsInFile);

        $this->createOrUpdateMonitorsFromFile($monitorsInFile);

        $this->deleteMissingMonitors($monitorsInFile);

        return self::SUCCESS;
    }

    protected function validateMonitors(Collection $monitorsInFile): void
    {
        $monitorsInFile->each(function (array $monitorAttributes): void {
            if (isset($monitorAttributes['cron_expression']) && ! CronExpression::isValidExpression($monitorAttributes['cron_expression'])) {
                throw new CannotSaveMonitor("Cron Expression `{$monitorAttributes['cron_expression']}` is invalid");
            }
        });
    }

    protected function createOrUpdateMonitorsFromFile(Collection $monitorsInFile): void
    {
        $monitorsInFile->each(function (array $monitorAttributes): void {
            $this->createOrUpdateMonitor($monitorAttributes);
        });

        $this->info("Synced {$monitorsInFile->count()} monitor(s) to database");
    }

    protected function createOrUpdateMonitor(array $monitorAttributes): void
    {
        $hash = $monitorAttributes['hash'] ?? null;

        $monitor = is_string($hash) && $hash !== ''
            ? CronMonitor::firstOrNew(['hash' => $hash])
            : new CronMonitor;

        $monitor->fill($monitorAttributes)->save();
    }

    protected function deleteMissingMonitors(Collection $monitorsInFile): void
    {
        if (! $this->option('delete-missing')) {
            return;
        }

        $path = (string) $this->argument('path');

        CronMonitor::all()
            ->reject(function (CronMonitor $monitor) use ($monitorsInFile) {
                return $monitorsInFile->contains('hash', $monitor->hash);
            })
            ->each(function (CronMonitor $monitor) use ($path) {
                $this->comment("Deleted monitor for `{$monitor->name}` from database because no monitor with a matching hash was found in `{$path}`");
                $monitor->delete();
            });
    }
}
