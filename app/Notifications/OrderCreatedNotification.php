<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderCreatedNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order, public string $audience) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['order_number' => $this->order->order_number, 'order_id' => $this->order->id, 'message_key' => $this->audience === 'seller' ? 'notifications.new_order' : 'notifications.order_created', 'url' => $this->audience === 'seller' ? route('seller.orders.show', $this->order) : route('customer.orders.show', $this->order)];
    }
}
