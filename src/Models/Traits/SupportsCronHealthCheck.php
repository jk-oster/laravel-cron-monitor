<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Models\Traits;

use Carbon\Carbon;
use Cron\CronExpression;
use DateTime;
use Illuminate\Http\Request;
use JkOster\CronMonitor\Events\CronCheckFailedEvent;
use JkOster\CronMonitor\Events\CronCheckRecoveredEvent;
use JkOster\CronMonitor\Events\IncomingPingReceivedEvent;
use JkOster\CronMonitor\Exceptions\InvalidPingStatus;
use JkOster\CronMonitor\Helpers\Period;
use JkOster\CronMonitor\Models\CronMonitor;
use JkOster\CronMonitor\Models\Enums\CronMonitorStatus;
use JkOster\CronMonitor\Models\Enums\IncomingPingStatus;

trait SupportsCronHealthCheck
{
    public static function bootSupportsCronHealthCheck(): void
    {
        static::saving(function (CronMonitor $monitor) {
            $tz = $monitor->timezone ?: (string) config('cron-monitor.timezone', 'UTC');
            $monitor->timezone = $tz;

            if (is_null($monitor->frequency_in_minutes)) {
                $monitor->frequency_in_minutes = 60;
            }

            if (is_null($monitor->grace_period_in_minutes)) {
                $monitor->grace_period_in_minutes = 5;
            }

            $currentDateTime = Carbon::now($tz)->toDateTime();

            if (is_null($monitor->status_last_change_date)) {
                $monitor->status_last_change_date = Carbon::now($tz);
            }

            $scheduleChanged = $monitor->getOriginal('cron_expression') != $monitor->cron_expression
                || $monitor->getOriginal('frequency_in_minutes') != $monitor->frequency_in_minutes
                || $monitor->getOriginal('grace_period_in_minutes') != $monitor->grace_period_in_minutes;

            $nextDueDate = $monitor->getAttribute('next_due_date');
            $nextDueDateWasProvided = ! is_null($nextDueDate) && $monitor->isDirty('next_due_date');

            if (is_null($nextDueDate) || (! $nextDueDateWasProvided && $scheduleChanged)) {
                $monitor->setAttribute('next_due_date', $monitor->calculateNextDueDateWithGracePeriod($currentDateTime, $tz));
            }

            if ($monitor->getOriginal('status') != $monitor->status) {
                $monitor->status_last_change_date = Carbon::now($tz);
            }
        });
    }

    public function shouldCheckDown(): bool
    {
        if (! $this->enabled) {
            return false;
        }

        if ($this->status == CronMonitorStatus::DOWN) {
            return false;
        }

        return $this->statusExpired();
    }

    public function statusExpired(): bool
    {
        return $this->next_due_date !== null && $this->next_due_date->isPast();
    }

    public function calculateNextDueDate(?DateTime $currentTime = null, \DateTimeZone|string|null $tz = null): DateTime
    {
        $tz = $tz ?? $this->timezone ?? config('cron-monitor.timezone', 'UTC');

        $currentTime = $currentTime ? (new Carbon($currentTime))->setTimezone($tz) : Carbon::now($tz);

        if ($this->cron_expression && $this->last_check_date && CronExpression::isValidExpression($this->cron_expression)) {
            $cron = new CronExpression($this->cron_expression);

            return $cron->getNextRunDate($currentTime, 0, false, $tz);
        } else {
            return $currentTime->addMinutes((int) $this->frequency_in_minutes)->toDateTime();
        }
    }

    public function calculateNextDueDateWithGracePeriod(?DateTime $currentTime = null, \DateTimeZone|string|null $tz = null): DateTime
    {
        $nextDueDate = new Carbon($this->calculateNextDueDate($currentTime, $tz));

        return $nextDueDate->addMinutes((int) ($this->grace_period_in_minutes ?? 0));
    }

