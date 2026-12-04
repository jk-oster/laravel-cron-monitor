<?php

declare(strict_types=1);

namespace JkOster\CronMonitor;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use JkOster\CronMonitor\Models\CronMonitor;

class CronMonitorCollection extends Collection
{
    public function checkHealth(bool $force = false): void
    {
        $now = Carbon::now();

        foreach ($this->items as $monitor) {

            /** @var CronMonitor $monitor */
            if ($force || $monitor->shouldCheckDown()) {
                $monitor->checkHealthStatus($now);
            }
        }
    }

    public function sortByName(): self
    {
        return $this->sortBy('name');
    }
}
