---
type: Guide
title: "Usage"
description: "Create monitors, send pings, read statuses, and handle events and notifications."
resource: routes/api.php
tags: [usage, pings, events, notifications]
timestamp: 2026-12-03T00:00:00+01:00
editLink: true
prev:
  text: How it works
  link: /overview.md
next:
  text: Advanced usage
  link: /advanced-usage.md
---

# Usage

The package has three artisan commands and two HTTP endpoints. Monitors themselves are Eloquent models, so the command and the model can both create them, and Eloquent changes or removes them.

## Managing monitors

Create a monitor with the artisan command:

```bash
php artisan cron-monitor:create "Nightly invoice export" \
  --description="Exports paid invoices to the accounting system" \
  --frequency=1440 \
  --grace=10 \
  --timezone="Europe/Vienna"
```

The command prints the hash, the ping URL, and the next due date. `--cron="0 2 * * *"` uses a calendar schedule instead of the frequency, and `--disabled` creates the monitor paused. Names are not unique; the hash identifies the monitor.

The model is also available when you need to set attributes the command does not expose:

```php
use JkOster\CronMonitor\Models\CronMonitor;

$monitor = CronMonitor::create([
    'name' => 'Nightly invoice export',
    'description' => 'Exports paid invoices to the accounting system',
    'enabled' => true,
    'frequency_in_minutes' => 1440,
    'grace_period_in_minutes' => 10,
    'timezone' => 'Europe/Vienna',
]);
```

Use a cron expression instead of a frequency when the job runs on a calendar schedule:

```php
$monitor = CronMonitor::create([
    'name' => 'Nightly invoice export',
    'cron_expression' => '0 2 * * *',
    'grace_period_in_minutes' => 10,
    'timezone' => 'Europe/Vienna',
]);
```

The expression is validated when it is used, not when the row is saved. An invalid expression falls back to `frequency_in_minutes`. The [sync-file command](/advanced-usage.md#syncing-monitors-from-a-file) validates expressions before saving.

Pause, resume, list, and delete with normal Eloquent calls:

```php
$monitor->update(['enabled' => false]);
$monitor->update(['enabled' => true]);

$monitors = CronMonitor::orderBy('name')->get();

$monitor->delete();
```

The migration and every column are listed in the [table schema](/advanced-usage.md#cron_monitors-table).

## Ping endpoints

The routes are registered under `cron-monitor.api.prefix`, which defaults to `cron-monitor`. They are not inside the `web` or `api` middleware group. Only `cron-monitor.api.middleware` applies.

| Method | Path | Meaning |
| --- | --- | --- |
| `GET`, `POST` | `/cron-monitor/ping/{hash}` | Reads `status` from the request input. Defaults to `success`. |
| `GET`, `POST` | `/cron-monitor/ping/{hash}/{status}` | Uses the status from the path. |
| `GET` | `/cron-monitor/status/{hash}` | Returns the current monitor status. |

The status segment is case-insensitive. These values are accepted:

| Ping status | Effect |
| --- | --- |
| `success` | Sets the monitor to `up` and recalculates the next due date. |
| `error` | Sets the monitor to `down` and records a failure reason. |
| `started` | Sets the monitor to `started` and sets the next due date to now plus the grace period. |
| `unknown` | Sets the monitor to `unknown` and records a failure reason. The health check that runs after the ping can mark it down when the old due date has passed. |

A successful ping:

```bash
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000"
```

The response is the status after the health check:

```json
{"message":"pong","status":"up"}
```

A failure ping with a plain text reason:

```bash
curl -fsS -X POST "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000/error" \
  -H "Content-Type: text/plain" \
  --data "Invoice export failed: upstream API returned 503"
```

The failure reason is chosen in this order:

1. The raw request body, when it is not empty.
2. The `reason` input.
3. The `message` input.
4. `application sent error ping`.

The raw body wins over `reason` and `message`. Send the reason as plain text, or leave the body empty and pass `reason` as a query or form field:

```bash
curl -fsS -X POST "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000/error?reason=Import+timed+out"
```

A long job can report its start and finish:

```bash
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000/started"
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000"
```

Read the status without changing it:

```bash
curl -fsS "https://example.com/cron-monitor/status/6f1c2f7a-0000-0000-0000-000000000000"
```

```json
{"message":"up"}
```

An unknown hash returns HTTP 404 with `{"message":"not found"}` on both the ping route and the status route. An invalid ping status returns HTTP 400 with `{"message":"Invalid ping status received: <status>"}`.

## Monitor statuses

`JkOster\CronMonitor\Models\Enums\CronMonitorStatus` holds the stored status values:

| Constant | Value | Meaning |
| --- | --- | --- |
| `UP` | `up` | The last ping was a success. |
| `DOWN` | `down` | An error ping arrived, or the due date passed without a ping. |
| `STARTED` | `started` | The job reported its start and is inside the grace period. |
| `UNKNOWN` | `unknown` | No ping has arrived, or the job explicitly reported unknown. |

`JkOster\CronMonitor\Models\Enums\IncomingPingStatus` holds the values a ping can send:

| Constant | Value |
| --- | --- |
| `SUCCESS` | `success` |
| `ERROR` | `error` |
| `STARTED` | `started` |
| `UNKNOWN` | `unknown` |

The stored status and the ping status are separate columns: `status` and `last_ping_status`.

## Events

All three events implement `ShouldBroadcast` and `ShouldQueue`. They broadcast on private channels. Listeners run on the queue, so a queue worker has to be running for them to execute.

| Event | When it fires | Payload | Channel |
| --- | --- | --- | --- |
| `IncomingPingReceivedEvent` | On every accepted ping, before the status update | `CronMonitor $monitor`, `string $status`, `array $requestData`, `?string $ip` | `croncheck.pinged.{monitor.id}` |
| `CronCheckFailedEvent` | When a monitor changes to `down` through an error ping, or when the health check finds an expired monitor | `CronMonitor $monitor`, `?array $requestData` | `croncheck.failed.{monitor.id}` |
| `CronCheckRecoveredEvent` | When a success ping moves a monitor from `down` to `up` and `last_check_failed_date` is set | `CronMonitor $monitor`, `Period $downtimePeriod`, `?array $requestData` | `croncheck.recovered.{monitor.id}` |

`Period` exposes `duration()` and `toText()`. The recovered event uses it for the downtime in the notification text.

## Notifications

The config maps a notification class to its channels:

```php
'notifications' => [
    \JkOster\CronMonitor\Notifications\Notifications\CronCheckFailed::class => ['slack', 'mail'],
    \JkOster\CronMonitor\Notifications\Notifications\CronCheckRecovered::class => ['slack', 'mail'],
],
```

Set the array to `[]` to disable a notification. `mail` reads `notifications.mail.to`. `slack` reads `notifications.slack.webhook_url`, which defaults to `CRON_MONITOR_SLACK_WEBHOOK_URL`.

`CronCheckFailed::isStillRelevant()` returns true only while the monitor is `down`. `CronCheckRecovered::isStillRelevant()` returns true only while it is `up`. `notifications.date_format` controls dates in the message text.

`NotificationsEventHandler` maps `CronCheckFailedEvent` to `CronCheckFailed` and `CronCheckRecoveredEvent` to `CronCheckRecovered`, then sends the matching notification to `notifications.notifiable`. To customize the message, configure a class that extends the shipped notification for the event. An empty channel array still disables that notification.

Custom notifications are covered in [Advanced usage](/advanced-usage.md#custom-notifications).
