<?php

use App\Services\SessionRecordingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('visitor_session_recordings')) {
            return;
        }

        Schema::table('visitor_session_recordings', function (Blueprint $table) {
            if (! Schema::hasColumn('visitor_session_recordings', 'traffic_channel')) {
                $table->string('traffic_channel', 60)->nullable()->index()->after('exit_page');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'utm_source')) {
                $table->string('utm_source', 100)->nullable()->after('traffic_channel');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'utm_medium')) {
                $table->string('utm_medium', 100)->nullable()->after('utm_source');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'utm_campaign')) {
                $table->string('utm_campaign', 150)->nullable()->after('utm_medium');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'referrer_url')) {
                $table->string('referrer_url', 500)->nullable()->after('utm_campaign');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'gclid')) {
                $table->string('gclid', 150)->nullable()->after('referrer_url');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'fbclid')) {
                $table->string('fbclid', 150)->nullable()->after('gclid');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'max_scroll_percent')) {
                $table->unsignedTinyInteger('max_scroll_percent')->default(0)->after('events_count');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'clicks_count')) {
                $table->unsignedInteger('clicks_count')->default(0)->after('max_scroll_percent');
            }
            if (! Schema::hasColumn('visitor_session_recordings', 'pages_count')) {
                $table->unsignedSmallInteger('pages_count')->default(1)->after('clicks_count');
            }
        });

        $this->backfillExistingRecordings();
    }

    /**
     * Backfill traffic attribution and engagement metrics for historical recordings.
     */
    protected function backfillExistingRecordings(): void
    {
        $hasRequestLogs = Schema::hasTable('request_logs');
        $hasBookings = Schema::hasTable('bookings');
        $hasWhatsapp = Schema::hasTable('whatsapp_inquiries');
        $hasContacts = Schema::hasTable('contacts');
        $hasClicks = Schema::hasTable('visitor_heatmap_clicks');
        $hasScrolls = Schema::hasTable('visitor_heatmap_scrolls');

        $attrCandidateCols = ['traffic_channel', 'utm_source', 'utm_medium', 'utm_campaign', 'initial_referrer', 'referrer_url', 'referrer', 'gclid', 'fbclid'];

        $requestLogCols = $hasRequestLogs ? Schema::getColumnListing('request_logs') : [];
        $requestLogSelect = array_values(array_intersect(['utm_source', 'utm_medium', 'utm_campaign', 'referrer_url', 'query_string'], $requestLogCols));
        $canQueryRequestLogs = $hasRequestLogs && ! empty($requestLogSelect) && in_array('client_ip', $requestLogCols, true) && in_array('request_timestamp', $requestLogCols, true);

        $bookingCols = $hasBookings ? Schema::getColumnListing('bookings') : [];
        $bookingSelect = array_values(array_intersect($attrCandidateCols, $bookingCols));
        $bookingHasDraft = in_array('draft_token', $bookingCols, true);
        $bookingHasIp = in_array('ip_address', $bookingCols, true);
        $canQueryBookings = $hasBookings && ! empty($bookingSelect) && ($bookingHasDraft || $bookingHasIp) && in_array('created_at', $bookingCols, true);

        $waCols = $hasWhatsapp ? Schema::getColumnListing('whatsapp_inquiries') : [];
        $waSelect = array_values(array_intersect($attrCandidateCols, $waCols));
        $canQueryWa = $hasWhatsapp && ! empty($waSelect) && in_array('client_ip', $waCols, true) && in_array('created_at', $waCols, true);

        $contactCols = $hasContacts ? Schema::getColumnListing('contacts') : [];
        $contactSelect = array_values(array_intersect($attrCandidateCols, $contactCols));
        $canQueryContacts = $hasContacts && ! empty($contactSelect) && in_array('ip_address', $contactCols, true) && in_array('created_at', $contactCols, true);

        DB::table('visitor_session_recordings')
            ->where(function ($q) {
                $q->whereNull('traffic_channel')
                    ->orWhere(function ($q2) {
                        $q2->where('clicks_count', 0)->where('max_scroll_percent', 0);
                    });
            })
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (
                $canQueryRequestLogs,
                $requestLogSelect,
                $canQueryBookings,
                $bookingSelect,
                $bookingHasDraft,
                $bookingHasIp,
                $canQueryWa,
                $waSelect,
                $canQueryContacts,
                $contactSelect,
                $hasClicks,
                $hasScrolls
            ) {
                $sessionIds = $rows->pluck('session_id')->filter()->unique()->values()->all();

                $clickStats = collect();
                if ($hasClicks && ! empty($sessionIds)) {
                    $clickStats = DB::table('visitor_heatmap_clicks')
                        ->whereIn('session_id', $sessionIds)
                        ->selectRaw('session_id, COUNT(*) as total_clicks, COUNT(DISTINCT page_path) as distinct_pages')
                        ->groupBy('session_id')
                        ->get()
                        ->keyBy('session_id');
                }

                $scrollStats = collect();
                if ($hasScrolls && ! empty($sessionIds)) {
                    $scrollStats = DB::table('visitor_heatmap_scrolls')
                        ->whereIn('session_id', $sessionIds)
                        ->selectRaw('session_id, MAX(max_scroll_percent) as max_scroll, COUNT(DISTINCT page_path) as distinct_pages')
                        ->groupBy('session_id')
                        ->get()
                        ->keyBy('session_id');
                }

                foreach ($rows as $rec) {
                    $updates = [];

                    // 1. Attribution backfill
                    if (empty($rec->traffic_channel)) {
                        $candidates = [
                            'landing_page' => $rec->landing_page,
                        ];

                        $anchorStart = Carbon::parse($rec->started_at ?: $rec->created_at ?: now())->subMinutes(30)->toDateTimeString();
                        $anchorEnd = Carbon::parse($rec->last_event_at ?: $rec->created_at ?: now())->addMinutes(15)->toDateTimeString();

                        if ($canQueryRequestLogs && ! empty($rec->client_ip)) {
                            $logRows = DB::table('request_logs')
                                ->where('client_ip', $rec->client_ip)
                                ->whereBetween('request_timestamp', [$anchorStart, $anchorEnd])
                                ->orderBy('request_timestamp')
                                ->limit(20)
                                ->get($requestLogSelect);

                            foreach ($logRows as $log) {
                                $candidates['query_string'] = $candidates['query_string'] ?? ($log->query_string ?? null);
                                if (empty($candidates['utm_source']) && ! empty($log->utm_source) && ! in_array($log->utm_source, ['Not Available', 'Direct'], true)) {
                                    $candidates['utm_source'] = $log->utm_source;
                                }
                                if (empty($candidates['utm_medium']) && ! empty($log->utm_medium) && $log->utm_medium !== 'Not Available') {
                                    $candidates['utm_medium'] = $log->utm_medium;
                                }
                                if (empty($candidates['utm_campaign']) && ! empty($log->utm_campaign) && $log->utm_campaign !== 'Not Available') {
                                    $candidates['utm_campaign'] = $log->utm_campaign;
                                }
                                if (empty($candidates['referrer_url']) && ! empty($log->referrer_url) && ! in_array($log->referrer_url, ['Not Available', 'Direct / None'], true)) {
                                    $candidates['referrer_url'] = $log->referrer_url;
                                }
                            }
                        }

                        // Fallback attribution from bookings / whatsapp / contact leads tied to this session or IP
                        if ($canQueryBookings && ((! empty($rec->session_id) && $bookingHasDraft) || (! empty($rec->client_ip) && $bookingHasIp))) {
                            $booking = DB::table('bookings')
                                ->where(function ($q) use ($rec, $bookingHasDraft, $bookingHasIp) {
                                    $applied = false;
                                    if ($bookingHasDraft && ! empty($rec->session_id)) {
                                        $q->where('draft_token', $rec->session_id);
                                        $applied = true;
                                    }
                                    if ($bookingHasIp && ! empty($rec->client_ip)) {
                                        if ($applied) {
                                            $q->orWhere('ip_address', $rec->client_ip);
                                        } else {
                                            $q->where('ip_address', $rec->client_ip);
                                        }
                                    }
                                })
                                ->whereBetween('created_at', [$anchorStart, $anchorEnd])
                                ->orderByDesc('id')
                                ->first($bookingSelect);

                            if ($booking) {
                                $candidates = $this->mergeFallbackAttribution($candidates, (array) $booking);
                            }
                        }

                        if ($canQueryWa && ! empty($rec->client_ip)) {
                            $wa = DB::table('whatsapp_inquiries')
                                ->where('client_ip', $rec->client_ip)
                                ->whereBetween('created_at', [$anchorStart, $anchorEnd])
                                ->orderByDesc('id')
                                ->first($waSelect);

                            if ($wa) {
                                $candidates = $this->mergeFallbackAttribution($candidates, (array) $wa);
                            }
                        }

                        if ($canQueryContacts && ! empty($rec->client_ip)) {
                            $contact = DB::table('contacts')
                                ->where('ip_address', $rec->client_ip)
                                ->whereBetween('created_at', [$anchorStart, $anchorEnd])
                                ->orderByDesc('id')
                                ->first($contactSelect);

                            if ($contact) {
                                $candidates = $this->mergeFallbackAttribution($candidates, (array) $contact);
                            }
                        }

                        $classified = SessionRecordingService::classifyTrafficSource($candidates);
                        $updates['traffic_channel'] = $classified['traffic_channel'];
                        $updates['utm_source'] = $classified['utm_source'];
                        $updates['utm_medium'] = $classified['utm_medium'];
                        $updates['utm_campaign'] = $classified['utm_campaign'];
                        $updates['referrer_url'] = $classified['referrer_url'];
                        $updates['gclid'] = $classified['gclid'];
                        $updates['fbclid'] = $classified['fbclid'];
                    }

                    // 2. Engagement backfill
                    $clicksRow = $clickStats->get($rec->session_id);
                    $scrollRow = $scrollStats->get($rec->session_id);

                    $totalClicks = max((int) ($rec->clicks_count ?? 0), (int) ($clicksRow->total_clicks ?? 0));
                    $maxScroll = max((int) ($rec->max_scroll_percent ?? 0), min(100, (int) ($scrollRow->max_scroll ?? 0)));

                    $landPath = parse_url((string) ($rec->landing_page ?? '/'), PHP_URL_PATH) ?: '/';
                    $exitPath = parse_url((string) ($rec->exit_page ?? ''), PHP_URL_PATH) ?: '';
                    $minPathPages = ($exitPath !== '' && $exitPath !== $landPath) ? 2 : 1;

                    $pagesCount = max(
                        (int) ($rec->pages_count ?? 1),
                        $minPathPages,
                        (int) ($clicksRow->distinct_pages ?? 0),
                        (int) ($scrollRow->distinct_pages ?? 0)
                    );

                    $updates['clicks_count'] = $totalClicks;
                    $updates['max_scroll_percent'] = $maxScroll;
                    $updates['pages_count'] = $pagesCount;

                    if (! empty($updates)) {
                        DB::table('visitor_session_recordings')
                            ->where('id', $rec->id)
                            ->update($updates);
                    }
                }
            });
    }

    protected function mergeFallbackAttribution(array $base, array $fallback): array
    {
        foreach (['traffic_channel', 'utm_source', 'utm_medium', 'utm_campaign', 'gclid', 'fbclid'] as $key) {
            if (empty($base[$key]) && ! empty($fallback[$key]) && ! in_array($fallback[$key], ['Not Available', 'Direct'], true)) {
                $base[$key] = $fallback[$key];
            }
        }
        $ref = $fallback['initial_referrer'] ?? ($fallback['referrer_url'] ?? ($fallback['referrer'] ?? null));
        if (empty($base['referrer_url']) && ! empty($ref) && ! in_array($ref, ['Not Available', 'Direct / None'], true)) {
            $base['referrer_url'] = $ref;
        }

        return $base;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('visitor_session_recordings')) {
            return;
        }

        Schema::table('visitor_session_recordings', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'traffic_channel',
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'referrer_url',
                'gclid',
                'fbclid',
                'max_scroll_percent',
                'clicks_count',
                'pages_count',
            ], fn (string $c) => Schema::hasColumn('visitor_session_recordings', $c)));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
