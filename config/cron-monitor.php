<?php

use JkOster\CronMonitor\Models\CronMonitor;
use JkOster\CronMonitor\Notifications\Notifiable;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckFailed;
use JkOster\CronMonitor\Notifications\Notifications\CronCheckRecovered;

// config for JkOster/CronMonitor
return [
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'api' => [
        'enabled' => true,
        'prefix' => 'cron-monitor',
        'middleware' => [],
    ],

    /*
     * You can get notified when specific events occur. Out of the box you can use 'mail'
     * and 'slack'. Of course you can also specify your own notification classes.
     */
    'notifications' => [

        'enabled' => true,

        'notifications' => [
            CronCheckFailed::class => ['slack', 'mail'],
            CronCheckRecovered::class => ['slack', 'mail'],
        ],

        'mail' => [
            'to' => ['your@email.com'],
        ],

        'slack' => [
            'webhook_url' => env('CRON_MONITOR_SLACK_WEBHOOK_URL', ''),
        ],

        /*
         * Here you can specify the notifiable to which the notifications should be sent. The default
         * notifiable will use the variables specified in this config file.
         */
        'notifiable' => Notifiable::class,

        /*
         * The date format used in notifications.
         */
        'date_format' => 'd/m/Y',
    ],

    /*
     * To add or modify behaviour to the Monitor model you can specify your
     * own model here. The only requirement is that it should extend
     * `JkOster\CronMonitor\Models\CronMonitor`.
     */
    'monitor_model' => CronMonitor::class,
];
