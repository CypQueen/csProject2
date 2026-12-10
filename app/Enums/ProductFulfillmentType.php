<?php

namespace App\Enums;

enum ProductFulfillmentType: string
{
    case ReadyStock = 'ready_stock';
    case MadeToOrder = 'made_to_order';
    case Preorder = 'preorder';

    public function requiresStock(): bool { return $this === self::ReadyStock; }
}
