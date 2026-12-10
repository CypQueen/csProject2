<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Services\OrderDeposit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['order_number', 'customer_id', 'seller_id', 'order_date', 'total_amount', 'status', 'delivery_address', 'delivery_phone', 'customer_note', 'payment_method', 'deposit_amount', 'deposit_confirmed_at', 'deposit_reference'];

    protected function casts(): array
    {
        return ['order_date' => 'datetime', 'total_amount' => 'decimal:2', 'status' => OrderStatus::class, 'deposit_amount' => 'decimal:2', 'deposit_confirmed_at' => 'datetime'];
    }

    public function requiresDeposit(): bool
    {
        return $this->payment_method === 'deposit_on_delivery';
    }

    public function awaitsDeposit(): bool
    {
        return $this->requiresDeposit() && $this->deposit_confirmed_at === null;
    }

    public function depositDeadline()
    {
        return $this->order_date->copy()->addDay();
    }

    public function balanceOnDelivery(): string
    {
        return OrderDeposit::format(OrderDeposit::halalas($this->total_amount) - OrderDeposit::halalas($this->deposit_amount));
    }

    public function statusLabel(): string
    {
        return $this->status === OrderStatus::New && $this->awaitsDeposit()
            ? __('payments.awaiting')
            : __('messages.'.$this->status->value);
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories()
    {
        return $this->hasMany(OrderStatusHistory::class)->oldest();
    }

    public function getRouteKeyName()
    {
        return 'order_number';
    }
}
