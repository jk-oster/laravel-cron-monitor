---
type: Guide
title: "Advanced usage"
description: "Sync monitors from JSON, inspect the table, replace the model, protect the ping routes, and read every config key."
resource: src/Commands/SyncFile.php
tags: [advanced, configuration, sync, database]
timestamp: 2026-12-03T00:00:00+01:00
editLink: true
prev:
  text: Usage
  link: /usage.md
next:
  text: API reference
  link: /reference.md
---

# Advanced usage

Most projects create a handful of monitors with the model. Large installations can keep the monitor definitions in a JSON file and sync them with one command.

## Syncing monitors from a file

```bash
php artisan cron-monitor:sync-file monitors.json
```

The command reads a top-level JSON array. Each object is passed to `fill()` on a monitor found by `hash`. The command validates every `cron_expression` before it writes anything. An invalid expression throws `CannotSaveMonitor` with the expression in the message.

Invalid JSON decodes to `null`, which `collect()` turns into an empty list. With `--delete-missing`, that empty list removes every monitor. Check the file before you run the command in production.

```json
[
  {
    "hash": "6f1c2f7a-0000-0000-0000-000000000000",
    "name": "Nightly invoice export",
    "description": "Exports paid invoices to the accounting system",
    "enabled": true,
    "cron_expression": "0 2 * * *",
    "timezone": "Europe/Vienna",
    "grace_period_in_minutes": 10
  },
  {
    "hash": "8a2d4b1c-0000-0000-0000-000000000000",
    "name": "Hourly stock sync",
    "enabled": true,
    "frequency_in_minutes": 60,
    "grace_period_in_minutes": 5,
    "timezone": "Europe/Vienna"
  }
]
```

`hash` is required in practice. The command reads `$monitorAttributes['hash']` without checking it, so an entry without a hash triggers a PHP warning and is inserted as a new row with a generated hash.

### Accepted fields

| Field | Type | Notes |
| --- | --- | --- |
| `hash` | string | Required in practice. Used to find an existing row; a missing value creates a row with a generated hash. |
| `name` | string | Defaults to `New CronMonitor` on insert. |
| `description` | string, null | |
| `enabled` | boolean | Defaults to `true` on insert. |
| `status` | string | One of `up`, `down`, `started`, `unknown`. |
| `cron_expression` | string, null | Validated with `Cron\CronExpression::isValidExpression()`. |
| `timezone` | string | Defaults to `UTC` on insert. |
| `next_due_date` | date string | |
| `frequency_in_minutes` | integer | Defaults to `60` on insert. |
| `grace_period_in_minutes` | integer | Defaults to `5` on insert. |
| `last_check_date` | date string, null | |
| `last_check_failed_date` | date string, null | |
| `status_last_change_date` | date string | |
| `failure_reason` | string, null | |
| `last_ping_status` | string | One of `success`, `error`, `started`, `unknown`. |

Do not send `public`. It is in the model's `$fillable` list, but the migration has no `public` column, so an insert or update that includes it fails at the database.

### New rows and hashes

The command uses `CronMonitor::firstOrNew(['hash' => ...])`. On insert, the model's `creating` hook replaces the attribute with a fresh UUID. A file entry that does not match an existing row is therefore inserted with a different hash than the one in the file. The next run cannot match that row either, so it inserts another one. Check the table after the first run and use the generated hashes, or create the rows before you start syncing. See [Known issues](/reference.md#known-issues).

The command writes the base `JkOster\CronMonitor\Models\CronMonitor`, not the model in `monitor_model`.

### Deleting missing monitors

```bash
php artisan cron-monitor:sync-file monitors.json --delete-missing
```

Without the flag, rows that are not in the file stay untouched. With the flag, the command loads every row with `CronMonitor::all()` and deletes each one whose `hash` is not present in the file. Disabled rows are deleted too. There is no confirmation prompt. The command prints one line per deleted monitor.

## `cron_monitors` table

The published migration creates this table:

