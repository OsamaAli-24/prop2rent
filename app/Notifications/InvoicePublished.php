<?php

namespace App\Notifications;

use App\Models\Bill;
use App\Models\User;
use App\Services\WorkspaceAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoicePublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Bill $bill) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return config('app.billing_email_enabled') && app(WorkspaceAccess::class)->tenantMayReceiveInvoice($notifiable, $this->bill);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your '.$this->bill->month.' invoice is ready')
            ->line('Invoice #'.$this->bill->id.' totals Rs. '.number_format($this->bill->total).'.')
            ->line('Due date: '.$this->bill->due_date.'.')
            ->action('Open your tenant portal', route('dashboard'));
    }
}
