<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Data;

final class NewCronMonitor
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly bool $enabled,
        public readonly int $frequencyInMinutes,
        public readonly int $gracePeriodInMinutes,
        public readonly string $timezone,
        public readonly ?string $cronExpression = null,
    ) {}
}
