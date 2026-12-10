<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderStatusChangedNotification;
use App\Notifications\MarketplaceEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionOrderStatus
{
    public function execute(Order $order, OrderStatus $next, ?User $actor): Order
    {
        return DB::transaction(function () use ($order, $next, $actor) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($actor === null && ($next !== OrderStatus::Cancelled || $order->status !== OrderStatus::New
                || ! $order->awaitsDeposit() || now()->lt($order->depositDeadline()))) {
                return $order;
            }
            if (! $order->status->canTransitionTo($next)) {
                throw ValidationException::withMessages(['status' => __('messages.invalid_transition')]);
            }
            if ($next === OrderStatus::Processing && $order->awaitsDeposit()) {
                throw ValidationException::withMessages(['status' => __('payments.required')]);
            }
            if ($next === OrderStatus::Cancelled && $actor?->id === $order->customer_id
                && ($order->status !== OrderStatus::New || $order->deposit_confirmed_at)) {
                throw ValidationException::withMessages(['status' => __('messages.invalid_transition')]);
            }
            if ($next === OrderStatus::Cancelled) {
                $reserved = $order->items()->where('stock_reserved', true)->whereNotNull('product_id')
                    ->orderBy('product_id')->get()->groupBy('product_id');
                foreach ($reserved as $productId => $items) {
                    Product::withTrashed()->whereKey($productId)->increment('quantity', $items->sum('quantity'));
                }
            }
            $order->update(['status' => $next]);
            $order->histories()->create(['changed_by' => $actor?->id, 'status' => $next]);
            if ($actor === null) {
                $order->customer->notify(new MarketplaceEventNotification('payments.expired_notice', route('customer.orders.show', $order)));
                app(RecordActivity::class)->execute(null, 'order.deposit_expired', $order);
            } else {
                $order->customer->notify(new OrderStatusChangedNotification($order));
                app(RecordActivity::class)->execute($actor, 'order.status_changed', $order, ['status' => $next->value]);
            }

            return $order;
        }, 3);
    }
}
