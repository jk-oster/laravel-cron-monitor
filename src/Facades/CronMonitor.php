<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Facades;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use JkOster\CronMonitor\CronMonitorCollection;
use JkOster\CronMonitor\CronMonitorRepository;
use JkOster\CronMonitor\Models\CronMonitor as CronMonitorModel;

/**
 * @see CronMonitorRepository
 *
 * @method static CronMonitorModel|null getByHash(string $hash)
 * @method static Collection getUnchecked()
 * @method static Collection getEnabled()
 * @method static Collection getDisabled()
 * @method static CronMonitorCollection getForUptimeCheck()
 * @method static Collection getHealthy()
 * @method static Collection getWithFailingUptimeCheck()
 * @method static Collection getUnhealthy()
 */
class CronMonitor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CronMonitorRepository::class;
    }
}
