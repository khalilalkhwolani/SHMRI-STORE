<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderConfirmationGuestNotification extends Notification
{
    public function __construct(private readonly Order $order) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The guest access token is deliberately never emailed/logged; it is
        // shown once on the confirmation page and can be reissued by admin.
        return (new MailMessage)
            ->subject('تأكيد طلبك '.$this->order->public_reference)
            ->line('شكرًا لك. تم استلام طلبك برقم مرجعي '.$this->order->public_reference.'.')
            ->line('الإجمالي: '.$this->order->total.' '.$this->order->currency)
            ->line('احتفظ برمز تتبع الطلب المعروض في صفحة تأكيد الطلب لمتابعة حالته.');
    }
}
