<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Notifications;

use Illuminate\Notifications\Notification;

abstract class BaseNotification extends Notification
{
    public function __construct(protected object $event) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = config('cron-monitor.notifications.notifications.'.static::class);

        return is_array($channels) ? $channels : [];
    }

    public function getLocationDescription(): string
    {
        $configuredLocation = (string) config('cron-monitor.notifications.location', '');

        if ($configuredLocation === '') {
            return '';
        }

        return "Monitor {$configuredLocation}";
    }

    public function isStillRelevant(): bool
    {
        return true;
    }
}
