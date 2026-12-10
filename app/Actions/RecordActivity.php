<?php

namespace App\Actions;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordActivity
{
    public function execute(?User $actor, string $action, ?Model $subject = null, array $metadata = []): ActivityLog
    {
        return ActivityLog::create(['user_id' => $actor?->id, 'action' => $action, 'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(), 'metadata' => $metadata ?: null, 'ip_address' => request()->ip()]);
    }
}
