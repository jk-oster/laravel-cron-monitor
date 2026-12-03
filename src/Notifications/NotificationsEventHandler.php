<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Notifications;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Collection;
use JkOster\CronMonitor\Events\CronCheckFailedEvent;
use JkOster\CronMonitor\Events\CronCheckRecoveredEvent;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckFailed;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckRecovered;

class NotificationsEventHandler
{
    /**
     * @var array<class-string, class-string<BaseNotification>>
     */
    private const EVENT_NOTIFICATION_MAP = [
        CronCheckFailedEvent::class => CronCheckFailed::class,
        CronCheckRecoveredEvent::class => CronCheckRecovered::class,
    ];

    public function __construct(protected Repository $config) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen($this->allEventClasses(), function (object $event): void {
            $notification = $this->determineNotification($event);

            if ($notification === null || ! $notification->isStillRelevant()) {
                return;
            }

            $this->determineNotifiable()->notify($notification);
        });
    }

    /**
     * @return array<int, class-string>
     */
    protected function allEventClasses(): array
    {
        return [
            CronCheckFailedEvent::class,
            CronCheckRecoveredEvent::class,
        ];
    }

    protected function determineNotification(object $event): ?BaseNotification
    {
        $defaultNotificationClass = self::EVENT_NOTIFICATION_MAP[$event::class] ?? null;

        if ($defaultNotificationClass === null) {
            return null;
        }

        $notificationClass = $this->configuredNotificationClasses()->first(
            fn (string $configuredClass): bool => $configuredClass === $defaultNotificationClass
                || is_a($configuredClass, $defaultNotificationClass, true)
        );

        if ($notificationClass === null) {
            return null;
        }

        if ($event instanceof CronCheckFailedEvent) {
            /** @var class-string<CronCheckFailed> $notificationClass */
            return new $notificationClass($event->monitor);
        }

        if ($event instanceof CronCheckRecoveredEvent) {
            /** @var class-string<CronCheckRecovered> $notificationClass */
            return new $notificationClass($event->monitor, $event->downtimePeriod);
        }

        return null;
    }

    /**
     * @return Collection<int, class-string<BaseNotification>>
     */
    protected function configuredNotificationClasses(): Collection
    {
        $configured = $this->config->get('cron-monitor.notifications.notifications', []);

        if (! is_array($configured)) {
            return collect();
        }

        return collect($configured)
            ->filter(fn (mixed $channels): bool => is_array($channels) && $channels !== [])
            ->keys()
            ->filter(fn (mixed $notificationClass): bool => is_string($notificationClass)
                && is_a($notificationClass, BaseNotification::class, true))
            ->values();
    }

    protected function determineNotifiable()
    {
        $notifiableClass = $this->config->get('cron-monitor.notifications.notifiable');

        return app($notifiableClass);
    }
}
