<?php

use App\Actions\TransitionOrderStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-deposits', function (TransitionOrderStatus $transition) {
    Order::where('status', OrderStatus::New)
        ->where('payment_method', 'deposit_on_delivery')
        ->whereNull('deposit_confirmed_at')
        ->where('order_date', '<=', now()->subDay())
        ->eachById(fn (Order $order) => $transition->execute($order, OrderStatus::Cancelled, null));
})->purpose('Cancel expired unpaid orders and release reserved quantities');

Schedule::command('orders:expire-deposits')->everyFiveMinutes()->withoutOverlapping();
