<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Exceptions;

use Carbon\CarbonInterface;
use Exception;

/** @phpstan-consistent-constructor */
class InvalidPeriod extends Exception
{
    public static function startDateMustComeBeforeEndDate(CarbonInterface $startDateTime, CarbonInterface $endDateTime): self
    {
        return new static("The given startDateTime `{$startDateTime->toIso8601String()}` is not before `{$endDateTime->toIso8601String()}`");
    }
}
