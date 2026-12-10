<?php

namespace App\Enums;

enum OrderStatus: string
{
    case New = 'new';
    case Processing = 'processing';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::New => in_array($next, [self::Processing, self::Cancelled], true),
            self::Processing => in_array($next, [self::Delivered, self::Cancelled], true),
            default => false,
        };
    }
}
