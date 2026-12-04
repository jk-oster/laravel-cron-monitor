<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Helpers;

use Illuminate\Console\Command;

class ConsoleOutput
{
    public static ?Command $runningCommand = null;

    public function setOutput(Command $runningCommand): void
    {
        static::$runningCommand = $runningCommand;
    }

    public static function __callStatic(string $method, array $arguments): void
    {
        if (! static::$runningCommand) {
            return;
        }

        static::$runningCommand->$method(...$arguments);
    }
}
