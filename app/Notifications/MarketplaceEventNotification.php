<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
class MarketplaceEventNotification extends Notification
{
    use Queueable;
    public function __construct(public string $messageKey, public string $url, public array $context = []) {}
    public function via(object $notifiable): array { return ['database']; }
    public function toArray(object $notifiable): array { return ['message_key'=>$this->messageKey,'url'=>$this->url] + $this->context; }
}
