<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Record scheduler heartbeat timestamp every minute so health checks can confirm active cron execution
Schedule::call(function () {
    Cache::put('scheduler_last_heartbeat', now()->toIso8601String(), 86400);
})->everyMinute()->name('scheduler:heartbeat');

// Dispatch post-tour review collection requests to yesterday's completed safari guests daily at 10:00 AM Dubai time
Schedule::command('tours:send-review-requests')->dailyAt('10:00')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Dispatch pre-tour 24h pickup, driver, self-service & digital safety waiver reminders hourly
Schedule::command('tours:send-pickup-reminders')->hourly()->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Daily Executive Morning Briefing & Proactive Operational Anomaly Digest at 08:00 AM Dubai time
Schedule::command('ops:morning-briefing')->dailyAt('08:00')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Recover abandoned booking checkouts created in the last 24 hours (hourly frequency)
Schedule::command('bookings:recover-abandoned')->hourly()->withoutOverlapping(30)->runInBackground();

// Process queued background jobs (e.g. Meta CAPI, notifications, recovery) every minute with safe time bound
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=55')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Prune stale failed queue jobs older than 7 days
Schedule::command('queue:prune-failed --hours=168')->dailyAt('02:30')->timezone('Asia/Dubai')->withoutOverlapping(15);

// Automated verified database backup with retention pruning daily at 03:10 AM Dubai time
Schedule::command('app:backup-database --verify --prune=14')->dailyAt('03:10')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Publish scheduled blog articles whose published_at timestamp has elapsed
Schedule::command('blog:publish-scheduled')->everyFiveMinutes()->withoutOverlapping(10);

// Synchronize foreign currency exchange rates (USD, EUR, GBP, SAR, INR) daily at 02:00 AM Dubai time
Schedule::command('currency:sync-rates')->dailyAt('02:00')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Dispatch scheduled email marketing campaigns (every 5 minutes)
Schedule::command('campaigns:send-scheduled')->everyFiveMinutes()->withoutOverlapping(15)->runInBackground();

// Synchronize customer reviews and rating metrics from Google Places API twice daily (Dubai time)
Schedule::command('reviews:sync-google')->twiceDaily(0, 12)->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Synchronize customer reviews and rating metrics from TripAdvisor Content API twice daily (Dubai time)
Schedule::command('reviews:sync-tripadvisor')->twiceDaily(1, 13)->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Audit and verify accessibility of customer review media gallery links weekly on Mondays at 03:00 AM Dubai time
Schedule::command('gallery:verify-media')->weeklyOn(1, '03:00')->timezone('Asia/Dubai')->withoutOverlapping(60)->runInBackground();

// Audit and verify health, anchor text, and HTTP status of registered backlinks daily at 04:00 AM Dubai time
Schedule::command('seo:verify-backlinks')->dailyAt('04:00')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Stream recently modified catalog URLs via IndexNow daily at 04:30 AM Dubai time (complying with Bing Webmaster streaming recommendation)
Schedule::command('seo:indexnow --recent')->dailyAt('04:30')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Prune expired session recordings and heatmaps daily according to retention settings at 03:30 AM Dubai time
Schedule::command('telemetry:purge-recordings')->dailyAt('03:30')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Enforce privacy consent log & RUM vitals data retention policy daily at 03:45 AM Dubai time
Schedule::command('privacy:purge-expired')->dailyAt('03:45')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();

// Automated daily incremental & weekly comprehensive Website Audit scans
Schedule::command('audit:run --type=incremental')->dailyAt('05:00')->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();
Schedule::command('audit:run --type=full')->weeklyOn(0, '05:30')->timezone('Asia/Dubai')->withoutOverlapping(60)->runInBackground();

// Automated configurable E2E Visitor Journey Simulator (Booking, WhatsApp & Contact Us)
Schedule::command('qa:run-synthetic-tests --scheduled')->everyMinute()->withoutOverlapping(15)->runInBackground();
Schedule::command('qa:run-synthetic-tests --prune')->dailyAt('03:55')->timezone('Asia/Dubai')->withoutOverlapping(30);

// Autonomous Intelligent Blog Engine (checks configurable Asia/Dubai schedule slots & daily cap)
Schedule::command('blog:auto-generate --scheduled')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();

// Google Ads Customer Match HTTPS Feed Snapshot Refresh & Scheduled Data Manager API v1 Audience Sync
Schedule::command('google-ads:sync-customer-match --scheduled')->hourly()->timezone('Asia/Dubai')->withoutOverlapping(30)->runInBackground();
