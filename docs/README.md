---
type: Guide
title: "Getting started"
description: "Install the cron monitor package, publish its config and migration, and send the first ping."
home: true
heroText: "Cron Monitor for laravel"
tagline: "Know when a cron job did not run, and when it came back."
actions:
  - text: Get started
    link: "/overview.md"
    type: primary
  - text: API reference
    link: "/reference.md"
    type: secondary
features:
  - title: One URL per job
    details: "A cron job sends a GET or POST request to a ping URL. Success, error, started, and unknown are separate states."
  - title: Schedule aware
    details: "Set a frequency in minutes or a cron expression. The next due date is recalculated after every ping."
  - title: Mail and Slack
    details: "Notification classes and channels are configured per event in config/cron-monitor.php."
footer: "Made with ❤️ by <a href='https://jakobosterberger.com'>Jakob Osterberger</a> (c) 2024"
footerHtml: true
next:
  text: How it works
  link: /overview.md
resource: config/cron-monitor.php
tags: [installation, getting-started]
timestamp: 2026-12-03T00:00:00+01:00
---

# Getting started

This package watches cron jobs that run outside your laravel application. The job calls one URL when it finishes. A scheduled command checks whether the next ping arrived and marks the monitor as down when it did not.

The [overview](/overview.md) explains the ping and health check flow. The [usage guide](/usage.md) lists every endpoint and status.

## Requirements

* PHP 8.1 or newer
* laravel 10 or 11
* A database table for monitors

## Installation

```bash
composer require jk-oster/laravel-cron-monitor
```

Publish the config file and the migration, then migrate:

```bash
php artisan vendor:publish --tag=config
php artisan vendor:publish --tag=migrations
php artisan migrate
```

The package migration is a `.php.stub` file, so it has to be published before it can run.

## Configuration

The published file is `config/cron-monitor.php`. It sets the API prefix, the notification channels, and the model. Set `notifications.mail.to` and the Slack webhook before you enable those channels.

```php
'api' => [
    'enabled' => true,
    'prefix' => 'cron-monitor',
    'middleware' => [],
],
```

The [configuration reference](/advanced-usage.md#configuration) lists every key.

## Quick start

Create a monitor:

```php
use JkOster\CronMonitor\Models\CronMonitor;

$monitor = CronMonitor::create([
    'name' => 'Nightly invoice export',
    'frequency_in_minutes' => 1440,
    'grace_period_in_minutes' => 10,
    'timezone' => 'Europe/Vienna',
]);
```

Ping it when the job succeeds:

```bash
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000"
```

Schedule the health check:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('cron-monitor:process-checks')->everyMinute();
```

The scheduler has to run for the check to happen. On laravel 10, put the same command in `app/Console/Kernel.php` instead.

## Next steps

* [How it works](/overview.md) covers hashes, due dates, statuses, and failure reasons.
* [Usage](/usage.md) covers the ping endpoints, events, and notifications.
* [Advanced usage](/advanced-usage.md) covers the JSON sync file, the table schema, and custom models.
* [API reference](/reference.md) lists classes, methods, and commands.
