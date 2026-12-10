<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['user_id', 'product_id', 'quantity', 'customization', 'customization_reference_path', 'requested_completion_date', 'configuration_hash'];

    protected function casts(): array
    {
        return ['customization' => 'array', 'requested_completion_date' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
