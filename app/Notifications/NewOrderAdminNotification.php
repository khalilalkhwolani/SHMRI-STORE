<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrderAdminNotification extends Notification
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
        return (new MailMessage)
            ->subject('طلب جديد '.$this->order->public_reference)
            ->line('وصل طلب ضيف جديد برقم مرجعي '.$this->order->public_reference.'.')
            ->line('الإجمالي: '.$this->order->total.' '.$this->order->currency)
            ->line('راجع الطلب من لوحة التحكم (الطلبات).');
    }
}
