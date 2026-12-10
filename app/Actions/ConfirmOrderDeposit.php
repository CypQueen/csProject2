<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\MarketplaceEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmOrderDeposit
{
    public function execute(Order $order, User $seller, string $reference): void
    {
        DB::transaction(function () use ($order, $seller, $reference) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            abort_unless($order->seller_id === $seller->id && $seller->role->value === 'seller', 403);

            if ($order->status !== OrderStatus::New || ! $order->awaitsDeposit() || now()->gte($order->depositDeadline())) {
                throw ValidationException::withMessages(['deposit_reference' => __('payments.cannot_confirm')]);
            }

            $order->update(['deposit_confirmed_at' => now(), 'deposit_reference' => $reference]);
            app(RecordActivity::class)->execute($seller, 'order.deposit_confirmed', $order);
            $order->customer->notify(new MarketplaceEventNotification(
                'payments.confirmed', route('customer.orders.show', $order),
            ));
        }, 3);
    }
}
