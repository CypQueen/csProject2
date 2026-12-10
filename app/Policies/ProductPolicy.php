<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function before(User $user): ?bool
    {
        return $user->role->value === 'admin' ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->role->value === 'seller';
    }

    public function create(User $user): bool
    {
        return $user->role->value === 'seller';
    }

    public function view(User $user, Product $product): bool
    {
        return $user->role->value === 'seller' && $product->seller_id === $user->id;
    }

    public function update(User $user, Product $product): bool
    {
        return $user->role->value === 'seller' && $product->seller_id === $user->id;
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
