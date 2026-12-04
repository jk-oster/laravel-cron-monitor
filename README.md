# laravel Cron Monitor

I built this package to watch cron jobs that run outside a laravel application. Each job calls a ping URL when it finishes. If the ping is late, `cron-monitor:process-checks` marks the monitor as down and the package can send mail or Slack alerts.

Inspired by [spatie/uptime-monitor](https://github.com/spatie/laravel-uptime-monitor).

[![Latest Version on Packagist](https://img.shields.io/packagist/v/jk-oster/laravel-cron-monitor.svg?style=flat-square)](https://packagist.org/packages/jk-oster/laravel-cron-monitor)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/jk-oster/laravel-cron-monitor/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/jk-oster/laravel-cron-monitor/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/jk-oster/laravel-cron-monitor/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/jk-oster/laravel-cron-monitor/actions?query=workflow%3A%22Fix+PHP+code+style+issues%22+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/jk-oster/laravel-cron-monitor.svg?style=flat-square)](https://packagist.org/packages/jk-oster/laravel-cron-monitor)

## Requirements

* PHP 8.3 or newer
* laravel 13
* A database connection for the `cron_monitors` table
* A Slack webhook URL only if you enable the Slack channel

`laravel/slack-notification-channel` is pulled in by Composer. The package ships notification classes for mail and Slack.

## Installation

```bash
composer require jk-oster/laravel-cron-monitor
```

The service provider is registered by package discovery. Publish the config file and the migration, then migrate:

```bash
php artisan vendor:publish --tag=config
php artisan vendor:publish --tag=migrations
php artisan migrate
```

The migration in the package is a `.php.stub` file. `loadMigrationsFrom` does not pick it up, so publish it before running `php artisan migrate`.

The config lives at `config/cron-monitor.php`. Slack reads `CRON_MONITOR_SLACK_WEBHOOK_URL`. The mail recipient is set in `notifications.mail.to`. `timezone` is the default for monitors created without their own timezone and the fallback for due-date calculations.

## Create a monitor

Create a monitor with the artisan command:

```bash
php artisan cron-monitor:create "Nightly invoice export" \
  --description="Exports paid invoices" \
  --frequency=1440 \
  --grace=10 \
  --timezone="Europe/Vienna"
```

The command prints the hash, the ping URL, and the next due date. Use `--cron="0 2 * * *"` instead of `--frequency` for a calendar schedule, and `--disabled` to create the monitor paused.

You can also create the model directly:

```php
use JkOster\CronMonitor\Models\CronMonitor;

$monitor = CronMonitor::create([
    'name' => 'Nightly invoice export',
    'frequency_in_minutes' => 1440,
    'grace_period_in_minutes' => 10,
    'timezone' => 'Europe/Vienna',
]);

echo url("/cron-monitor/ping/{$monitor->hash}");
```

The model assigns a UUID to `hash` in its `creating` hook. The URL prefix comes from `cron-monitor.api.prefix`, which defaults to `cron-monitor`.

## Ping from the cron job

Call the URL when the job succeeds. A GET request without a status segment counts as `success`:

```bash
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000"
```

Send a failure with a reason. The raw request body becomes `failure_reason`:

```bash
curl -fsS -X POST "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000/error" \
  -H "Content-Type: text/plain" \
  --data "Invoice export failed: upstream API returned 503"
```

For a long job, send `started` at the beginning and `success` at the end:

```bash
curl -fsS "https://example.com/cron-monitor/ping/6f1c2f7a-0000-0000-0000-000000000000/started"
```

The [usage guide](docs/usage.md) lists every status and response.

## Schedule the health check

Run the check every minute. Add it to `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('cron-monitor:process-checks')->everyMinute();
```

The scheduler itself has to run. Use `php artisan schedule:work` locally and the usual cron entry in production.

## Commands

| Command | What it does |
| --- | --- |
| `cron-monitor:create <name> [options]` | Creates a monitor and prints its hash and ping URL. Options: `--description`, `--frequency`, `--grace`, `--cron`, `--timezone`, `--disabled`. |
| `cron-monitor:process-checks [--force]` | Checks enabled monitors that are due and marks late monitors as down. `--force` also checks monitors that are not due or already down. |
| `cron-monitor:sync-file <path> [--delete-missing]` | Creates or updates monitors from a JSON file. A supplied `hash` is preserved. Invalid JSON aborts without changes. `--delete-missing` removes rows whose hash is not in the file. |

## Configuration

The config file is small. The [configuration reference](docs/advanced-usage.md#configuration) lists every key and its default. The main switches are:

* `api.enabled`, `api.prefix`, and `api.middleware` control the ping and status routes.
* `notifications.notifications` maps a notification class to its channels. An empty array disables that event.
* `monitor_model` lets you replace the model. It must extend `JkOster\CronMonitor\Models\CronMonitor`.

## Testing and development

```bash
composer install
composer test        # Pest
composer analyse     # PHPStan with Larastan
composer format      # Pint
```

The docs site uses VuePress:

```bash
npm install
npm run docs:dev
npm run docs:build
```

## Documentation

* [Getting started](docs/README.md)
* [How it works](docs/overview.md)
* [Usage](docs/usage.md)
* [Advanced usage](docs/advanced-usage.md)
* [API reference](docs/reference.md)

## Changelog

See [CHANGELOG](CHANGELOG.md).

## Credits

* [Jakob Osterberger](https://github.com/jk-oster)
* [All Contributors](https://github.com/jk-oster/laravel-cron-monitor/graphs/contributors)

## License

The MIT License. See [LICENSE.md](LICENSE.md).
