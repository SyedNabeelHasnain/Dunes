<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\EmailMarketingService;
use App\Services\SettingsService;
use App\Services\WhatsApp\WhatsappAutomationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class SendPickupRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tours:send-pickup-reminders {--hours=28 : Lookahead window in hours}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send pre-tour pickup reminder emails with pickup details, assigned driver info, self-service portal, and digital safety waiver links.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $settings = app(SettingsService::class);
        $fromEmail = $settings->getFromEmail();
        $sitePhone = $settings->get('site_phone', '+971 50 245 6056') ?: '+971 50 245 6056';
        $siteWhatsapp = preg_replace('/[^0-9]/', '', (string) ($settings->get('site_whatsapp', '971502456056') ?: '971502456056'));

        if (! app()->environment('testing')) {
            try {
                app(EmailMarketingService::class)->applySmtpConfig();
            } catch (\Throwable $e) {
                Log::warning('SendPickupRemindersCommand SMTP config apply failed, falling back to default mail config', ['error' => $e->getMessage()]);
            }
        }

        $hours = max(1, (int) $this->option('hours'));
        $nowDubai = Carbon::now('Asia/Dubai');
        $todayYmd = $nowDubai->format('Y-m-d');
        $tomorrowYmd = $nowDubai->copy()->addDay()->format('Y-m-d');
        $windowEndYmd = $nowDubai->copy()->addHours($hours)->format('Y-m-d');

        // Target today or tomorrow in Asia/Dubai (respecting narrow --hours < 24 lookahead)
        $targetDates = [$todayYmd];
        if ($hours >= 24 || $windowEndYmd >= $tomorrowYmd) {
            $targetDates[] = $tomorrowYmd;
        }
        $targetDates = array_values(array_unique($targetDates));

        $this->info('Scanning confirmed bookings for pickup reminders on dates: '.implode(', ', $targetDates)." (window: {$hours}h)");

        $bookings = Booking::with(['tour', 'driver.defaultVehicle', 'vehicle', 'waivers'])
            ->where('status', 'confirmed')
            ->whereNull('pickup_reminder_sent_at')
            ->where(function ($query) use ($targetDates) {
                foreach ($targetDates as $idx => $ymd) {
                    if ($idx === 0) {
                        $query->whereDate('tour_date', $ymd);
                    } else {
                        $query->orWhereDate('tour_date', $ymd);
                    }
                }
            })
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where('email', 'not like', '%@guest.local')
            ->where('email', 'not like', '%@example.%')
            ->get();

        $sentCount = 0;

        foreach ($bookings as $booking) {
            $email = trim((string) $booking->email);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            try {
                $manageToken = $booking->generateSelfServiceToken('manage');
                $waiverToken = $booking->generateSelfServiceToken('waiver');

                $manageUrl = Route::has('booking.manage.show')
                    ? route('booking.manage.show', ['reference' => $booking->reference, 'token' => $manageToken])
                    : url('/manage-booking/'.rawurlencode($booking->reference).'/'.$manageToken);

                $waiverUrl = Route::has('booking.waiver.show')
                    ? route('booking.waiver.show', ['reference' => $booking->reference, 'token' => $waiverToken])
                    : url('/booking/'.rawurlencode($booking->reference).'/waiver/'.$waiverToken);

                $html = $this->renderReminderHtml($booking, $manageUrl, $waiverUrl, $sitePhone, $siteWhatsapp);
                $tourDateFormatted = $booking->tour_date ? $booking->tour_date->format('D, M j') : 'Upcoming';
                $subject = "Pickup Reminder: {$booking->tour_name} ({$tourDateFormatted}) — #{$booking->reference}";

                Mail::html($html, function ($message) use ($email, $booking, $fromEmail, $subject): void {
                    $message->to($email, $booking->name ?: null)
                        ->from($fromEmail, 'Dunes Discovery Tourism')
                        ->subject($subject);
                });

                $booking->pickup_reminder_sent_at = now();
                $booking->save();

                try {
                    app(WhatsappAutomationService::class)->triggerForPickupReminder($booking, $manageUrl, $waiverUrl);
                } catch (\Throwable $waEx) {
                    Log::warning("WhatsApp Cloud API pickup reminder skipped for #{$booking->reference}: ".$waEx->getMessage());
                }

                $sentCount++;
                $this->info("Sent pickup reminder to {$email} (Ref: #{$booking->reference})");
            } catch (\Throwable $e) {
                Log::error("Failed to send pickup reminder for #{$booking->reference} ({$email}): ".$e->getMessage());
                $this->error("Failed to send pickup reminder for #{$booking->reference}: ".$e->getMessage());
            }
        }

        $this->info("Successfully dispatched {$sentCount} pickup reminder email(s).");

        return Command::SUCCESS;
    }

    protected function renderReminderHtml(
        Booking $booking,
        string $manageUrl,
        string $waiverUrl,
        string $sitePhone,
        string $siteWhatsapp
    ): string {
        $guestName = e($booking->name ?: 'Valued Guest');
        $reference = e($booking->reference);
        $tourName = e($booking->tour_name ?: 'Dubai Desert Safari');
        $tourDate = e($booking->tour_date ? $booking->tour_date->format('l, F j, Y') : 'Confirmed Date');
        $pickupTime = e($booking->pickup_time ?: '2:30 PM - 3:30 PM');
        $pickupLocation = e($booking->pickup_location ?: 'Your Dubai Hotel / Residence');
        $guestsTotal = max(1, (int) $booking->adults + (int) $booking->children);
        $waiversSigned = $booking->waivers ? $booking->waivers->count() : 0;

        $driverObj = $booking->driver;
        $vehicleObj = $booking->vehicle ?: $driverObj?->defaultVehicle;
        $driverName = $driverObj?->name ?: $booking->assigned_driver_name;
        $driverPhone = $driverObj?->phone;
        $vehiclePlate = $vehicleObj?->short_plate ?: $booking->assigned_vehicle_plate;
        $vehicleModel = $vehicleObj?->model_name ?: '4x4 Land Cruiser';

        $driverSection = '';
        if ($driverName) {
            $safeDriver = e($driverName);
            $safeVehicle = e(trim($vehicleModel.($vehiclePlate ? ' • Plate: '.$vehiclePlate : '')));
            $safeDriverPhone = $driverPhone ? '<br><strong>Captain Contact:</strong> '.e($driverPhone) : '';
            $driverSection = <<<HTML
            <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:16px;margin:18px 0;">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:#c2410c;margin-bottom:6px;">Assigned Safari Captain &amp; 4x4 Vehicle</div>
                <div style="font-size:15px;font-weight:700;color:#0f172a;">Captain {$safeDriver}</div>
                <div style="font-size:13px;color:#475569;margin-top:4px;"><strong>Vehicle:</strong> {$safeVehicle}{$safeDriverPhone}</div>
            </div>
            HTML;
        } else {
            $driverSection = <<<'HTML'
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;margin:18px 0;font-size:13px;color:#475569;">
                <strong style="color:#0f172a;">Safari Captain Assignment:</strong> Your DTCM-licensed 4x4 Captain will call or WhatsApp you 30–45 minutes before pickup with live arrival timing. You can also check live assignment status anytime using the button below.
            </div>
            HTML;
        }

        $balanceNote = '';
        if ($booking->payment_status !== 'paid' && (float) $booking->balance_due > 0) {
            $dueFormatted = number_format((float) $booking->balance_due, 2);
            $balanceNote = <<<HTML
            <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:12px 14px;margin:14px 0;font-size:13px;color:#991b1b;">
                <strong>Cash Balance Payable on Pickup:</strong> AED {$dueFormatted}
            </div>
            HTML;
        }

        $waiverBadgeText = $waiversSigned >= $guestsTotal
            ? "Completed ({$waiversSigned}/{$guestsTotal} signed)"
            : "Action Recommended ({$waiversSigned}/{$guestsTotal} signed)";

        $safeManageUrl = e($manageUrl);
        $safeWaiverUrl = e($waiverUrl);
        $safePhone = e($sitePhone);
        $safeWaUrl = e('https://wa.me/'.$siteWhatsapp.'?text='.rawurlencode("Hello Dunes Discovery! Regarding my upcoming booking #{$booking->reference}."));

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:24px 12px;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:20px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
        <div style="background:#0f172a;padding:26px 28px;color:#ffffff;border-bottom:4px solid #f59e0b;">
            <div style="font-size:11px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#fbbf24;">Dunes Discovery Tourism &bull; Dubai</div>
            <h1 style="margin:6px 0 0;font-size:21px;font-weight:800;line-height:1.3;color:#ffffff;">Your Desert Adventure Pickup Reminder</h1>
            <div style="margin-top:8px;font-size:12px;color:#cbd5e1;">Booking Reference: <strong style="color:#fbbf24;">#{$reference}</strong></div>
        </div>

        <div style="padding:26px 28px;">
            <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Hello <strong>{$guestName}</strong>,</p>
            <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#475569;">
                We are excited to welcome you for <strong>{$tourName}</strong>! Please review your pickup details below and complete your quick 30-second digital safety waiver before boarding.
            </p>

            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;border-collapse:separate;">
                <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#64748b;width:38%;">Tour Date</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:700;color:#0f172a;">{$tourDate}</td>
                </tr>
                <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#64748b;">Pickup Window</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:700;color:#ea580c;">{$pickupTime}</td>
                </tr>
                <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#64748b;">Pickup Location</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:700;color:#0f172a;">{$pickupLocation}</td>
                </tr>
                <tr>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#64748b;">Party Size</td>
                    <td style="padding:14px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:700;color:#0f172a;">{$guestsTotal} Guest(s)</td>
                </tr>
                <tr>
                    <td style="padding:14px 16px;font-size:13px;color:#64748b;">Safety Waiver</td>
                    <td style="padding:14px 16px;font-size:13px;font-weight:700;color:#0f172a;">{$waiverBadgeText}</td>
                </tr>
            </table>

            {$driverSection}
            {$balanceNote}

            <div style="text-align:center;margin:24px 0 18px;">
                <a href="{$safeManageUrl}" style="display:inline-block;background:#ea580c;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:13px 24px;border-radius:999px;margin:4px;">
                    Manage My Booking &amp; Live Status
                </a>
                <a href="{$safeWaiverUrl}" style="display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:13px 24px;border-radius:999px;margin:4px;">
                    Sign Digital Safety Waiver
                </a>
            </div>

            <p style="margin:18px 0 0;font-size:12px;line-height:1.6;color:#64748b;text-align:center;">
                Need to update your hotel room number or speak to dispatch?<br>
                24/7 Hotline: <strong style="color:#0f172a;">{$safePhone}</strong> &bull;
                <a href="{$safeWaUrl}" style="color:#059669;font-weight:700;text-decoration:none;">WhatsApp Concierge</a>
            </p>
        </div>

        <div style="background:#f8fafc;padding:14px 24px;border-top:1px solid #e2e8f0;text-align:center;font-size:11px;color:#94a3b8;">
            Dunes Discovery Tourism LLC &bull; Licensed Dubai Tourism Operator &bull; Dubai, UAE
        </div>
    </div>
</body>
</html>
HTML;
    }
}
