<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function before(User $user): ?bool
    {
        return $user->role->value === 'admin' ? true : null;
    }

    public function view(User $user, Order $order): bool
    {
        return $order->customer_id === $user->id || $order->seller_id === $user->id;
    }

    public function update(User $user, Order $order): bool
    {
        if ($user->role->value === 'customer') {
            return $order->customer_id === $user->id && $order->status->value === 'new' && ! $order->deposit_confirmed_at;
        }

        return $user->role->value === 'seller' && $order->seller_id === $user->id;
    }
}
