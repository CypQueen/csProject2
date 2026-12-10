<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderStatusChangedNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['order_number' => $this->order->order_number, 'order_id' => $this->order->id, 'status' => $this->order->status->value, 'message_key' => 'notifications.status_changed', 'url' => route('customer.orders.show', $this->order)];
    }
}
