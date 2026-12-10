<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'metadata', 'ip_address'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function getTranslatedActionAttribute(): string
    {
        $key = 'activity.actions.'.str_replace('.', '_', $this->action);

        return trans()->has($key) ? __($key) : __('activity.actions.unknown');
    }

    public function getIconAttribute(): string
    {
        return match (strstr($this->action, '.', true)) {
            'order' => 'receipt',
            'product' => 'box',
            'seller' => 'store',
            'user' => 'users',
            default => 'history',
        };
    }

    public function getTranslatedDetailsAttribute(): string
    {
        $metadata = $this->metadata ?? [];

        if (array_key_exists('status', $metadata)) {
            $statusKey = 'messages.'.$metadata['status'];
            $status = trans()->has($statusKey) ? __($statusKey) : (string) $metadata['status'];

            return __('activity.details.status', ['status' => $status]);
        }

        if (array_key_exists('verified', $metadata)) {
            return $metadata['verified'] ? __('activity.details.verified') : __('activity.details.unverified');
        }

        if (array_key_exists('is_available', $metadata)) {
            return $metadata['is_available'] ? __('activity.details.available') : __('activity.details.unavailable');
        }

        return __('activity.details.not_available');
    }
}
