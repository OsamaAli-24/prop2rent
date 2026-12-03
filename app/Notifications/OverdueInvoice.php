<?php

namespace App\Notifications;

use App\Models\Bill;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OverdueInvoice extends Notification
{
    public function __construct(public Bill $bill) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Payment reminder for invoice #'.$this->bill->id)
            ->line('Your '.$this->bill->month.' invoice was due on '.$this->bill->due_date.'.')
            ->line('Outstanding balance: Rs. '.number_format($this->bill->balance()).'.')
            ->action('Open your tenant portal', route('dashboard'));
    }
}
