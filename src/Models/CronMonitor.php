<?php

declare(strict_types=1);

namespace JkOster\CronMonitor\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use JkOster\CronMonitor\Models\Enums\CronMonitorStatus;
use JkOster\CronMonitor\Models\Presenters\CronMonitorPresenter;
use JkOster\CronMonitor\Models\Traits\SupportsCronHealthCheck;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $enabled
 * @property string $hash
 * @property string $status
 * @property string|null $cron_expression
 * @property string $timezone
 * @property Carbon|null $next_due_date
 * @property int|null $frequency_in_minutes
 * @property int|null $grace_period_in_minutes
 * @property Carbon|null $last_check_date
 * @property Carbon|null $last_check_failed_date
 * @property Carbon|null $status_last_change_date
 * @property string|null $failure_reason
 * @property string $last_ping_status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CronMonitor extends Model
{
    use CronMonitorPresenter;
    use HasFactory;
    use SupportsCronHealthCheck;

    protected $fillable = [
        'name',
        'description',
        'enabled',
        'hash',
        'status',
        'frequency_in_minutes',
        'cron_expression',
        'next_due_date',
        'grace_period_in_minutes',
        'last_check_date',
        'last_check_failed_date',
        'failure_reason',
        'status_last_change_date',
        'last_ping_status',
        'timezone',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'last_check_date' => 'datetime',
        'last_check_failed_date' => 'datetime',
        'status_last_change_date' => 'datetime',
        'next_due_date' => 'datetime',
    ];

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    public function isHealthy(): bool
    {
        if ($this->enabled && in_array($this->status, [CronMonitorStatus::DOWN, CronMonitorStatus::UNKNOWN])) {
            return false;
        }

        return true;
    }

    /**
     *  Setup model event hooks
     */
    public static function boot(): void
    {
        parent::boot();

        self::creating(function (CronMonitor $model) {
            if (empty($model->hash)) {
                $model->hash = (string) Str::uuid();
            }

            if (empty($model->timezone)) {
                $model->timezone = (string) config('cron-monitor.timezone', 'UTC');
            }
        });
    }
}
