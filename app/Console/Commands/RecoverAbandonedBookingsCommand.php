<?php

namespace App\Console\Commands;

use App\Mail\AbandonedBookingRecoveryMail;
use App\Models\Booking;
use App\Services\EmailMarketingService;
use App\Services\SettingsService;
use App\Services\WhatsApp\WhatsappAutomationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class RecoverAbandonedBookingsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bookings:recover-abandoned';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recover abandoned checkouts by sending a personalized completion email and WhatsApp concierge invite.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $settings = app(SettingsService::class);
        $fromEmail = $settings->getFromEmail();

        if (! app()->environment('testing')) {
            try {
                app(EmailMarketingService::class)->applySmtpConfig();
            } catch (\Throwable $e) {
                Log::warning('RecoverAbandonedBookingsCommand SMTP config apply failed, falling back to default mail config', ['error' => $e->getMessage()]);
            }
        }

        // Target pending & unpaid bookings created between 1 hour and 24 hours ago
        $startTime = now()->subHours(24);
        $endTime = now()->subHour();

        $this->info("Scanning abandoned bookings created between {$startTime->toDateTimeString()} and {$endTime->toDateTimeString()}...");

        $bookings = Booking::whereIn('status', ['pending', 'draft'])
            ->where(function ($query) {
                $query->where('payment_status', 'unpaid')
                    ->orWhereNull('payment_status');
            })
            ->where(function ($query) {
                $query->whereNull('payment_method')
                    ->orWhere('payment_method', '!=', 'cash');
            })
            ->whereBetween('created_at', [$startTime, $endTime])
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where('email', 'not like', '%@guest.local')
            ->get();

        $candidateEmails = $bookings->pluck('email')->filter()->unique()->values();
        $completedByEmail = $candidateEmails->isNotEmpty()
            ? Booking::whereIn('email', $candidateEmails)
                ->whereIn('status', ['confirmed', 'completed'])
                ->where('created_at', '>=', $startTime)
                ->select('email', 'created_at')
                ->get()
                ->groupBy(fn ($b) => strtolower(trim((string) $b->email)))
            : collect();

        $count = 0;
        foreach ($bookings as $booking) {
            if (! filter_var($booking->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            // Prevent duplicate recovery emails (check cache and tag)
            $cacheKey = 'abandoned_recovery_sent_'.$booking->id;
            if (Cache::has($cacheKey) ||
                ($booking->special_requests && str_contains($booking->special_requests, '[RECOVERY_DISPATCHED'))) {
                continue;
            }

            // Exclude if customer has already completed another booking subsequently
            $emailKey = strtolower(trim((string) $booking->email));
            $hasCompletedOther = ($completedByEmail->get($emailKey) ?? collect())
                ->contains(fn ($c) => $c->created_at && $booking->created_at && $c->created_at->gte($booking->created_at));

            if ($hasCompletedOther) {
                continue;
            }

            try {
                Mail::to($booking->email)->send(
                    (new AbandonedBookingRecoveryMail($booking))->from($fromEmail, 'Dunes Discovery Tourism')
                );

                Cache::put($cacheKey, now()->toIso8601String(), 86400 * 7);

                $existingRequests = $booking->special_requests ?? '';
                $updatedRequests = trim($existingRequests."\n[RECOVERY_DISPATCHED ".now()->toIso8601String().']');
                $booking->update(['special_requests' => $updatedRequests]);

                try {
                    app(WhatsappAutomationService::class)->triggerForAbandonedCheckout($booking);
                } catch (\Throwable $waEx) {
                    Log::warning("WhatsApp Cloud API abandoned recovery skipped for #{$booking->reference}: ".$waEx->getMessage());
                }

                $count++;
                $this->info("Dispatched recovery invitation to: {$booking->email} (Ref: #{$booking->reference})");
            } catch (\Throwable $e) {
                Log::error("Failed to send abandoned checkout email to {$booking->email}: ".$e->getMessage());
                $this->error("Failed to send recovery email to {$booking->email}: ".$e->getMessage());
            }
        }

        $this->info("Successfully dispatched {$count} abandoned booking recovery emails.");

        return Command::SUCCESS;
    }
}