| Column | Type | Default | Notes |
| --- | --- | --- | --- |
| `id` | bigint unsigned | auto increment | |
| `name` | varchar | `New CronMonitor` | |
| `description` | varchar, nullable | `null` | |
| `enabled` | boolean | `true` | Disabled monitors are skipped by the health check. |
| `hash` | varchar, unique | none | UUID assigned by the model. |
| `status` | varchar | `unknown` | `CronMonitorStatus` value. |
| `cron_expression` | varchar, nullable | `null` | Used after the first ping. |
| `timezone` | varchar | `UTC` | Used for due date calculations and timestamps. |
| `next_due_date` | timestamp | `now()` | The health check marks the monitor down after this date. |
| `frequency_in_minutes` | integer | `60` | Used when no cron expression applies. |
| `grace_period_in_minutes` | integer | `5` | Window after a `started` ping. |
| `last_check_date` | timestamp, nullable | `null` | Updated by every accepted ping. |
| `last_check_failed_date` | timestamp, nullable | `null` | Set when the monitor goes down. |
| `status_last_change_date` | timestamp | `now()` | Updated when `status` changes. |
| `failure_reason` | text, nullable | `null` | Body or message from a failure ping, or the missed-check text. |
| `last_ping_status` | varchar | `unknown` | `IncomingPingStatus` value. |
| `created_at`, `updated_at` | timestamp, nullable | `null` | |

The migration file is `database/migrations/create_cron_monitors_table.php.stub` in the package. Publish it with `php artisan vendor:publish --tag=migrations` before migrating.

## Custom notifications

The config maps notification classes to channels:

```php
'notifications' => [
    App\Notifications\CronJobFailed::class => ['mail', 'slack'],
],
```

An empty array disables the notification. A custom class should extend `JkOster\CronMonitor\Notifications\BaseNotification` and implement the channel methods it needs, such as `toMail()` and `toSlack()`. The default classes are `CronCheckFailed` and `CronCheckRecovered`.

`notifications.notifiable` resolves the object that receives the notification. The default `Notifiable` reads the mail recipient and Slack webhook from the config. Replace it when you need a user model or a different routing rule.

The handler is currently broken for the shipped classes. It matches `class_basename($event)` against `class_basename($notificationClass)`, so `CronCheckFailedEvent` is compared with `CronCheckFailed`, and it calls `setEvent()` on the notification, which the classes do not define. Test any custom notification with a real failure before you depend on it, or listen to the events directly:

```php
use Illuminate\Support\Facades\Event;
use JkOster\CronMonitor\Events\CronCheckFailedEvent;

Event::listen(CronCheckFailedEvent::class, function (CronCheckFailedEvent $event) {
    // Send your own alert.
});
```

## Custom model

Set `monitor_model` to a class that extends `JkOster\CronMonitor\Models\CronMonitor`:

```php
'monitor_model' => App\Models\CronMonitor::class,
```

`CronMonitorRepository` uses the configured class for every query. `SyncFile` does not; it uses the base model. If you rely on the sync command, keep the additional behavior in the base table or extend the command.

## Protecting the ping routes

`cron-monitor.api.middleware` is applied to both ping routes and the status route. The routes are not in the `web` group, so there is no CSRF token check. They are not in the `api` group either, so there is no default throttling.

Add the middleware you need:

```php
'api' => [
    'enabled' => true,
    'prefix' => 'cron-monitor',
    'middleware' => ['throttle:60,1'],
],
```

For authentication, add your guard, for example `auth:sanctum`, and send the token from the cron job. For a shared secret, write a small middleware that checks a header or a signature and add its class to the array.

The config is read when the service provider registers the routes. Run `php artisan config:cache` again after you change it.

## Configuration

The published file is `config/cron-monitor.php`.

| Key | Default | Notes |
| --- | --- | --- |
| `base_url` | `env('APP_URL')` | Stored only. The package does not read it at runtime. |
| `timezone` | `env('APP_TIMEZONE', 'UTC')` | Stored only. Each monitor uses its `timezone` column. |
| `api.enabled` | `true` | Registers the ping and status routes. |
| `api.prefix` | `cron-monitor` | Path prefix for both routes. |
| `api.middleware` | `[]` | Middleware applied to both routes. |
| `notifications.enabled` | `true` | Subscribes the notification handler to the events. |
| `notifications.notifications` | `CronCheckFailed` and `CronCheckRecovered`, both `['slack', 'mail']` | Map of notification class to channels. |
| `notifications.mail.to` | `['your@email.com']` | Recipients for the mail channel. |
| `notifications.slack.webhook_url` | `env('CRON_MONITOR_SLACK_WEBHOOK_URL', '')` | Incoming webhook for the Slack channel. |
| `notifications.notifiable` | `JkOster\CronMonitor\Notifications\Notifiable` | Object that receives the notification. |
| `notifications.date_format` | `d/m/Y` | Date format in notification text. |
| `monitor_model` | `JkOster\CronMonitor\Models\CronMonitor` | Must extend the base model. |

`BaseNotification` also reads `notifications.location`, but the published config does not define it. Leave it out unless you add it yourself.
