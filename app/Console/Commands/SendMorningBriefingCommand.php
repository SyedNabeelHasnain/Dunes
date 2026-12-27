<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use App\Services\ExecutiveAnomalyAndBriefingService;
use App\Services\Governance\ConfigAuditService;
use App\Services\Platform\OutboundWebhookService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendMorningBriefingCommand extends Command
{
    protected $signature = 'ops:morning-briefing';

    protected $description = 'Compile the daily Asia/Dubai executive anomaly & operations briefing and dispatch webhooks/email';

    public function handle(
        ExecutiveAnomalyAndBriefingService $briefingService,
        OutboundWebhookService $webhooks,
        ConfigAuditService $audit,
    ): int {
        $result = $this->executeBriefing(null, $briefingService, $webhooks, $audit);

        $this->info($result['briefing']['headline']);
        $this->line(sprintf(
            'Anomalies: %d | Webhooks delivered: %d | Email sent: %s',
            count($result['briefing']['anomalies']),
            $result['webhooks_delivered'],
            $result['email_sent'] ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }

    /**
     * Reusable execution entrypoint for both CLI scheduler and Admin Copilot controller.
     *
     * @return array{briefing: array<string, mixed>, webhooks_delivered: int, email_sent: bool}
     */
    public function executeBriefing(
        ?User $actor = null,
        ?ExecutiveAnomalyAndBriefingService $briefingService = null,
        ?OutboundWebhookService $webhooks = null,
        ?ConfigAuditService $audit = null,
    ): array {
        $briefingService ??= app(ExecutiveAnomalyAndBriefingService::class);
        $webhooks ??= app(OutboundWebhookService::class);
        $audit ??= app(ConfigAuditService::class);

        $briefing = $briefingService->generateBriefing();
        $webhooksDelivered = $webhooks->dispatchEvent('ops.morning_briefing', $briefing);

        $emailSent = false;
        $suppressExternal = ! app()->runningUnitTests()
            && class_exists(SyntheticVisitorSession::class)
            && SyntheticVisitorSession::shouldSuppressExternalSideEffects();

        if (! $suppressExternal) {
            try {
                $recipient = trim((string) (
                    Setting::getVal('notification_booking_recipients')
                    ?: Setting::getVal('site_email')
                    ?: config('mail.from.address')
                ));
                if (str_contains($recipient, ',')) {
                    $recipient = trim(explode(',', $recipient)[0]);
                }

                if ($recipient !== '' && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    $bodyLines = [
                        'DUNES DISCOVERY TOURISM LLC — MORNING EXECUTIVE BRIEFING',
                        'Generated (Asia/Dubai): '.$briefing['generated_at'],
                        str_repeat('=', 60),
                        $briefing['headline'],
                        '',
                        "Today's Departures: {$briefing['operations']['today_departures_count']} ({$briefing['operations']['today_total_pax']} pax)",
                        "Unassigned Pickups Today: {$briefing['operations']['today_unassigned_pickups_count']}",
                        'Cash to Collect Today: AED '.number_format($briefing['operations']['today_cash_to_collect_aed'], 2),
                        "Tomorrow's Departures: {$briefing['operations']['tomorrow_departures_count']} ({$briefing['operations']['tomorrow_total_pax']} pax)",
                        "WhatsApp 15-Min SLA Breaches: {$briefing['signals']['whatsapp_sla_breaches_count']}",
                        "High-Value Abandoned Drafts (24h): {$briefing['signals']['high_value_abandoned_drafts_24h']}",
                        '',
                    ];

                    if (! empty($briefing['anomalies'])) {
                        $bodyLines[] = 'PRIORITY ANOMALIES & ACTION ITEMS:';
                        foreach ($briefing['anomalies'] as $anomaly) {
                            $bodyLines[] = sprintf(
                                '- [%s] %s -> %s',
                                strtoupper((string) $anomaly['severity']),
                                $anomaly['title'],
                                $anomaly['action_url']
                            );
                        }
                    }

                    Mail::raw(implode("\n", $bodyLines), static function ($message) use ($recipient, $briefing): void {
                        $message->to($recipient)
                            ->subject('[Dunes Ops Briefing] '.$briefing['date_dubai'].' — '.$briefing['operations']['today_departures_count'].' Departures');
                    });
                    $emailSent = true;
                }
            } catch (\Throwable $e) {
                Log::warning('Morning briefing email delivery skipped/failed: '.$e->getMessage());
            }
        }

        $audit->log(
            section: 'operations_copilot',
            action: 'morning_briefing_sent',
            settingKey: 'ops:morning-briefing',
            newValue: [
                'date_dubai' => $briefing['date_dubai'],
                'today_departures' => $briefing['operations']['today_departures_count'],
                'anomalies_count' => count($briefing['anomalies']),
                'webhooks_delivered' => $webhooksDelivered,
                'email_sent' => $emailSent,
            ],
            summary: 'Dispatched daily morning briefing — '.$briefing['headline'],
            actor: $actor,
        );

        return [
            'briefing' => $briefing,
            'webhooks_delivered' => $webhooksDelivered,
            'email_sent' => $emailSent,
        ];
    }
}
