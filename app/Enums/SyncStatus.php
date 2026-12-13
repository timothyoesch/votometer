<?php

namespace App\Enums;

enum SyncStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    // Also used when the data was written but a roster check failed (stats.health).
    case Failed = 'failed';

    public function label(): string
    {
        return __("parliament.sync.statuses.{$this->value}");
    }

    public function color(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }
}
