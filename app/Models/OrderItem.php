<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'product_name', 'fulfillment_type', 'quantity', 'unit_price', 'subtotal', 'customization', 'customization_reference_path', 'requested_completion_date', 'preparation_days', 'stock_reserved'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'subtotal' => 'decimal:2', 'customization' => 'array', 'requested_completion_date' => 'date'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
