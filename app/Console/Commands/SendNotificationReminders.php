<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Phase 6B scheduled reminders (daily 08:00 Asia/Karachi):
 *  - appointment reminders for tomorrow's active appointments;
 *  - bill-due (baqaya) reminders for invoices with a balance older
 *    than 3 days.
 *
 * Idempotent: notification_messages.event_key is unique per event per
 * channel, so re-running this command never duplicates a reminder.
 * Run manually with: php artisan notifications:send-reminders
 */
class SendNotificationReminders extends Command
{
    protected $signature = 'notifications:send-reminders';

    protected $description = 'Send appointment reminders (tomorrow) and bill-due reminders (baqaya older than 3 days)';

    public function handle(NotificationService $notifications): int
    {
        $tomorrow = now()->addDay()->toDateString();

        $appointments = Appointment::active()
            ->whereDate('date', $tomorrow)
            ->with(['patient', 'doctor'])
            ->get();

        foreach ($appointments as $appointment) {
            $notifications->safe(fn (NotificationService $n) => $n->appointmentReminder($appointment));
        }

        $this->info("Appointment reminders processed: {$appointments->count()} appointment(s) for {$tomorrow}.");

        $dueInvoices = BillingInvoice::whereIn('status', ['unpaid', 'partial'])
            ->whereDate('invoice_date', '<=', now()->subDays(3)->toDateString())
            ->with('patient')
            ->get()
            ->filter(fn (BillingInvoice $i) => $i->balancePaisa() > 0);

        foreach ($dueInvoices as $invoice) {
            $notifications->safe(fn (NotificationService $n) => $n->billDue($invoice));
        }

        $this->info("Bill-due reminders processed: {$dueInvoices->count()} invoice(s) with baqaya older than 3 days.");

        return self::SUCCESS;
    }
}
