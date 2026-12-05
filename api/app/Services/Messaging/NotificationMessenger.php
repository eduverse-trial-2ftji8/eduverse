<?php

namespace App\Services\Messaging;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Sends the same short notice over SMS and WhatsApp when a phone number is on
 * file. Both channels are optional; the log driver keeps development quiet.
 */
class NotificationMessenger
{
    public function __construct(protected SmsManager $sms, protected WhatsAppManager $whatsapp) {}

    public function invoiceIssued(Invoice $invoice, User $student): void
    {
        if (! $student->phone) {
            return;
        }

        $message = sprintf(
            'EDUVERSE: فاتورة جديدة %s بقيمة %s %s. / New invoice %s for %s %s.',
            $invoice->number,
            number_format((float) $invoice->total, 2),
            $invoice->currency,
            $invoice->number,
            number_format((float) $invoice->total, 2),
            $invoice->currency,
        );

        $this->dispatch($student->phone, $message);
    }

    public function dispatch(string $phone, string $message): array
    {
        $result = [];

        try {
            $result['sms'] = $this->sms->driver()->send($phone, $message);
        } catch (\Throwable $exception) {
            Log::warning('SMS delivery failed', ['error' => $exception->getMessage()]);
            $result['sms'] = ['status' => 'failed', 'error' => $exception->getMessage()];
        }

        try {
            $result['whatsapp'] = $this->whatsapp->driver()->send($phone, $message);
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp delivery failed', ['error' => $exception->getMessage()]);
            $result['whatsapp'] = ['status' => 'failed', 'error' => $exception->getMessage()];
        }

        return $result;
    }
}
