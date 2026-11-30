<?php

namespace App\Services\AutoBlog;

use App\Models\AutoBlogRun;
use App\Models\AutoBlogTrendSnapshot;
use App\Services\Ai\LlmGatewayService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DubaiTrendDiscoveryService
{
    public const GOOGLE_TRENDS_RSS_URL = 'https://trends.google.com/trending/rss';
    public const DUBAI_EVENTS_RSS_URL = 'https://news.google.com/rss/search?q=Dubai+tourism+OR+Dubai+events+OR+UAE+travel+OR+Abu+Dhabi+attractions&hl=en-AE&gl=AE&ceid=AE:en';

    public function __construct(
        protected AutoBlogSettingsService $settings,
        protected LlmGatewayService $llm
    ) {}

    /**
     * Fetch & persist today's Google Trends UAE + Dubai Events snapshot, run Brand-Safety & Bridgeability triage.
     *
     * @return Collection<int, AutoBlogTrendSnapshot>
     */
    public function refreshDailyTrends(bool $force = false, ?AutoBlogRun $trackRun = null): Collection
    {
        $tz = (string) $this->settings->get('auto_blog_timezone', 'Asia/Dubai');
        $today = now($tz)->toDateString();
        $geo = strtoupper(trim((string) $this->settings->get('auto_blog_trend_geo', 'AE'))) ?: 'AE';

        $existingToday = AutoBlogTrendSnapshot::whereDate('trend_date', $today)
            ->orderByDesc('is_pinned')
            ->orderByDesc('traffic_numeric')
            ->orderBy('rank_position')
            ->get();

        if (! $force && $existingToday->isNotEmpty() && $existingToday->max('updated_at')?->gt(now()->subHours(2))) {
            return $existingToday;
        }

        $safetyTerms = $this->settings->getSafetyBlocklist();

        // 1. Primary feed: Official Google Trends Daily RSS for UAE (geo=AE)
        $googleItems = $this->fetchGoogleTrendsRss($geo);
        $this->persistFeedItems($today, $geo, 'google_trends_ae', $googleItems, $safetyTerms);

        // 2. Supplement feed: Live Dubai Tourism & UAE Events RSS (used when raw top trends are pure sports/off-brand)
        $dubaiNewsItems = $this->fetchDubaiEventsRss();
        $this->persistFeedItems($today, $geo, 'dubai_events_rss', $dubaiNewsItems, $safetyTerms);

        // 3. Seasonal UAE fallback calendar (guarantees resilience even if all external RSS feeds throttle)
        $seasonalItems = $this->getSeasonalUaeTrends(now($tz)->month);
        $this->persistFeedItems($today, $geo, 'uae_seasonal_calendar', $seasonalItems, $safetyTerms);

        $snapshots = AutoBlogTrendSnapshot::whereDate('trend_date', $today)
            ->orderByDesc('is_pinned')
            ->orderBy('source_feed')
            ->orderBy('rank_position')
            ->get();

        // 4. Score bridgeability on unscored safe snapshots
        $unscored = $snapshots->filter(fn ($s) => $s->safety_status === 'safe' && $s->bridge_score === null);
        if ($unscored->isNotEmpty()) {
            $this->scoreBridgeability($unscored, $trackRun);
        }

        return AutoBlogTrendSnapshot::whereDate('trend_date', $today)
            ->orderByDesc('is_pinned')
            ->orderByDesc('bridge_score')
            ->orderByDesc('traffic_numeric')
            ->orderBy('rank_position')
            ->get();
    }

    /**
     * Select the top 3 trending keywords for today's blog run honoring mode, safety, pins, and cooldown.
     *
     * @return array<int, array<string, mixed>>
     */
    public function selectTopThreeTrends(?AutoBlogRun $trackRun = null, bool $forceRefresh = false): array
    {
        $snapshots = $this->refreshDailyTrends($forceRefresh, $trackRun);
        $mode = (string) $this->settings->get('auto_blog_trend_mode', 'bridgeable_top3');
        $minBridge = (int) $this->settings->get('auto_blog_min_bridge_score', '55');
        $cooldownDays = max(1, (int) $this->settings->get('auto_blog_trend_cooldown_days', '30'));

        $recentlyUsedKeys = AutoBlogTrendSnapshot::whereNotNull('used_at')
            ->where('used_at', '>=', now()->subDays($cooldownDays))
            ->pluck('normalized_key')
            ->flip()
            ->all();

        $eligible = $snapshots->filter(function (AutoBlogTrendSnapshot $item) use ($recentlyUsedKeys) {
            if ($item->safety_status !== 'safe') {
                return false;
            }
            if ($item->is_pinned) {
                return true;
            }

            return ! isset($recentlyUsedKeys[$item->normalized_key]);
        });

        $chosen = collect();

        // Always honor manually pinned trends first
        foreach ($eligible->where('is_pinned', true)->take(3) as $pin) {
            $chosen->push($pin);
        }

        if ($chosen->count() < 3) {
            $needed = 3 - $chosen->count();
            $alreadyIds = $chosen->pluck('id')->all();

            if ($mode === 'strict_raw_top3') {
                $rawPool = $eligible
                    ->where('source_feed', 'google_trends_ae')
                    ->whereNotIn('id', $alreadyIds)
                    ->sortBy('rank_position')
                    ->take($needed);
                $chosen = $chosen->concat($rawPool);
            } else {
                // Travel-Bridgeable Top 3: prioritize highest-traffic Google Trends AE with bridge_score >= threshold
                $bridgeableGoogle = $eligible
                    ->where('source_feed', 'google_trends_ae')
                    ->whereNotIn('id', $alreadyIds)
                    ->filter(fn ($s) => (int) ($s->bridge_score ?? 0) >= $minBridge)
                    ->sortByDesc(fn ($s) => ((int) $s->bridge_score * 100000) + (int) $s->traffic_numeric)
                    ->take($needed);

                $chosen = $chosen->concat($bridgeableGoogle);

                // Supplement any remaining slots from live Dubai Tourism/Events RSS
                if ($chosen->count() < 3) {
                    $stillNeed = 3 - $chosen->count();
                    $ids = $chosen->pluck('id')->all();
                    $dubaiSupp = $eligible
                        ->where('source_feed', 'dubai_events_rss')
                        ->whereNotIn('id', $ids)
                        ->sortByDesc('bridge_score')
                        ->take($stillNeed);
                    $chosen = $chosen->concat($dubaiSupp);
                }

                // Final safety net: highest bridgeable Google Trends AE even below threshold, then UAE seasonal calendar
                if ($chosen->count() < 3) {
                    $stillNeed = 3 - $chosen->count();
                    $ids = $chosen->pluck('id')->all();
                    $fallback = $eligible
                        ->whereNotIn('id', $ids)
                        ->sortByDesc('bridge_score')
                        ->take($stillNeed);
                    $chosen = $chosen->concat($fallback);
                }
            }
        }

        return $chosen->take(3)->values()->map(static fn (AutoBlogTrendSnapshot $t) => [
            'id' => $t->id,
            'keyword' => $t->keyword,
            'source_feed' => $t->source_feed,
            'approx_traffic' => $t->approx_traffic ?: 'Trending',
            'bridge_score' => (int) ($t->bridge_score ?? 60),
            'bridge_angle' => $t->bridge_angle,
            'news_context' => array_slice((array) ($t->news_context_json ?? []), 0, 2),
        ])->all();
    }

    /**
     * Mark chosen trend snapshots as consumed after a blog is published.
     */
    public function markTrendsUsed(array $trendItems, int $runId): void
    {
        $ids = array_values(array_filter(array_column($trendItems, 'id')));
        if (! empty($ids)) {
            AutoBlogTrendSnapshot::whereIn('id', $ids)->update([
                'used_in_run_id' => $runId,
                'used_at' => now(),
                'is_pinned' => false,
            ]);
        }
    }

    protected function fetchGoogleTrendsRss(string $geo): array
    {
        $items = [];
        try {
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; DunesDiscoveryEditorialBot/1.0; +https://dunesdiscoverytourism.com)',
                'Accept' => 'application/rss+xml, application/xml, text/xml;q=0.9',
            ])->timeout(15)->get(self::GOOGLE_TRENDS_RSS_URL, ['geo' => $geo]);

            if (! $res->successful() || trim($res->body()) === '') {
                return [];
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($res->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
            libxml_clear_errors();

            if (! $xml || ! isset($xml->channel->item)) {
                return [];
            }

            $rank = 1;
            foreach ($xml->channel->item as $item) {
                $title = trim((string) $item->title);
                if ($title === '') {
                    continue;
                }
                $ht = $item->children('https://trends.google.com/trending/rss');
                $approxTraffic = trim((string) ($ht->approx_traffic ?? ''));
                $trafficNum = (int) preg_replace('/[^0-9]/', '', $approxTraffic);

                $news = [];
                if (isset($ht->news_item)) {
                    foreach ($ht->news_item as $ni) {
                        $nTitle = trim((string) ($ni->news_item_title ?? ''));
                        $nSource = trim((string) ($ni->news_item_source ?? ''));
                        if ($nTitle !== '') {
                            $news[] = $nSource !== '' ? "{$nTitle} ({$nSource})" : $nTitle;
                        }
                        if (count($news) >= 3) {
                            break;
                        }
                    }
                }

                $items[] = [
                    'rank' => $rank++,
                    'keyword' => mb_substr($title, 0, 190),
                    'approx_traffic' => $approxTraffic ?: null,
                    'traffic_numeric' => $trafficNum,
                    'news_context' => $news,
                ];

                if ($rank > 20) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('DubaiTrendDiscoveryService Google Trends RSS failed: ' . $e->getMessage());
        }

        return $items;
    }

    protected function fetchDubaiEventsRss(): array
    {
        $items = [];
        try {
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; DunesDiscoveryEditorialBot/1.0)',
            ])->timeout(15)->get(self::DUBAI_EVENTS_RSS_URL);

            if (! $res->successful() || trim($res->body()) === '') {
                return [];
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($res->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
            libxml_clear_errors();

            if (! $xml || ! isset($xml->channel->item)) {
                return [];
            }

            $rank = 1;
            foreach ($xml->channel->item as $item) {
                $rawTitle = trim((string) $item->title);
                // Strip " - Publisher Name" suffix from Google News RSS titles
                $cleanTitle = trim((string) preg_replace('/\s+-\s+[^-]+$/u', '', $rawTitle));
                if (mb_strlen($cleanTitle) < 6) {
                    continue;
                }

                $items[] = [
                    'rank' => $rank++,
                    'keyword' => mb_substr($cleanTitle, 0, 160),
                    'approx_traffic' => 'Dubai News',
                    'traffic_numeric' => max(100, 1000 - ($rank * 40)),
                    'news_context' => [$rawTitle],
                ];

                if ($rank > 10) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('DubaiTrendDiscoveryService Dubai Events RSS failed: ' . $e->getMessage());
        }

        return $items;
    }

    protected function getSeasonalUaeTrends(int $month): array
    {
        $map = match (true) {
            in_array($month, [11, 12, 1], true) => [
                'Dubai winter desert weather and Global Village season',
                'UAE National Day long weekend Dubai itinerary',
                'Dubai Shopping Festival outdoor night attractions',
                'Port Rashid Dubai cruise ship winter season',
            ],
            in_array($month, [2, 3, 4], true) => [
                'Dubai spring break family desert excursions',
                'Abu Dhabi Cultural District and Grand Mosque spring timings',
                'Sunrise outdoor adventures in Dubai before summer heat',
                'Dubai Marina evening catamaran dining season',
            ],
            in_array($month, [5, 6, 7, 8, 9], true) => [
                'Dubai Summer Surprises indoor and sunset desert combos',
                'Early morning sunrise desert safari Dubai summer tips',
                'Evening air-conditioned Dubai Marina dinner cruises',
                'Dubai DXB stopover sightseeing escapes in summer',
            ],
            default => [
                'Dubai October winter tourism opening season',
                'Lahbab Red Dunes cooler sunset desert safari season',
                'Abu Dhabi Yas Island and Corniche autumn day trips',
                'Dubai Harbour cruise terminal shore excursions',
            ],
        };

        $out = [];
        foreach ($map as $idx => $kw) {
            $out[] = [
                'rank' => $idx + 1,
                'keyword' => $kw,
                'approx_traffic' => 'Seasonal UAE',
                'traffic_numeric' => 250 - ($idx * 25),
                'news_context' => ['Curated UAE seasonal travel interest for month ' . $month],
            ];
        }

        return $out;
    }

    protected function persistFeedItems(string $today, string $geo, string $sourceFeed, array $items, array $safetyTerms): void
    {
        foreach ($items as $item) {
            $keyword = trim((string) ($item['keyword'] ?? ''));
            $norm = Str::slug($keyword);
            if ($norm === '') {
                // Support Arabic-script trends cleanly when Str::slug strips non-ASCII
                $norm = mb_strtolower((string) preg_replace('/\s+/u', '-', $keyword), 'UTF-8');
            }
            if ($norm === '') {
                continue;
            }
            $norm = mb_substr($norm, 0, 195);

            $haystack = mb_strtolower($keyword . ' ' . implode(' ', (array) ($item['news_context'] ?? [])), 'UTF-8');
            $safetyStatus = 'safe';
            foreach ($safetyTerms as $blocked) {
                if ($blocked !== '' && str_contains($haystack, $blocked)) {
                    $safetyStatus = 'blocked_safety';
                    break;
                }
            }

            $existing = AutoBlogTrendSnapshot::whereDate('trend_date', $today)
                ->where('source_feed', $sourceFeed)
                ->where('normalized_key', $norm)
                ->first();

            if ($existing) {
                $existing->update([
                    'rank_position' => (int) ($item['rank'] ?? $existing->rank_position),
                    'approx_traffic' => $item['approx_traffic'] ?? $existing->approx_traffic,
                    'traffic_numeric' => max((int) $existing->traffic_numeric, (int) ($item['traffic_numeric'] ?? 0)),
                    'news_context_json' => ! empty($item['news_context']) ? $item['news_context'] : $existing->news_context_json,
                    'safety_status' => $existing->safety_status === 'blocked_manual' ? 'blocked_manual' : $safetyStatus,
                ]);
            } else {
                AutoBlogTrendSnapshot::create([
                    'trend_date' => $today,
                    'geo' => $geo,
                    'source_feed' => $sourceFeed,
                    'rank_position' => (int) ($item['rank'] ?? 1),
                    'keyword' => $keyword,
                    'normalized_key' => $norm,
                    'approx_traffic' => $item['approx_traffic'] ?? null,
                    'traffic_numeric' => (int) ($item['traffic_numeric'] ?? 0),
                    'news_context_json' => $item['news_context'] ?? [],
                    'safety_status' => $safetyStatus,
                ]);
            }
        }
    }

    /**
     * Score how naturally each safe UAE trend can bridge into authentic Dubai/UAE travel content.
     */
    protected function scoreBridgeability(Collection $snapshots, ?AutoBlogRun $trackRun = null): void
    {
        // Fast deterministic baseline score for every snapshot
        $travelBoostTerms = ['dubai', 'abu dhabi', 'uae', 'emirates', 'desert', 'marina', 'flight', 'weather', 'weekend', 'festival', 'holiday', 'eid', 'national day', 'cruise', 'hotel', 'museum', 'mosque', 'global village', 'beach', 'concert', 'match', 'stadium', 'cricket', 'formula', 'expo', 'mall', 'winter', 'summer', 'ramadan', 'tourist', 'travel'];

        $llmCandidates = [];
        foreach ($snapshots as $snap) {
            $text = mb_strtolower($snap->keyword . ' ' . implode(' ', (array) ($snap->news_context_json ?? [])), 'UTF-8');
            $heuristic = match ($snap->source_feed) {
                'dubai_events_rss' => 76,
                'uae_seasonal_calendar' => 82,
                default => 35,
            };

            foreach ($travelBoostTerms as $term) {
                if (str_contains($text, $term)) {
                    $heuristic = min(92, $heuristic + 18);
                }
            }

            $snap->bridge_score = $heuristic;
            $snap->bridge_angle = $snap->source_feed === 'google_trends_ae'
                ? 'Evaluate UAE local visitor interest around ' . $snap->keyword
                : 'Timely Dubai visitor interest: ' . $snap->keyword;
            $snap->save();

            if ($snap->source_feed === 'google_trends_ae') {
                $llmCandidates[] = [
                    'id' => $snap->id,
                    'keyword' => $snap->keyword,
                    'traffic' => $snap->approx_traffic,
                    'context' => array_slice((array) ($snap->news_context_json ?? []), 0, 2),
                ];
            }
        }

        // Upgrade Google Trends AE scores with a single fast critic LLM triage call if configured
        if (! empty($llmCandidates) && $this->llm->isConfigured('critic')) {
            try {
                $system = 'You are an editorial strategist for Dunes Discovery Tourism (a licensed Dubai desert safari, quad bike, dune buggy, Dubai city tour, Abu Dhabi day trip, and Marina dhow cruise operator). Evaluate daily UAE trending searches honestly. Never force absurd connections. Return JSON only.';
                $user = "Score each UAE Google Trend item from 0 to 100 on how naturally and authentically a Dubai travel guide can incorporate it for tourists or UAE residents planning desert safaris, city tours, Abu Dhabi trips, or Marina cruises (0-35 = completely unrelated/forced, 40-65 = plausible visitor-in-town angle like major UAE sports/concerts/holidays, 70-100 = strong Dubai/UAE travel, weather, events, or weekend relevance).\n\nReturn JSON: {\"scores\": [{\"id\": 123, \"score\": 75, \"angle\": \"Short natural editorial bridge angle\", \"safe\": true}]}\n\nItems:\n" . json_encode($llmCandidates, JSON_UNESCAPED_UNICODE);

                $res = $this->llm->generateJson($system, $user, 'critic', 0.1, 1400, $trackRun);
                $byId = $snapshots->keyBy('id');
                foreach ((array) ($res['data']['scores'] ?? []) as $row) {
                    $id = (int) ($row['id'] ?? 0);
                    if (! isset($byId[$id])) {
                        continue;
                    }
                    /** @var AutoBlogTrendSnapshot $s */
                    $s = $byId[$id];
                    $s->bridge_score = max(0, min(100, (int) ($row['score'] ?? $s->bridge_score)));
                    if (! empty($row['angle'])) {
                        $s->bridge_angle = mb_substr(trim((string) $row['angle']), 0, 290);
                    }
                    if (array_key_exists('safe', $row) && $row['safe'] === false) {
                        $s->safety_status = 'blocked_safety';
                    }
                    $s->save();
                }
            } catch (\Throwable $e) {
                Log::info('DubaiTrendDiscoveryService LLM bridge triage skipped (using heuristic): ' . $e->getMessage());
            }
        }
    }
}
