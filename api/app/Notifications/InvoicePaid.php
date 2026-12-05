<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InvoicePaid extends Notification
{
    use Queueable;

    public function __construct(public Invoice $invoice) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'key' => 'invoice.paid',
            'invoice_id' => $this->invoice->id,
            'number' => $this->invoice->number,
            'amount' => (float) $this->invoice->total,
            'currency' => $this->invoice->currency,
            'message_ar' => 'تم استلام دفعة الفاتورة '.$this->invoice->number,
            'message_en' => 'Payment received for invoice '.$this->invoice->number,
        ];
    }
}
