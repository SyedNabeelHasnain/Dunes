<?php

namespace App\Console\Commands;

use App\Mail\ReviewRequestMail;
use App\Models\Booking;
use App\Services\EmailMarketingService;
use App\Services\SettingsService;
use App\Services\WhatsApp\WhatsappAutomationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendReviewRequestsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tours:send-review-requests';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send post-tour review collection emails to yesterday\'s completed/confirmed safari guests.';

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
                Log::warning('SendReviewRequestsCommand SMTP config apply failed, falling back to default mail config', ['error' => $e->getMessage()]);
            }
        }

        $yesterday = now('Asia/Dubai')->subDay()->format('Y-m-d');
        $this->info("Scanning completed tour bookings for date: {$yesterday}");

        $bookings = Booking::whereDate('tour_date', $yesterday)
            ->whereIn('status', ['confirmed', 'completed'])
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where('email', 'not like', '%@guest.local')
            ->get();

        $count = 0;
        foreach ($bookings as $booking) {
            if (! filter_var($booking->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            // Check if review already requested via special_requests tag
            if ($booking->special_requests && str_contains($booking->special_requests, '[REVIEW_REQUESTED')) {
                continue;
            }

            try {
                Mail::to($booking->email)->send(
                    (new ReviewRequestMail($booking))->from($fromEmail, 'Dunes Discovery Tourism')
                );

                $notes = $booking->special_requests ?: '';
                $booking->update([
                    'special_requests' => trim($notes."\n[REVIEW_REQUESTED: ".now()->toIso8601String().']'),
                ]);

                try {
                    app(WhatsappAutomationService::class)->triggerForReviewRequest($booking);
                } catch (\Throwable $waEx) {
                    Log::warning("WhatsApp Cloud API review request skipped for #{$booking->reference}: ".$waEx->getMessage());
                }

                $count++;
                $this->info("Dispatched review invitation to: {$booking->email} (Ref: #{$booking->reference})");
            } catch (\Throwable $e) {
                Log::error("Failed to send post-tour review email to {$booking->email}: ".$e->getMessage());
                $this->error("Failed to send review email to {$booking->email}: ".$e->getMessage());
            }
        }

        $this->info("Successfully dispatched {$count} post-tour review requests.");

        return Command::SUCCESS;
    }
}