    public function cronMonitorStatusReceived(string $incomingPingStatus, ?Request $request = null): string
    {
        $oldStatus = $this->status;

        $incomingPingStatus = strtolower($incomingPingStatus);

        $statusMapping = [
            IncomingPingStatus::SUCCESS => CronMonitorStatus::UP,
            IncomingPingStatus::ERROR => CronMonitorStatus::DOWN,
            IncomingPingStatus::UNKNOWN => CronMonitorStatus::UNKNOWN,
            IncomingPingStatus::STARTED => CronMonitorStatus::STARTED,
        ];

        if (! isset($statusMapping[$incomingPingStatus])) {
            throw InvalidPingStatus::receivedPingStatusIsInvalid($incomingPingStatus);
        }

        event(new IncomingPingReceivedEvent($this, $incomingPingStatus, $request?->all() ?? [], $request?->ip()));

        $newStatus = $statusMapping[$incomingPingStatus];
        $tz = $this->timezone;
        $now = Carbon::now($tz);

        $this->update([
            'last_check_date' => $now,
            'status' => $newStatus,
            'last_ping_status' => $incomingPingStatus,
        ]);

        $statusChanged = $oldStatus !== $newStatus;
        $isCurrentlyInGracePeriod = $oldStatus === CronMonitorStatus::STARTED;
        $startsGracePeriod = $newStatus === CronMonitorStatus::STARTED;

        $isDown = $newStatus === CronMonitorStatus::DOWN;
        $isUp = $newStatus === CronMonitorStatus::UP;
        $isUnknown = $newStatus === CronMonitorStatus::UNKNOWN;

        if (! $isDown && ! $isUnknown) {
            $nextDueDate = $this->calculateNextDueDateWithGracePeriod($now->toDateTime(), $tz);
            $this->next_due_date = Carbon::instance($nextDueDate);
        }

        if ($isDown || $isUnknown) {
            $this->setFailureReason($request);
        }

        if ($statusChanged && ! $startsGracePeriod) {
            if ($isDown) {
                $this->cronMonitorHasFailed($request);
            }
            if ($isUp && ! $isCurrentlyInGracePeriod) {
                $this->cronMonitorHasRecovered($request);
            }
        }

        if ($startsGracePeriod) {
            $this->cronMonitorGracePeriodStarted();
        }

        $this->save();

        return $newStatus;
    }

    public function checkHealthStatus(?Carbon $now = null): string
    {
        $now = $now ?? Carbon::now($this->timezone);

        if (! $this->last_check_date) {

            if ($this->status != CronMonitorStatus::UNKNOWN) {
                $this->cronMonitorStatusUnknown();
            }

            return CronMonitorStatus::UNKNOWN;
        }

        if ($this->statusExpired()) {
            $this->cronMonitorHasFailed();
        }

        return $this->status;
    }

    public function cronMonitorHasFailed(?Request $request = null): void
    {
        $this->setFailureReason($request);
        $this->status = CronMonitorStatus::DOWN;
        $this->last_check_failed_date = Carbon::now($this->timezone);
        $this->save();

        event(new CronCheckFailedEvent($this, $request?->all()));
    }

    public function setFailureReason(?Request $request = null): void
    {
        if ($request) {
            if ($request->getContent() != '') {
                $this->failure_reason = $request->getContent();

                return;
            }

            if ($request->has('reason')) {
                $this->failure_reason = $request->input('reason');

                return;
            }

            if ($request->has('message')) {
                $this->failure_reason = $request->input('message');

                return;
            }

            $this->failure_reason = 'application sent error ping';
        } else {
            $this->failure_reason = 'no ping received within required interval';
        }
    }

    public function cronMonitorHasRecovered(?Request $request = null): void
    {
        $tz = $this->timezone;
        $this->status = CronMonitorStatus::UP;
        $this->save();

        if ($this->last_check_failed_date) {
            $lastStatusChangeDate = $this->last_check_failed_date;
            $downtimePeriod = new Period($lastStatusChangeDate, $this->last_check_date ?? Carbon::now($tz));

            event(new CronCheckRecoveredEvent($this, $downtimePeriod, $request ? $request->all() : []));
        }
    }

    public function cronMonitorGracePeriodStarted(): void
    {
        $tz = $this->timezone;
        $this->status = CronMonitorStatus::STARTED;
        $this->next_due_date = Carbon::now($this->timezone)->addMinutes((int) $this->grace_period_in_minutes);
        $this->save();
    }

    public function cronMonitorStatusUnknown(): void
    {
        $this->status = CronMonitorStatus::UNKNOWN;
        $this->save();
    }
}
